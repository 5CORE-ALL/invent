<?php

namespace App\Support;

use App\Models\ManagerJunior;
use App\Models\User;

class AttendanceAccess
{
    public static function restrictionsEnabled(): bool
    {
        return (bool) config('attendance.restrictions_enabled', false);
    }

    public static function emailMatches(string $email, array $list): bool
    {
        $normalized = strtolower(trim($email));

        return in_array($normalized, array_map('strtolower', $list), true);
    }

    /**
     * Director by org level, role, or a designation that contains the word director.
     * Directors sign in to attendance the same way other employees do.
     */
    public static function isDirector(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return self::isDirectorProfile(
            $user->org_level ?? null,
            $user->role ?? null,
            $user->designation ?? null,
        );
    }

    public static function isDirectorProfile(?string $orgLevel, ?string $role = null, ?string $designation = null): bool
    {
        if (strtolower(trim((string) $orgLevel)) === 'director') {
            return true;
        }

        if (strtolower(trim((string) $role)) === 'director') {
            return true;
        }

        $designation = strtolower(trim((string) $designation));

        return $designation !== '' && (bool) preg_match('/\bdirector\b/', $designation);
    }

    public static function isInternalEmployee(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user || ! ($user->is_active ?? true)) {
            return false;
        }

        if (self::isDirector($user)) {
            return true;
        }

        if (! self::restrictionsEnabled()) {
            return true;
        }

        $domain = (string) config('attendance.internal_email_domain', '@5core.com');
        if (str_ends_with(strtolower((string) $user->email), strtolower($domain))) {
            return true;
        }

        // Team members included in salary/payroll views
        return (bool) ($user->show_in_salary ?? false);
    }

    /** Whether the Attendance sidebar section should appear. */
    public static function canSeeMenu(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        if (! self::restrictionsEnabled()) {
            return true;
        }

        if (self::emailMatches((string) $user->email, config('attendance.menu_emails', []))) {
            return true;
        }

        return self::isInternalEmployee($user)
            || self::canMonitor($user)
            || self::canAdmin($user);
    }

    public static function canMonitor(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        if (! self::restrictionsEnabled()) {
            return true;
        }

        if (self::emailMatches((string) $user->email, config('attendance.monitor_emails', []))) {
            return true;
        }

        return in_array($user->role, ['admin', 'superadmin', 'manager'], true);
    }

    /**
     * Only president@5core.com sees the fraud-alert triangle and the Team Monitor Video / Team Timeline shortcuts.
     */
    public static function isPresident(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && strtolower(trim((string) $user->email)) === 'president@5core.com';
    }

    /**
     * Employee webcam viewing: only these exact accounts (president@5core.com and Shobha's
     * software5@5core.com). Role, admin or superadmin status never grants it.
     */
    public const CAMERA_VIEWER_EMAILS = ['president@5core.com', 'software5@5core.com'];

    public static function canViewEmployeeCamera(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && in_array(strtolower(trim((string) $user->email)), self::CAMERA_VIEWER_EMAILS, true);
    }

    /**
     * Shift Timings page (who must join when): president@5core.com, software5@5core.com and HR. HR is
     * read from the users table: designation "HR" (e.g. hr@5core.com).
     */
    public static function canManageShifts(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        if (in_array(strtolower(trim((string) $user->email)), ['president@5core.com', 'software5@5core.com'], true)) {
            return true;
        }

        return ($user->is_active ?? true) && strtolower(trim((string) $user->designation)) === 'hr';
    }

    /**
     * Fraud-alert triangle / Alerts status filter: president@5core.com, software@5core.com and software5@5core.com.
     */
    public static function canSeeFraudAlerts(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        return in_array(strtolower(trim((string) $user->email)), ['president@5core.com', 'software@5core.com', 'software5@5core.com'], true);
    }

    /** Shobha's account (software5@5core.com). */
    public static function isShobha(?User $user = null): bool
    {
        $user ??= auth()->user();

        return $user && strtolower(trim((string) $user->email)) === 'software5@5core.com';
    }

    /**
     * Team Monitor Video sidebar link: President and Software 5 only.
     * The red fraud-alert triangle is president-only (see isPresident()).
     */
    public static function canSeeMonitorExtras(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        return in_array(strtolower(trim((string) $user->email)), ['president@5core.com', 'software5@5core.com'], true);
    }

    /**
     * Team Monitoring summary page (/attendance/summary): President, Software 5, HR and Tech Support only.
     */
    public static function canViewSummary(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        return self::emailMatches((string) $user->email, config('attendance.summary_emails', []));
    }

    public static function canAdmin(?User $user = null): bool
    {
        $user ??= auth()->user();
        if (! $user) {
            return false;
        }

        if (! self::restrictionsEnabled()) {
            return true;
        }

        return self::emailMatches((string) $user->email, config('attendance.admin_emails', []));
    }

    /**
     * User IDs the current user may view in the monitor dashboard.
     *
     * @return int[]|null null = all active internal employees
     */
    public static function viewableUserIds(?User $user = null): ?array
    {
        $user ??= auth()->user();
        if (! $user) {
            return [];
        }

        if (! self::restrictionsEnabled()) {
            return null;
        }

        if (self::canMonitor($user) && (
            self::emailMatches((string) $user->email, config('attendance.monitor_emails', []))
            || self::canAdmin($user)
        )) {
            return null;
        }

        if (in_array($user->role, ['admin', 'superadmin', 'manager'], true)) {
            $juniorIds = ManagerJunior::query()
                ->where('manager_user_id', $user->id)
                ->pluck('junior_user_id')
                ->all();

            return array_values(array_unique(array_merge([$user->id], $juniorIds)));
        }

        return [$user->id];
    }

    public static function canViewUser(int $targetUserId, ?User $viewer = null): bool
    {
        $viewer ??= auth()->user();
        if (! $viewer) {
            return false;
        }

        if (! self::restrictionsEnabled()) {
            return true;
        }

        if ($viewer->id === $targetUserId) {
            return true;
        }

        $allowed = self::viewableUserIds($viewer);

        return $allowed === null || in_array($targetUserId, $allowed, true);
    }
}
