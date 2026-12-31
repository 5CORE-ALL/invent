<?php

namespace App\Console\Commands;

use App\Http\Controllers\Channels\LabelStudioController;
use Illuminate\Console\Command;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Fetch the best shipping rate of every order waiting in Label Studio and save it (for all users).
 *
 *   php artisan label-studio:price-orders            (starts 3 workers side by side, waits for them; the scheduler uses this)
 *   php artisan label-studio:price-orders --worker=1 --workers=3   (one worker only)
 */
class LabelStudioPriceOrdersCommand extends Command
{
    protected $signature = 'label-studio:price-orders {--launch : same as no option (used by the page)} {--worker=} {--workers=3} {--seconds=1500}';

    protected $description = 'Fetch and save the best shipping rate for every order waiting in Label Studio';

    public function handle(): int
    {
        $controller = app(LabelStudioController::class);
        $workers = max(1, min(6, (int) $this->option('workers')));
        $seconds = max(60, (int) $this->option('seconds'));

        if ($this->option('worker') !== null && $this->option('worker') !== '') {
            $k = max(0, min($workers - 1, (int) $this->option('worker')));
            $r = $controller->priceUnpriced($k, $workers, $seconds);
            $this->info('worker '.$k.'/'.$workers.': priced '.$r['priced'].', failed '.$r['failed'].($r['skipped'] ? ' (already running)' : ''));

            return self::SUCCESS;
        }

        if (! function_exists('proc_open')) {
            $r = $controller->priceUnpriced(0, 1, $seconds);
            $this->info('priced '.$r['priced'].', failed '.$r['failed'].($r['skipped'] ? ' (already running)' : ''));

            return self::SUCCESS;
        }

        $php = (new PhpExecutableFinder)->find(false) ?: PHP_BINARY;
        $procs = [];
        for ($k = 0; $k < $workers; $k++) {
            $p = new Process([$php, base_path('artisan'), 'label-studio:price-orders', '--worker='.$k, '--workers='.$workers, '--seconds='.$seconds], base_path());
            $p->setTimeout($seconds + 300);
            $p->start();
            $procs[] = $p;
        }
        foreach ($procs as $k => $p) {
            $p->wait();
            $this->line(trim($p->getOutput()) ?: ('worker '.$k.': '.trim($p->getErrorOutput())));
        }

        return self::SUCCESS;
    }
}
