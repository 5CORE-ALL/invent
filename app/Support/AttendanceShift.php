<?php

namespace App\Support;

use App\Models\User;
use Carbon\Carbon;

/**
 * Per-person shift timing (users.shift_start / shift_end, set on Attendance > Shift Timings).
 *
 * - Clock-in is only allowed inside the shift (opening `shift_early_clock_in_minutes` before it starts).
 * - The employee Activity page draws each day's bar over the shift window only.
 *
 * People with no shift set are not restricted.
 */
class AttendanceShift
{
    public static function timezone(): string
    {
        return (string) config('attendance.shift_timezone', 'Asia/Kolkata');
    }

    public static function earlyMinutes(): int
    {
        return max(0, (int) config('attendance.shift_early_clock_in_minutes', 30));
    }

    /** Whether clock-in is restricted to the shift for this person. */
    public static function enforced(User $user): bool
    {
        if (! (bool) config('attendance.shift_enforce_clock_in', true)) {
            return false;
        }

        $exempt = array_map('strtolower', (array) config('attendance.shift_exempt_emails', []));

        return ! in_array(strtolower(trim((string) $user->email)), $exempt, true);
    }

    /**
     * @return array{start: string, end: string, minutes: int}|null  null when no valid shift is set
     */
    public static function definition(User $user): ?array
    {
        $start = trim((string) ($user->shift_start ?? ''));
        $end = trim((string) ($user->shift_end ?? ''));
        $re = '/^([01]?\d|2[0-3]):([0-5]\d)$/';
        if (! preg_match($re, $start, $s) || ! preg_match($re, $end, $e) || $start === $end) {
            return null;
        }

        $minutes = ((int) $e[1] * 60 + (int) $e[2]) - ((int) $s[1] * 60 + (int) $s[2]);
        if ($minutes <= 0) {
            $minutes += 24 * 60;
        }

        return ['start' => $start, 'end' => $end, 'minutes' => $minutes, 'h' => (int) $s[1], 'm' => (int) $s[2]];
    }

    /**
     * Shift instances (start/end instants) on the days around a moment, oldest first.
     *
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    public static function instances(User $user, Carbon $around, int $daysBack = 2, int $daysForward = 2): array
    {
        $def = self::definition($user);
        if (! $def) {
            return [];
        }

        $tz = self::timezone();
        $anchor = $around->copy()->timezone($tz)->startOfDay();
        $list = [];
        for ($d = -$daysBack; $d <= $daysForward; $d++) {
            $start = $anchor->copy()->addDays($d)->setTime($def['h'], $def['m']);
            $list[] = [$start, $start->copy()->addMinutes($def['minutes'])];
        }

        return $list;
    }

    /**
     * Shift instances whose start falls inside [from, to], oldest first.
     *
     * @return array<int, array{0: Carbon, 1: Carbon}>
     */
    public static function instancesBetween(User $user, Carbon $from, Carbon $to): array
    {
        $def = self::definition($user);
        if (! $def) {
            return [];
        }

        $tz = self::timezone();
        $day = $from->copy()->timezone($tz)->startOfDay()->subDay();
        $last = $to->copy()->timezone($tz)->startOfDay()->addDay();
        $list = [];
        while ($day->lte($last)) {
            $start = $day->copy()->setTime($def['h'], $def['m']);
            if ($start->gte($from) && $start->lte($to)) {
                $list[] = [$start, $start->copy()->addMinutes($def['minutes'])];
            }
            $day->addDay();
        }

        return $list;
    }

    /**
     * The shift window shown on a day row: the shift that starts inside the row's day window,
     * opened `early` minutes ahead. Null when no shift is set.
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public static function windowForDay(User $user, Carbon $dayStart, Carbon $dayEnd): ?array
    {
        foreach (self::instances($user, $dayStart, 1, 2) as [$start, $end]) {
            if ($start->gte($dayStart) && $start->lt($dayEnd)) {
                $viewerTz = $dayStart->getTimezone();

                // Opened early and rounded down to the viewer's hour so the axis labels fall on whole hours.
                return [
                    $start->copy()->subMinutes(self::earlyMinutes())->timezone($viewerTz)->startOfHour(),
                    $end->copy()->timezone($viewerTz),
                ];
            }
        }

        return null;
    }

    /**
     * Message when clock-in is not allowed right now, or null when it is.
     */
    public static function clockInBlockedMessage(User $user, ?Carbon $now = null): ?string
    {
        if (! self::enforced($user)) {
            return null;
        }

        $def = self::definition($user);
        if (! $def) {
            return null;
        }

        $now = ($now ?? now())->copy();
        $early = self::earlyMinutes();
        $tz = self::timezone();

        $next = null;
        foreach (self::instances($user, $now, 2, 2) as [$start, $end]) {
            $opens = $start->copy()->subMinutes($early);
            if ($now->gte($opens) && $now->lte($end)) {
                return null;
            }
            if ($opens->gt($now) && ($next === null || $opens->lt($next[0]))) {
                $next = [$opens, $start];
            }
        }

        $fmt = fn (Carbon $c) => $c->copy()->timezone($tz)->format('h:i A');
        $shiftLabel = $fmt(Carbon::parse('2000-01-01 '.$def['start'], $tz)).' – '.$fmt(Carbon::parse('2000-01-01 '.$def['end'], $tz));
        $abbr = Carbon::now($tz)->format('T');

        $message = "You can't clock in right now. Your shift is {$shiftLabel} ({$abbr}).";
        if ($next) {
            $when = $next[0]->copy()->timezone($tz);
            $day = $when->isSameDay($now->copy()->timezone($tz))
                ? 'today'
                : ($when->isSameDay($now->copy()->timezone($tz)->addDay()) ? 'tomorrow' : $when->format('D, d M'));
            $message .= ' Clock-in opens at '.$when->format('h:i A')." {$day}.";
        }

        return $message;
    }
}
