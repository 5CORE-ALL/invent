<?php

namespace App\Services\Attendance;

use App\Models\Dar;
use App\Models\DarSkip;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * DAR (Daily Activity Report) gate for the desktop attendance app.
 *
 * Clocking out needs the day's DAR to be either filed or explicitly skipped. "Today" is the
 * application calendar day, the same day the attendance "Today" totals use.
 */
class AttendanceDarService
{
    public function today(): string
    {
        return now()->toDateString();
    }

    /**
     * @return array{date: string, filed: bool, skipped: bool, satisfied: bool, entries: int}
     */
    public function status(User $user): array
    {
        $date = $this->today();

        $entries = Dar::query()
            ->where('user_id', $user->id)
            ->whereDate('report_date', $date)
            ->count();

        $skipped = DarSkip::query()
            ->where('user_id', $user->id)
            ->whereDate('skip_date', $date)
            ->exists();

        return [
            'date' => $date,
            'filed' => $entries > 0,
            'skipped' => $skipped,
            'satisfied' => $entries > 0 || $skipped,
            'entries' => $entries,
        ];
    }

    /**
     * Store one DAR row per task for today.
     *
     * @param  array<int, array{task: string, time_taken?: int|float|string|null}>  $tasks
     */
    public function submit(User $user, array $tasks): int
    {
        $date = $this->today();
        $email = $user->email ?: 'system';
        $created = 0;

        DB::transaction(function () use ($user, $tasks, $date, $email, &$created) {
            foreach ($tasks as $row) {
                $task = trim((string) ($row['task'] ?? ''));
                if ($task === '') {
                    continue;
                }
                $time = $row['time_taken'] ?? null;

                Dar::create([
                    'user_id' => $user->id,
                    'report_date' => $date,
                    'task' => $task,
                    'time_taken' => ($time === null || $time === '') ? null : $time,
                    'created_by' => $email,
                    'updated_by' => $email,
                    'history' => [[
                        'email' => $email,
                        'action' => 'created',
                        'at' => now()->format('Y-m-d H:i'),
                    ]],
                ]);
                $created++;
            }
        });

        return $created;
    }

    public function skip(User $user): void
    {
        $date = $this->today();

        $exists = DarSkip::query()
            ->where('user_id', $user->id)
            ->whereDate('skip_date', $date)
            ->exists();

        if (! $exists) {
            try {
                DarSkip::create(['user_id' => $user->id, 'skip_date' => $date]);
            } catch (UniqueConstraintViolationException) {
                // Two skip requests raced: the day is already skipped, which is all we wanted.
            }
        }
    }

    /**
     * Whether a clock-out request from this agent build must have the DAR step done first.
     * Builds older than `attendance.dar.min_agent_version` have no DAR screen, so enforcing it
     * there would only leave them unable to clock out.
     */
    public function enforcedForAgent(?string $agentVersion): bool
    {
        if (! (bool) config('attendance.dar.required', true)) {
            return false;
        }
        if ($agentVersion === null || $agentVersion === '') {
            return false;
        }

        return version_compare($agentVersion, (string) config('attendance.dar.min_agent_version', '1.5.0'), '>=');
    }
}
