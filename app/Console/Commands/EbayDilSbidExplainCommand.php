<?php

namespace App\Console\Commands;

use App\Models\Ebay2Metric;
use App\Models\EbayMetric;
use App\Services\DilVsSbidApplyService;
use App\Support\DilVsSbidRule;
use Illuminate\Console\Command;

/**
 * Read-only: explains why a listing's C Bid is not at its S Bid (switch off, PMT on, ad not RUNNING / CPS,
 * no server S Bid, or simply waiting for the next sweep). Pushes nothing.
 *
 *   php artisan ebay:dil-sbid-explain ebay1 "WF 672 1 PC"
 *   php artisan ebay:dil-sbid-explain ebay1 123456789012
 */
class EbayDilSbidExplainCommand extends Command
{
    protected $signature = 'ebay:dil-sbid-explain
        {account : ebay1 or ebay2}
        {target : A SKU or an eBay listing (item) id}';

    protected $description = 'Read-only: why a listing C Bid is not at its Dil vs SBid S Bid.';

    public function handle(DilVsSbidApplyService $apply): int
    {
        $account = strtolower(trim((string) $this->argument('account')));
        if (! in_array($account, ['ebay1', 'ebay2'], true)) {
            $this->error('account must be ebay1 or ebay2');

            return self::FAILURE;
        }
        [$ruleKey, $adsTable, $metric] = $account === 'ebay2'
            ? [DilVsSbidRule::KEY_EBAY2, 'ebay2_campaign_ads', Ebay2Metric::class]
            : [DilVsSbidRule::KEY_EBAY1, 'ebay_campaign_ads', EbayMetric::class];

        $target = trim((string) $this->argument('target'));
        $listingIds = ctype_digit($target) && strlen($target) >= 9
            ? [$target]
            : $metric::whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper($target)])->whereNotNull('item_id')->pluck('item_id')->map(fn ($id) => (string) $id)->unique()->values()->all();
        if ($listingIds === []) {
            $this->error('No eBay listing found for "'.$target.'" in '.$account.' metrics.');

            return self::FAILURE;
        }

        foreach ($listingIds as $listingId) {
            $r = $apply->explainDilSbid($ruleKey, $adsTable, $metric, $listingId);
            $this->info('Listing '.$r['listing_id'].' ('.$account.')');
            $this->line('  Dil vs SBid switch: '.($r['dil_vs_sbid_on'] ? 'On' : 'OFF').' | Ads Rule PMT: '.($r['pmt_on'] ? 'ON (owns the bids)' : 'off'));
            if (isset($r['verdict'])) {
                $this->warn('  '.$r['verdict']);
            }
            foreach ($r['ads'] as $ad) {
                $this->line(sprintf(
                    '  campaign %s | %s | %s | stored C Bid %s | server S Bid %s | ES Bid %s',
                    $ad['campaign_id'] !== '' ? $ad['campaign_id'] : '(none)',
                    $ad['funding_strategy'] !== '' ? $ad['funding_strategy'] : '(no funding)',
                    $ad['campaign_status'] !== '' ? $ad['campaign_status'] : '(no status)',
                    $ad['stored_c_bid'] ?? '—',
                    $ad['server_s_bid'] ?? '—',
                    $ad['es_bid'] ?? '—'
                ));
                $this->line('    inputs: '.json_encode($ad['inputs']));
                if ($ad['server_s_bid_label'] !== '') {
                    $this->line('    rule: '.$ad['server_s_bid_label']);
                }
                $this->warn('    '.$ad['verdict']);
            }
        }

        return self::SUCCESS;
    }
}
