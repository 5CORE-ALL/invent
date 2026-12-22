<?php

namespace App\Services\Attendance;

use App\Models\ChatChannel;
use App\Models\ChatMessage;
use App\Models\Task;
use App\Models\User;
use App\Support\ChatAudit;
use App\Support\ChatWorkspace;
use App\Support\TaskBusinessTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Clock Out popup that messages everyone who still has to finish a task this person assigned.
 *
 * Each colleague gets one 5Core Chat direct message from the assignor, at most once a day. By default
 * the person may clock out without sending; with `attendance.task_reminders.must_send` they have to
 * send first. A problem while checking never traps anyone.
 */
class AttendanceTaskReminderService
{
    /** The assignee still has work to do. Hold, approval, help and similar are waiting on someone else. */
    public const PENDING_STATUSES = ['Todo', 'Working', 'Rework'];

    public const COMMAND = 'task_reminder';

    private const TITLES_PER_MESSAGE = 5;

    /**
     * @return array{people: int, tasks: int, recipients: list<array{name: string, tasks: int}>, must_send: bool}|null
     *                                                                                                              null when there is nobody left to remind today
     */
    public function pending(User $user): ?array
    {
        try {
            $recipients = $this->recipients($user);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }

        if ($recipients->isEmpty()) {
            return null;
        }

        return [
            'people' => $recipients->count(),
            'tasks' => $recipients->flatMap(fn (array $r) => $r['tasks']->keys())->unique()->count(),
            'recipients' => $recipients
                ->map(fn (array $r) => ['name' => (string) $r['user']->name, 'tasks' => $r['tasks']->count()])
                ->values()
                ->all(),
            'must_send' => (bool) config('attendance.task_reminders.must_send', false),
        ];
    }

    /** @return array{sent: int, failed: int} */
    public function send(User $user, string $note = ''): array
    {
        $sent = 0;
        $failed = 0;

        foreach ($this->recipients($user) as $recipient) {
            try {
                $other = $recipient['user'];
                $channel = ChatWorkspace::dmBetween($user, $other);
                $message = ChatMessage::query()->create([
                    'channel_id' => $channel->id,
                    'user_id' => $user->id,
                    'is_bot' => false,
                    'body' => $this->messageFor($other, $recipient['tasks'], $note),
                    'command' => self::COMMAND,
                ]);
                $message->setRelation('user', $user);
                $sent++;
            } catch (\Throwable $e) {
                report($e);
                $failed++;

                continue;
            }

            // The message is saved: a failing notification must not count it as unsent.
            try {
                ChatWorkspace::forgetUnreadCache((int) $other->id);
                ChatWorkspace::queueAlerts($message, $channel, $user);
                ChatAudit::record($user, 'message.sent', 'chat_message', (int) $message->id, (int) $channel->id);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** Builds older than `attendance.task_reminders.min_agent_version` do not have the popup. */
    public function enforcedForAgent(?string $agentVersion): bool
    {
        if (! (bool) config('attendance.task_reminders.required', true) || (string) $agentVersion === '') {
            return false;
        }

        return version_compare($agentVersion, (string) config('attendance.task_reminders.min_agent_version', '1.5.6'), '>=');
    }

    /**
     * Active colleagues with unfinished tasks from this person who have not been reminded today.
     *
     * @return Collection<int, array{user: User, tasks: Collection<int, string>}> tasks are titles keyed by task id
     */
    private function recipients(User $user): Collection
    {
        $email = strtolower(trim((string) $user->email));
        if ($email === '' || ! Schema::hasTable('tasks') || ! ChatWorkspace::tablesReady()) {
            return collect();
        }

        $today = now(TaskBusinessTime::tz());
        $tasks = Task::query()
            ->whereIn('status', self::PENDING_STATUSES)
            ->whereRaw('LOWER(TRIM(assignor)) = ?', [$email])
            // Not tasks scheduled to start on a later day.
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<', $today->copy()->addDay()->toDateString()))
            ->orderBy('id')
            ->get(['id', 'title', 'assign_to']);

        $byEmail = [];
        foreach ($tasks as $task) {
            foreach (explode(',', strtolower((string) $task->assign_to)) as $assignee) {
                $assignee = trim($assignee);
                if ($assignee !== '' && $assignee !== $email) {
                    $byEmail[$assignee][$task->id] = trim((string) $task->title);
                }
            }
        }
        if ($byEmail === []) {
            return collect();
        }

        $since = $today->copy()->startOfDay()->setTimezone(config('app.timezone'));
        $remindedKeys = ChatChannel::query()
            ->whereIn('id', ChatMessage::query()
                ->where('user_id', $user->id)
                ->where('command', self::COMMAND)
                ->where('created_at', '>=', $since)
                ->select('channel_id'))
            ->pluck('dm_key')
            ->flip();

        return ChatWorkspace::activeUsersQuery()
            ->where('id', '!=', $user->id)
            ->get(['id', 'name', 'email'])
            ->filter(fn (User $u) => isset($byEmail[strtolower(trim((string) $u->email))])
                && ! $remindedKeys->has(min($user->id, $u->id).':'.max($user->id, $u->id)))
            ->map(fn (User $u) => ['user' => $u, 'tasks' => collect($byEmail[strtolower(trim((string) $u->email))])])
            ->sortBy([fn (array $a, array $b) => [$b['tasks']->count(), $a['user']->name] <=> [$a['tasks']->count(), $b['user']->name]])
            ->values();
    }

    /** @param  Collection<int, string>  $titles */
    private function messageFor(User $to, Collection $titles, string $note): string
    {
        $count = $titles->count();
        $lines = [
            'Hi '.Str::before(trim((string) $to->name).' ', ' ').', please finish the '
                .($count === 1 ? 'task' : $count.' tasks').' I assigned to you:',
        ];
        foreach ($titles->take(self::TITLES_PER_MESSAGE) as $title) {
            $lines[] = '• '.Str::limit($title !== '' ? $title : 'Untitled task', 100);
        }
        if ($count > self::TITLES_PER_MESSAGE) {
            $lines[] = '…and '.($count - self::TITLES_PER_MESSAGE).' more.';
        }
        if (trim($note) !== '') {
            $lines[] = '';
            $lines[] = trim($note);
        }
        $lines[] = '';
        $lines[] = 'Open your tasks: '.url('/tasks');

        return implode("\n", $lines);
    }
}
