<?php

namespace App\Console\Commands;

use App\Services\EbayPromotedStoreChargeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetchEbayPromotedStoreCharges extends Command
{
    protected $signature = 'ebay:fetch-promoted-store-charges {--account=all : ebay1, ebay2, ebay3 or all} {--days=30 : How far back to read (max 90)}';

    protected $description = 'Save Promoted Stores ad charges (eBay billing, Trading API GetAccount). Read-only on eBay.';

    public function handle(EbayPromotedStoreChargeService $charges): int
    {
        $account = (string) $this->option('account');
        $accounts = $account === 'all' ? array_keys(EbayPromotedStoreChargeService::ACCOUNTS) : [$account];
        $status = self::SUCCESS;

        foreach ($accounts as $name) {
            try {
                $count = $charges->sync($name, (int) $this->option('days'));
                $this->info("{$name}: {$count} Promoted Stores charge(s) saved.");
            } catch (Throwable $e) {
                $status = self::FAILURE;
                $this->error("{$name}: {$e->getMessage()}");
                Log::error('Promoted Stores charge fetch failed', ['account' => $name, 'error' => $e->getMessage()]);
            }
        }

        return $status;
    }
}
