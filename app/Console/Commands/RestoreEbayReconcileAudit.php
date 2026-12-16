<?php

namespace App\Console\Commands;

use App\Services\EbayAds\EbayAdsAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Puts back ad rows the relist reconciler archived, remapped or SKU-filled, from the full "before" row it saved.
 * Dry run unless --apply. Only touches the database; never calls eBay.
 */
class RestoreEbayReconcileAudit extends Command
{
    protected $signature = 'ebay:reconcile-restore
        {audit_id?* : audit row id(s) to restore}
        {--run= : restore every change of this reconcile run id}
        {--apply : actually write (default is a dry run)}';

    protected $description = 'Restore ad rows changed by ebay:reconcile-campaign-ads from ebay_ad_reconcile_audit';

    public function handle(): int
    {
        $q = DB::table('ebay_ad_reconcile_audit')->whereNull('restored_at');
        if ($this->option('run')) {
            $q->where('run_id', (int) $this->option('run'));
        } elseif ($this->argument('audit_id')) {
            $q->whereIn('id', array_map('intval', $this->argument('audit_id')));
        } else {
            $this->error('Give audit ids or --run=ID.');

            return self::FAILURE;
        }
        $apply = (bool) $this->option('apply');
        $this->info($apply ? 'Restoring…' : '[DRY RUN] nothing is written; add --apply to restore.');

        $failed = 0;
        foreach ($q->orderByDesc('id')->get() as $a) { // newest change first, so chained changes unwind in order
            $result = $this->restoreOne($a, $apply);
            $this->line(sprintf('  #%d %s row %s (%s → %s): %s', $a->id, $a->action, $a->ads_row_id, $a->listing_id, $a->new_listing_id ?: '-', $result));
            if (! str_starts_with($result, 'ok')) {
                $failed++;
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function restoreOne(object $a, bool $apply): string
    {
        try {
            $table = EbayAdsAccount::make((string) $a->account)->adsTable;
        } catch (\Throwable) {
            return 'skipped: account not supported';
        }
        $before = json_decode((string) $a->before_row, true);
        if (! is_array($before) || ! isset($before['id'])) {
            return 'skipped: no usable snapshot';
        }
        $cols = Schema::getColumnListing($table);
        $before = array_intersect_key($before, array_flip($cols));
        $id = (int) $before['id'];
        $current = DB::table($table)->where('id', $id)->first();

        if ($a->action === 'archive_row') {
            if ($current) {
                return 'skipped: a row with this id exists again';
            }
            if ($this->clash($table, $before, $id)) {
                return 'skipped: another row already holds this listing + campaign';
            }
            if ($apply) {
                DB::transaction(function () use ($table, $before, $a) {
                    DB::table($table)->insert($before);
                    DB::table('ebay_ad_reconcile_audit')->where('id', $a->id)->update(['restored_at' => now()]);
                });
            }

            return 'ok: row re-inserted with its original id';
        }

        if (! $current) {
            return 'skipped: the row no longer exists';
        }

        if ($a->action === 'remap_row') {
            if (trim((string) $current->listing_id) !== trim((string) $a->new_listing_id)) {
                return 'skipped: the row changed again since (listing id differs)';
            }
            if ($this->clash($table, $before, $id)) {
                return 'skipped: another row already holds the original listing + campaign';
            }
            if ($apply) {
                DB::transaction(function () use ($table, $before, $id, $a) {
                    DB::table($table)->where('id', $id)->update(array_diff_key($before, ['id' => 1]));
                    DB::table('ebay_ad_reconcile_audit')->where('id', $a->id)->update(['restored_at' => now()]);
                });
            }

            return 'ok: row put back to its original listing / campaign fields';
        }

        if ($a->action === 'clear_campaign') {
            // The sync turned a stale campaign row into a no-campaign row: put the campaign fields back.
            if (trim((string) $current->listing_id) !== trim((string) ($before['listing_id'] ?? '')) || trim((string) ($current->campaign_id ?? '')) !== '') {
                return 'skipped: the row changed again since';
            }
            if ($this->clash($table, $before, $id)) {
                return 'skipped: another row already holds the original listing + campaign';
            }
            if ($apply) {
                DB::transaction(function () use ($table, $before, $id, $a) {
                    DB::table($table)->where('id', $id)->update(array_diff_key($before, ['id' => 1]));
                    DB::table('ebay_ad_reconcile_audit')->where('id', $a->id)->update(['restored_at' => now()]);
                });
            }

            return 'ok: campaign fields put back';
        }

        if ($a->action === 'sku_fill') {
            if (trim((string) $current->sku) !== trim((string) $a->sku)) {
                return 'skipped: the SKU changed again since';
            }
            if ($apply) {
                DB::transaction(function () use ($table, $before, $id, $a) {
                    DB::table($table)->where('id', $id)->update(['sku' => $before['sku'] ?? null]);
                    DB::table('ebay_ad_reconcile_audit')->where('id', $a->id)->update(['restored_at' => now()]);
                });
            }

            return 'ok: SKU cleared again';
        }

        return 'skipped: unknown action';
    }

    /** @param  array<string, mixed>  $before */
    private function clash(string $table, array $before, int $id): bool
    {
        $q = DB::table($table)->where('listing_id', $before['listing_id'] ?? '')->where('id', '!=', $id);
        $cid = trim((string) ($before['campaign_id'] ?? ''));
        $cid === '' ? $q->where(fn ($w) => $w->whereNull('campaign_id')->orWhere('campaign_id', '')) : $q->where('campaign_id', $cid);

        return $q->exists();
    }
}
