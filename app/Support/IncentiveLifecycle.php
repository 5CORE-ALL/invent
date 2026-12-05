<?php

namespace App\Support;

use App\Models\Announcement;
use App\Models\Task;
use App\Models\User;
use App\Models\UserIncentive;
use App\Services\TaskWhatsAppNotificationService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Incentive life-cycle rules:
 *  - paid (fully or partially) -> incentive becomes inactive
 *  - cutoff date crossed       -> incentive becomes inactive (unless it was already achieved and is waiting to be claimed)
 *  - a person left with no active incentive -> a task asks them to request a new one (event based, once)
 *  - an incentive is approved  -> a congratulation announcement is posted on the announcement board
 */
class IncentiveLifecycle
{
    public const REASON_PAID = 'paid';

    public const REASON_CUTOFF = 'cutoff';

    public const REASON_ENDED = 'ended';

    public const REASON_MANUAL = 'manual';

    public const PRESIDENT_EMAIL = 'president@5core.com';

    public static function ready(): bool
    {
        return Schema::hasTable('user_incentives')
            && Schema::hasColumn('user_incentives', 'inactive_reason')
            && Schema::hasColumn('user_incentives', 'additional_condition')
            && Schema::hasColumn('user_incentives', 'achieved_at');
    }

    /**
     * Deactivate every active, not-yet-achieved incentive whose cutoff date is before today.
     * An achieved incentive is left alone so the owner can still claim it.
     *
     * @return Collection<int, UserIncentive> rows deactivated by this call
     */
    public static function closeExpired(?int $userId = null): Collection
    {
        if (! self::ready()) {
            return collect();
        }

        $today = TaskBusinessTime::incentiveToday()->startOfDay();

        // A claim waiting for the president's decision must never be lost to the cutoff rule:
        // keep those incentives open, and re-open any that were already closed by cutoff while a claim was pending.
        $claimPending = self::pendingClaimIncentiveIds($userId);
        if ($claimPending !== []) {
            $stuck = UserIncentive::query()
                ->whereIn('id', $claimPending)
                ->where('is_active', false)
                ->where('inactive_reason', self::REASON_CUTOFF)
                ->get();
            foreach ($stuck as $row) {
                $row->forceFill(['is_active' => true, 'inactive_reason' => null])->saveQuietly();
                IncentiveHistory::log($row, 'reopened', 'a claim for this incentive is still waiting for a decision, so it was re-opened');
            }
        }

        $rows = UserIncentive::query()
            ->where('is_active', true)
            ->whereNull('achieved_at')
            ->whereNotNull('additional_condition')
            ->where('additional_condition', '!=', '')
            ->when($claimPending !== [], fn ($q) => $q->whereNotIn('id', $claimPending))
            ->when($userId, fn ($q) => $q->where('user_id', $userId))
            ->get();

        $closed = collect();
        foreach ($rows as $row) {
            $cutoff = IncentiveChatNotices::cutoffOf($row);
            if (! $cutoff || ! $cutoff->lt($today)) {
                continue;
            }
            $row->forceFill([
                'is_active' => false,
                'inactive_reason' => self::REASON_CUTOFF,
            ])->saveQuietly();
            IncentiveHistory::log($row, 'closed', 'cutoff date '.$cutoff->format('j M Y').' passed, so the incentive was made inactive automatically');
            $closed->push($row);
        }

        foreach ($closed->pluck('user_id')->unique() as $ownerId) {
            self::requestIncentiveIfNoneActive((int) $ownerId);
        }

        return $closed;
    }

