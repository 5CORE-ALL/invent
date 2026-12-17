<?php

namespace App\Console\Commands;

use App\Services\Support\FlufSyncHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class FlufSyncHealthCommand extends Command
{
    protected $signature = 'fluf:health {--no-mail : Never send e-mail, only print / log}';

    protected $description = 'Check the Fluf -> Shopify -> Depop/Vinted sales pipeline and alert when it stops delivering. Read-only.';

    public function handle(FlufSyncHealth $health): int
    {
        $config = config('fluf');
        $facts = $health->gather();

        $this->info('Fluf pipeline status ('.$facts['now']->toDateTimeString().')');
        $this->line('  Shopify: newest order in shopify_raw_orders = '.($facts['shopify_latest_order_date'] ?? 'none'));
        $rows = [];
        foreach (FlufSyncHealth::CHANNELS as $channel) {
            $c = $facts['channels'][$channel];
            $rows[] = [
                ucfirst($channel),
                $c['last_success_at'] ?? 'never',
                $c['last_status'] ?? '-',
                $c['last_tagged_order_date'] ?? 'none',
                $c['last_sheet_sale_date'] ?? 'none',
                $c['missing_from_sheet'],
                $c['consecutive_failures'],
            ];
        }
        $this->table(
            ['Channel', 'Last successful sync', 'Last run', 'Newest Shopify order', 'Newest sheet sale', 'Missing from sheet', 'Failed in a row'],
            $rows
        );

        $alerts = $health->evaluate($facts, $config);
        if ($alerts === []) {
            $this->info('OK: no alerts.');

            return self::SUCCESS;
        }

        foreach ($alerts as $alert) {
            $line = sprintf('[%s] %s: %s', strtoupper($alert['severity']), $alert['code'], $alert['message']);
            $alert['severity'] === 'critical' ? $this->error($line) : $this->warn($line);
            $alert['severity'] === 'critical' ? Log::error('Fluf health alert', $alert) : Log::warning('Fluf health alert', $alert);
        }
        if (! $this->option('no-mail')) {
            $this->mail($alerts, (array) $config['alert_emails'], (int) $config['alert_cooldown_minutes']);
        }

        // Only critical alerts exit non-zero (which makes the cron-monitor raise its own failure alert).
        // Warnings, such as a marketplace that is just quiet, are logged and e-mailed but do not fail the job.
        return in_array('critical', array_column($alerts, 'severity'), true) ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<array{code: string, channel: string, severity: string, message: string}>  $alerts
     * @param  list<string>  $to
     */
    private function mail(array $alerts, array $to, int $cooldownMinutes): void
    {
        if ($to === []) {
            return;
        }
        $fresh = [];
        foreach ($alerts as $alert) {
            $key = 'fluf_health_alert:'.$alert['code'].':'.$alert['channel'];
            if (Cache::add($key, 1, now()->addMinutes($cooldownMinutes))) {
                $fresh[] = $alert;
            }
        }
        if ($fresh === []) {
            return;
        }
        $body = implode("\n\n", array_map(fn ($a) => '['.strtoupper($a['severity']).'] '.$a['message'], $fresh));
        try {
            Mail::raw($body, fn ($m) => $m->to($to)->subject('[Fluf sync] '.count($fresh).' alert(s): '.implode(', ', array_unique(array_column($fresh, 'code')))));
        } catch (\Throwable $e) {
            Log::error('Fluf health mail failed: '.FlufSyncHealth::scrub($e->getMessage()));
        }
    }
}
