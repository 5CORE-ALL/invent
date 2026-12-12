<?php

namespace App\Console\Commands;

use App\Mail\SpeedTestAlert;
use App\Services\Attendance\SpeedTestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendSpeedTestAlerts extends Command
{
    protected $signature = 'attendance:speed-test-alerts';
    protected $description = 'Send the president newly completed connection speed tests';

    public function handle(SpeedTestService $tests): int
    {
        $results = $tests->results()->whereNull('alert_sent_at')->oldest('completed_at')->limit(50)->get();
        $status = self::SUCCESS;
        foreach ($results as $result) {
            try {
                Mail::to('president@5core.com')->send(new SpeedTestAlert($result));
                DB::table('speed_tests')->where('id', $result->id)->update(['alert_sent_at' => now('UTC')]);
            } catch (\Throwable $e) {
                // Leave the alert pending for the next scheduler pass.
                report($e);
                $status = self::FAILURE;
            }
        }

        return $status;
    }
}
