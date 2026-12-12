<?php

namespace App\Support;

/**
 * A mandatory release is published as a pair. Never lock employees out on the
 * strength of a version string alone, or point them at the legacy installers.
 */
final class AttendanceAgentRelease
{
    public static function published(): ?array
    {
        $version = (string) config('attendance.required_agent_version');
        if (! preg_match('/^\d+\.\d+\.\d+$/D', $version)
            || version_compare($version, (string) config('attendance.agent_version'), '<')) {
            return null;
        }

        $dir = storage_path('app/attendance-releases/'.$version);
        $manifest = $dir.'/published.json';
        if (! is_readable($manifest)) {
            return null;
        }
        $release = json_decode((string) file_get_contents($manifest), true);
        if (($release['version'] ?? null) !== $version) {
            return null;
        }
        $files = ['windows' => $dir.'/5Core-Attendance-Setup.exe', 'mac' => $dir.'/5Core-Attendance-Mac.dmg'];
        foreach ($files as $platform => $path) {
            $size = $release[$platform.'_bytes'] ?? 0;
            if ($size < AttendanceMacBuilds::MIN_BYTES || ! is_file($path) || ! is_readable($path) || filesize($path) !== $size) {
                return null;
            }
        }

        return ['version' => $version] + $files;
    }

    public static function latest(): string
    {
        return self::published()['version'] ?? (string) config('attendance.agent_version', '1.0.0');
    }

    public static function requiresUpdate(?string $installed): bool
    {
        $minimum = self::published()['version'] ?? null;

        return $minimum !== null && (! preg_match('/^\d+\.\d+\.\d+$/D', (string) $installed)
            || version_compare($installed, $minimum, '<'));
    }
}
