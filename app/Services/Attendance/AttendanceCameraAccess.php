<?php

namespace App\Services\Attendance;

use Illuminate\Support\Facades\Cache;

/**
 * Who may use the employee camera. Everyone is allowed by default; the President (and
 * software5@5core.com) can switch individual employees off from the Camera Access page.
 * A blocked employee gets a disabled "Enable Camera" button in the desktop agent.
 *
 * Only the blocked ids are stored, in a small JSON file (no database table, so nothing to migrate):
 *   {"blocked": {"20": {"at": "2026-12-08T07:30:00+05:30", "by": 12}}}
 */
class AttendanceCameraAccess
{
    public const MESSAGE = 'Your camera has been turned off by your President. Contact them if you need it.';

    public static function path(): string
    {
        return (string) (config('attendance.camera.access_file') ?: storage_path('app/attendance-camera-access.json'));
    }

    /** @return array<int, array{at: string|null, by: int|null}> keyed by user id */
    public function blocked(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            return [];
        }

        $data = json_decode((string) @file_get_contents($path), true);
        $rows = is_array($data) ? ($data['blocked'] ?? []) : [];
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

    public function isAllowed(int $userId): bool
    {
        return ! array_key_exists($userId, $this->blocked());
    }

    public function setAllowed(int $userId, bool $allowed, ?int $byUserId = null): void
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
            $blocked = is_array($current) && is_array($current['blocked'] ?? null) ? $current['blocked'] : [];

            if ($allowed) {
                unset($blocked[(string) $userId]);
            } else {
                $blocked[(string) $userId] = ['at' => now()->toIso8601String(), 'by' => $byUserId];
            }

            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, json_encode(['blocked' => (object) $blocked], JSON_PRETTY_PRINT));
            fflush($handle);
            flock($handle, LOCK_UN);
        } finally {
            fclose($handle);
        }

        if (! $allowed) {
            // Switch the camera off right away so the President's box shows OFF.
            Cache::forget('attendance:camera:state:'.$userId);
            Cache::forget('attendance:camera:frame:'.$userId);
            Cache::forget('attendance:camera:watch:'.$userId);
        }
    }
}
