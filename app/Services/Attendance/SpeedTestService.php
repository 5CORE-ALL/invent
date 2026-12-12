<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SpeedTestService
{
    public const DOWNLOAD_BYTES = 2097152;
    public const UPLOAD_BYTES = 524288;
    public const FAST_DOWNLOAD_BYTES = 4194304;
    public const FAST_UPLOAD_BYTES = 1048576;
    public const FULL_DOWNLOAD_BYTES = 16777216;
    public const FULL_UPLOAD_BYTES = 8388608;
    public const FAST_STREAMS = 4;
    public const INTERVAL_SECONDS = 15 * 86400;

    public function results(): Builder
    {
        return $this->report()->whereNotNull('completed_at');
    }

    public function report(): Builder
    {
        return DB::table('speed_tests')
            ->join('users', 'users.id', '=', 'speed_tests.user_id')
            ->select('speed_tests.id', 'users.name', 'users.email', 'scheduled_at', 'started_at', 'completed_at',
                'download_mbps', 'upload_mbps', 'latency_ms', 'alert_sent_at');
    }

    public function claim(AttendanceSession $session, ?string $agentVersion = null): array
    {
        return DB::transaction(function () use ($session, $agentVersion) {
            // Lock even on the first check, when there is no test row to lock yet.
            User::whereKey($session->user_id)->lockForUpdate()->firstOrFail();
            $now = now('UTC');
            $last = DB::table('speed_tests')->where('user_id', $session->user_id)->latest('id')->lockForUpdate()->first();
            if ($last?->completed_at) {
                $eligible = Carbon::parse($last->completed_at, 'UTC')->addSeconds(self::INTERVAL_SECONDS);
                if ($eligible->gt($now)) {
                    return ['retry_after' => $eligible->timestamp - $now->timestamp];
                }
            }

            // Start the random wait on a working heartbeat, not while the user is offline.
            if (! $last || $last->completed_at) {
                $delay = random_int(60, 1800);
                DB::table('speed_tests')->insert([
                    'user_id' => $session->user_id,
                    'scheduled_at' => $now->copy()->addSeconds($delay),
                ]);

                return ['retry_after' => $delay];
            }

            $due = Carbon::parse($last->scheduled_at, 'UTC');
            if ($due->gt($now)) {
                return ['retry_after' => $due->timestamp - $now->timestamp];
            }

            // Reuse the pending row after a disconnect; invalidate the previous run ID.
            $run = (string) Str::uuid();
            DB::table('speed_tests')->where('id', $last->id)->update([
                'attendance_session_id' => $session->id,
                'run_id' => $run,
                'started_at' => $now,
                'scheduled_at' => $now->copy()->addMinutes(15),
            ]);

            $version = (string) $agentVersion;
            $full = version_compare($version, '1.5.3', '>=');
            $fast = $full || version_compare($version, '1.5.2', '>=');

            return [
                'run_id' => $run,
                'download_bytes' => $full ? self::FULL_DOWNLOAD_BYTES : ($fast ? self::FAST_DOWNLOAD_BYTES : self::DOWNLOAD_BYTES),
                'upload_bytes' => $full ? self::FULL_UPLOAD_BYTES : ($fast ? self::FAST_UPLOAD_BYTES : self::UPLOAD_BYTES),
                'download_streams' => $fast ? self::FAST_STREAMS : 1,
                'upload_streams' => $fast ? self::FAST_STREAMS : 1,
            ];
        });
    }

    public function currentRun(AttendanceSession $session, string $run): Builder
    {
        return DB::table('speed_tests')
            ->where('user_id', $session->user_id)
            ->where('attendance_session_id', $session->id)
            ->where('run_id', $run)
            ->where('started_at', '>', now('UTC')->subMinutes(3))
            ->whereNull('completed_at');
    }
}