    /**
     * Incentive ids that have a claim request still waiting for review.
     *
     * @return list<int>
     */
    public static function pendingClaimIncentiveIds(?int $userId = null): array
    {
        try {
            if (! Schema::hasTable('user_incentive_extend_requests')
                || ! Schema::hasColumn('user_incentive_extend_requests', 'request_type')) {
                return [];
            }

            return \App\Models\UserIncentiveExtendRequest::query()
                ->where('request_type', \App\Models\UserIncentiveExtendRequest::TYPE_CLAIM)
                ->where('status', \App\Models\UserIncentiveExtendRequest::STATUS_PENDING)
                ->when($userId, fn ($q) => $q->where('user_id', $userId))
                ->pluck('user_incentive_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** The incentive was paid (fully or partially): it is no longer active. */
    public static function markPaid(UserIncentive $row, ?float $paidAmount = null): void
    {
        self::deactivate($row, self::REASON_PAID, $paidAmount);
    }

    /** The incentive was ended on request. */
    public static function markEnded(UserIncentive $row): void
    {
        self::deactivate($row, self::REASON_ENDED);
    }

    public static function deactivate(UserIncentive $row, string $reason, ?float $paidAmount = null): void
    {
        $payload = ['is_active' => false];
        if (Schema::hasColumn('user_incentives', 'inactive_reason')) {
            $payload['inactive_reason'] = $reason;
        }
        $row->forceFill($payload)->saveQuietly();
        if ($reason === self::REASON_PAID) {
            IncentiveHistory::log($row, 'paid', 'claim approved and added to the salary sheet; incentive made inactive', $paidAmount);
        } elseif ($reason === self::REASON_ENDED) {
            IncentiveHistory::log($row, 'ended', 'incentive ended on request');
        } else {
            IncentiveHistory::log($row, 'closed', 'incentive made inactive ('.$reason.')');
        }

        self::requestIncentiveIfNoneActive((int) $row->user_id);
    }

    /** True when a cutoff-closed incentive may be re-opened because its cutoff moved to today or later. */
    public static function reopensOnNewCutoff(UserIncentive $row, string $newCutoffIso): bool
    {
        if ($row->is_active || (string) ($row->inactive_reason ?? '') !== self::REASON_CUTOFF) {
            return false;
        }

        return $newCutoffIso >= TaskBusinessTime::incentiveToday()->toDateString();
    }

    /**
     * Event hook: call whenever an incentive stops being active (paid / cutoff / ended / deleted / edited off).
     * If the person has no active incentive left, assign them a task to request a new one.
     * Only one open task per person at a time.
     */
    public static function requestIncentiveIfNoneActive(int $userId): ?Task
    {
        try {
            if ($userId <= 0 || ! Schema::hasTable('user_incentives') || ! Schema::hasTable('tasks')) {
                return null;
            }

            if (UserIncentive::query()->where('user_id', $userId)->where('is_active', true)->exists()) {
                return null;
            }

            $user = User::query()
                ->where('id', $userId)
                ->where('is_active', true)
                ->whereNull('deactivated_at')
                ->first();
            $email = trim((string) ($user->email ?? ''));
            if (! $user || $email === '' || strtolower($email) === self::PRESIDENT_EMAIL) {
                return null;
            }

            $marker = 'incentive_request_user_'.$userId;
            $open = Task::query()
                ->where('link8', $marker)
                ->where(function ($q) {
                    $q->whereNull('status')->orWhereNotIn('status', ['Done', 'Archived']);
                })
                ->exists();
            if ($open) {
                return null;
            }

            $now = now();
            $due = $now->copy()->addDays(2);
            $data = [
                'title' => 'Request a new incentive',
                'description' => 'You have no active incentive right now. Please request a new incentive: message the President '
                    .'(president@5core.com) in chat with the target you will achieve and the cutoff date you need. '
                    .'Your incentives are listed on '.route('incentives.index').'.',
                'group' => 'Incentives',
                'priority' => 'Normal',
                'assignor' => self::PRESIDENT_EMAIL,
                'assign_to' => $email,
                'status' => 'Todo',
                'eta_time' => 10,
                'start_date' => $now,
                'completion_date' => $due,
                'due_date' => $due,
                'completion_day' => 0,
                'etc_done' => 0,
                'is_missed' => 0,
                'is_missed_track' => 0,
                'workspace' => 0,
                'order' => 0,
                'task_id' => '',
                'link1' => route('incentives.index').'#inc-user-'.$userId,
                'link2' => '',
                'link3' => '',
                'link4' => '',
                'link5' => '',
                'link6' => '',
                'link7' => '',
                'link8' => $marker,
                'link9' => '',
                'is_data_from' => 0,
                'is_automate_task' => 0,
                'task_type' => 'manual',
                'rework_reason' => '',
                'delete_rating' => 0,
                'delete_feedback' => '',
                'split_tasks' => 0,
            ];
            if (Schema::hasColumn('tasks', 'is_corrective_action')) {
                $data['is_corrective_action'] = 0;
            }

            $task = Task::create($data);

            try {
                app(TaskWhatsAppNotificationService::class)->notifyNewTaskAssigned($task);
            } catch (\Throwable $e) {
                Log::warning('Incentive request task WhatsApp failed', ['task_id' => $task->id, 'error' => $e->getMessage()]);
            }

            return $task;
        } catch (\Throwable $e) {
            Log::error('Failed to create incentive request task', ['user_id' => $userId, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Post a congratulation announcement (already posted to the board) for an approved incentive.
     * The amount is deliberately left out: the announcement board is visible to everyone.
     */
    public static function announceApproved(UserIncentive $row, ?User $approver): ?Announcement
    {
        try {
            if (! Schema::hasTable('announcements') || ! Schema::hasColumn('announcements', 'posted_at')) {
                return null;
            }

            $owner = User::query()->find((int) $row->user_id);
            if (! $owner) {
                return null;
            }

            $name = trim((string) ($owner->name ?: $owner->email));
            $title = trim((string) $row->title);
            $message = '🎉 Congratulations '.$name.'! '
                .($title !== ''
                    ? 'Your incentive for "'.$title.'" has been approved.'
                    : 'Your incentive has been approved.')
                .' Thank you for the hard work and for going the extra mile for the team. Well done! 👏';

            $poster = $approver ?: User::query()->where('email', self::PRESIDENT_EMAIL)->first() ?: $owner;
            $now = now();

            $payload = [
                'user_id' => (int) $poster->id,
                'message' => $message,
                'announced_on' => TaskBusinessTime::incentiveToday()->toDateString(),
                'posted_at' => $now,
                'created_by' => $poster->name ?: $poster->email,
            ];
            if (Schema::hasColumn('announcements', 'motivation')) {
                $payload['motivation'] = 'Hard work pays off. Keep shining! 🚀';
            }

            return Announcement::create($payload);
        } catch (\Throwable $e) {
            Log::error('Failed to create incentive congratulation announcement', [
                'incentive_id' => $row->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
