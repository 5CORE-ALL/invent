<?php

namespace App\Services\Attendance;

/**
 * Camera policy for the attendance timer.
 *
 * When the camera requirement is enabled (config attendance.camera.required), an employee's camera must
 * be ON for the timer to start (clock in / resume) and to keep running. The only exception is an
 * employee the President or software5@5core.com explicitly approved to work with the camera OFF on the
 * Camera Access page. Being allowed to use the camera never exempts anybody: only that approval does.
 *
 * Approvals are kept in a small JSON file (no database table, nothing to migrate):
 *   {"approved_off": {"20": {"at": "2026-12-08T07:30:00+05:30", "by": 12}}}
 */
class AttendanceCameraAccess
{
    public const REQUIRED_MESSAGE = 'Turn on your camera to start the timer. Only your President can approve working with the camera off.';

    public static function path(): string
    {
        return (string) (config('attendance.camera.access_file') ?: storage_path('app/attendance-camera-access.json'));
    }

    /** Master switch: is the camera requirement enforced at all right now? */
    public static function requirementEnabled(): bool
    {
        return (bool) config('attendance.camera.required', false);
    }

    /** @return array<int, array{at: string|null, by: int|null}> keyed by user id */
    public function approvedOff(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) @file_get_contents($path), true);
        $rows = is_array($data) ? ($data['approved_off'] ?? []) : [];
        $out = [];
        foreach (is_array($rows) ? $rows : [] as $id => $meta) {
            if ((int) $id > 0) {
                $out[(int) $id] = [
                    'at' => is_array($meta) ? ($meta['at'] ?? null) : null,
                    'by' => is_array($meta) ? ($meta['by'] ?? null) : null,
                ];
            }
        }

        return $out;
    }

    public function isOffApproved(int $userId): bool
    {
        return array_key_exists($userId, $this->approvedOff());
    }

    /** Must this employee keep the camera ON to run the timer? */
    public function isRequiredFor(int $userId): bool
    {
        return self::requirementEnabled() && ! $this->isOffApproved($userId);
    }

    public function setOffApproved(int $userId, bool $approved, ?int $byUserId = null): void
    {
        $path = self::path();
        if (! is_dir(dirname($path))) {
            @mkdir(dirname($path), 0775, true);
        }

        $handle = fopen($path, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Could not open the camera access file.');
        }

        try {
            flock($handle, LOCK_EX);
            $current = json_decode((string) stream_get_contents($handle), true);
            $rows = is_array($current) && is_array($current['approved_off'] ?? null) ? $current['approved_off'] : [];

            if ($approved) {
                $rows[(string) $userId] = ['at' => now()->toIso8601String(), 'by' => $byUserId];
            } else {
                unset($rows[(string) $userId]);
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode(['approved_off' => (object) $rows], JSON_PRETTY_PRINT));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }
    }
}
