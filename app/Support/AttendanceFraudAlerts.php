<?php

namespace App\Support;

use App\Models\AttendanceAiFlag;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Turns open fraud flags into the alert shown as a red triangle beside an executive's name.
 *
 * Read-only and cheap (one query for any number of users), so every screen that lists executives
 * can call it.
 */
class AttendanceFraudAlerts
{
    private const RANK = ['low' => 1, 'medium' => 2, 'high' => 3];

    /**
     * @param  array<int, int>  $userIds
     * @return array<int, array<string, mixed>> user_id => alert (only users who reach the triangle threshold)
     */
    public static function forUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $flags = self::openFraudFlags($userIds)->groupBy('user_id');

        $alerts = [];
        foreach ($flags as $userId => $userFlags) {
            $alert = self::build($userFlags);
            if (self::meetsThreshold($alert['level'])) {
                $alerts[(int) $userId] = $alert;
            }
        }

        return $alerts;
    }

    /**
     * Full picture for one user, including low-severity findings that do not raise the triangle.
     *
     * @return array<string, mixed>|null
     */
    public static function detailForUser(int $userId): ?array
    {
        $flags = self::openFraudFlags([$userId]);

        return $flags->isEmpty() ? null : self::build($flags);
    }

    /**
     * @param  array<int, int>  $userIds
     * @return Collection<int, AttendanceAiFlag>
     */
    public static function openFraudFlags(array $userIds): Collection
    {
        $userIds = array_values(array_diff($userIds, self::exemptUserIds()));
        if ($userIds === []) {
            return new Collection();
        }

        $days = max(1, (int) config('attendance.checkup.lookback_days', 30));
        $cutoff = now()->subDays($days - 1)->toDateString();

        return AttendanceAiFlag::query()
            ->whereIn('user_id', $userIds)
            ->where('status', 'open')
            ->whereIn('flag_type', AttendanceAiFlag::FRAUD_TYPES)
            ->whereDate('flag_date', '>=', $cutoff)
            ->orderByDesc('flag_date')
            ->get();
    }

    /**
     * Open fraud flags for one employee, keyed by the day they belong to.
     * High is red; medium and low are yellow. Used beside each timeline row.
     *
     * @return array<string, array{level: string, tone: string, count: int, tooltip: string}>
     */
    public static function openFlagsByDate(int $userId, string $from, string $to): array
    {
        if (in_array($userId, self::exemptUserIds(), true)) {
            return [];
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $grouped = AttendanceAiFlag::query()
            ->where('user_id', $userId)
            ->where('status', 'open')
            ->whereIn('flag_type', AttendanceAiFlag::FRAUD_TYPES)
            ->whereDate('flag_date', '>=', $from)
            ->whereDate('flag_date', '<=', $to)
            ->orderBy('flag_date')
            ->get()
            ->groupBy(fn (AttendanceAiFlag $flag) => $flag->flag_date?->toDateString());

        $byDate = [];
        foreach ($grouped as $date => $flags) {
            if ($date === '' || $date === null) {
                continue;
            }

            $level = 'low';
            $lines = [];
            foreach ($flags as $flag) {
                if ((self::RANK[$flag->severity] ?? 1) > (self::RANK[$level] ?? 1)) {
                    $level = (string) $flag->severity;
                }
                $e = self::explain($flag);
                $block = ['⚠ '.$e['verdict'].' ['.strtoupper((string) $flag->severity).']'];
                if ($e['facts'] !== []) {
                    $block[] = 'Why it was flagged:';
                    foreach ($e['facts'] as $fact) {
                        $block[] = '  • '.$fact;
                    }
                }
                if ($e['meaning'] !== '') {
                    $block[] = 'What it means: '.$e['meaning'];
                }
                if ($e['check'] !== '') {
                    $block[] = 'What to check: '.$e['check'];
                }
                $lines[] = implode("\n", $block);
            }

            $byDate[$date] = [
                'level' => $level,
                'tone' => $level === 'high' ? 'red' : 'yellow',
                'count' => $flags->count(),
                'tooltip' => implode("\n\n", $lines),
            ];
        }

        return $byDate;
    }

    /**
     * Plain-language explanation of one fraud flag: what the system suspects, the numbers behind it,
     * and what a reviewer should do. Built from the stored evidence so older flags are explained too.
     *
     * @return array{verdict: string, facts: array<int, string>, meaning: string, check: string}
     */
    public static function explain(AttendanceAiFlag $flag): array
    {
        $ev = (array) ($flag->evidence ?? []);
        $fmtH = fn ($h) => rtrim(rtrim(number_format((float) $h, 1), '0'), '.').'h';

        if ($flag->flag_type === 'input_simulation') {
            $cfg = (array) config('attendance.simulation', []);
            $minIdleShare = (float) ($cfg['min_idle_share_percent'] ?? 2);
            $ceiling = (int) ($cfg['max_os_idle_ceiling_seconds'] ?? 65);
            $minInputs = (float) ($cfg['min_inputs_per_hour'] ?? 30);
            $minHours = (float) ($cfg['min_hours'] ?? 2);

            $facts = [];
            $neverPaused = isset($ev['idle_share_percent'], $ev['max_os_idle_seconds'])
                && (float) $ev['idle_share_percent'] < $minIdleShare && (int) $ev['max_os_idle_seconds'] <= $ceiling;
            $noInput = isset($ev['inputs_per_hour'], $ev['input_tracked_hours'])
                && (float) $ev['input_tracked_hours'] >= $minHours && (float) $ev['inputs_per_hour'] < $minInputs;

            if ($neverPaused) {
                $facts[] = 'Never paused: the computer showed activity for '.$fmtH($ev['hours_sampled'] ?? 0)
                    .' and was idle only '.$ev['idle_share_percent'].'% of the time. The longest stretch with no mouse/keyboard input was '
                    .(int) $ev['max_os_idle_seconds'].' seconds (a real person pauses for more than a minute at some point).';
            }
            if ($noInput) {
                $facts[] = 'Almost no real input: '.number_format((int) ($ev['keystrokes'] ?? 0)).' key presses and '
                    .number_format((int) ($ev['mouse_clicks'] ?? 0)).' clicks in '.$fmtH($ev['input_tracked_hours']).' of "working" time = '
                    .$ev['inputs_per_hour'].' inputs per hour (normal work is well above '.(int) $minInputs.').';
            }

            if ($neverPaused && $noInput) {
                $verdict = 'Likely mouse jiggler / auto-clicker';
                $meaning = 'Both signs are present: the machine never paused AND nobody was really typing or clicking, yet it was counted as active time.';
            } elseif ($noInput) {
                $verdict = 'Possible mouse jiggler (activity without typing or clicking)';
                $meaning = 'The screen/mouse looked busy but there was almost no genuine typing or clicking, which is what a jiggler or keep-awake tool produces.';
            } else {
                $verdict = 'Possible mouse jiggler / keep-awake tool (never idle)';
                $meaning = 'The machine was never idle, even for a minute, over a long session. A jiggler, auto-clicker or keep-awake tool does this; some people with continuous work can also look like this.';
            }

            return [
                'verdict' => $verdict,
                'facts' => $facts !== [] ? $facts : [(string) $flag->description],
                'meaning' => $meaning.' This is a pattern, not proof: the app cannot see the device itself.',
                'check' => 'Open that day\'s screenshots: a static or unchanging screen while time counts as active confirms it. Then mark the alert Reviewed or Dismiss.',
            ];
        }

        if ($flag->flag_type === 'marathon_session') {
            $hours = $ev['longest_unbroken_hours'] ?? $ev['heartbeat_covered_hours'] ?? null;

            return [
                'verdict' => 'Session ran for an unusually long time without a break',
                'facts' => array_values(array_filter([
                    $hours !== null ? 'The desktop agent reported activity for '.$fmtH($hours).' in one unbroken stretch.' : (string) $flag->description,
                    isset($ev['break_seconds']) ? 'Total break time recorded: '.round(((int) $ev['break_seconds']) / 60).' min.' : null,
                ])),
                'meaning' => 'The computer may have been left running (or a jiggler used) or the person forgot to clock out, which inflates hours.',
                'check' => 'Compare with screenshots and the idle/break bar for that day.',
            ];
        }

        if ($flag->flag_type === 'no_screenshots') {
            return [
                'verdict' => 'Screen captures missing while time was counted',
                'facts' => [isset($ev['screenshots'], $ev['expected'])
                    ? 'Only '.(int) $ev['screenshots'].' screenshots were taken, about '.(int) $ev['expected'].' were expected.'
                    : (string) $flag->description],
                'meaning' => 'Screen capture may be blocked, denied in system permissions, or tampered with, so the activity cannot be verified.',
                'check' => 'Ask the employee to re-enable screen recording for the attendance app.',
            ];
        }

        return [
            'verdict' => $flag->typeLabel(),
            'facts' => [(string) $flag->description],
            'meaning' => '',
            'check' => '',
        ];
    }

    /**
     * User ids that never get a fraud alert (config attendance.checkup.alert_exempt_emails,
     * e.g. tech-support@5core.com).
     *
     * @return array<int, int>
     */
    public static function exemptUserIds(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $emails = array_values(array_filter(array_map(
            fn ($e) => strtolower(trim((string) $e)),
            (array) config('attendance.checkup.alert_exempt_emails', [])
        )));
        if ($emails === []) {
            return $cache = [];
        }

        return $cache = User::query()
            ->whereIn(\DB::raw('LOWER(email)'), $emails)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    public static function meetsThreshold(string $level): bool
    {
        $min = (string) config('attendance.checkup.alert_min_severity', 'medium');

        return (self::RANK[$level] ?? 0) >= (self::RANK[$min] ?? 2);
    }

    /**
     * @param  Collection<int, AttendanceAiFlag>  $flags
     * @return array<string, mixed>
     */
    private static function build(Collection $flags): array
    {
        $level = 'low';
        foreach ($flags as $flag) {
            if ((self::RANK[$flag->severity] ?? 1) > self::RANK[$level]) {
                $level = $flag->severity;
            }
        }

        // One line per kind of finding, with the days it happened on.
        $reasons = $flags->groupBy('flag_type')->map(function (Collection $group, string $type) {
            $severity = $group->sortByDesc(fn ($f) => self::RANK[$f->severity] ?? 1)->first()->severity;

            $explained = self::explain($group->first());

            return [
                'type' => $type,
                'verdict' => $explained['verdict'],
                'facts' => $explained['facts'],
                'meaning' => $explained['meaning'],
                'check' => $explained['check'],
                'label' => AttendanceAiFlag::TYPES[$type] ?? $type,
                'severity' => $severity,
                'dates' => $group->map(fn ($f) => $f->flag_date?->format('M j'))->filter()->unique()->values()->all(),
                'detail' => (string) $group->first()->description,
                'flag_ids' => $group->pluck('id')->all(),
            ];
        })->sortByDesc(fn ($r) => self::RANK[$r['severity']] ?? 1)->values()->all();

        $lines = array_map(
            fn (array $r) => '• ['.strtoupper($r['severity']).'] '.$r['label'].' ('.implode(', ', $r['dates']).')',
            array_slice($reasons, 0, 6)
        );

        return [
            'level' => $level,
            'count' => $flags->count(),
            'reasons' => $reasons,
            'tooltip' => 'FRAUD CHECK — '.$flags->count().' open alert'.($flags->count() === 1 ? '' : 's')
                ."\n".implode("\n", $lines)."\nClick to review.",
        ];
    }
}
