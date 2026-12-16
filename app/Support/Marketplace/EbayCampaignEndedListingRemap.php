<?php

namespace App\Support\Marketplace;

use App\Models\EbayMetric;
use App\Services\Support\EbaySellInventoryListingResolver;
use Illuminate\Support\Facades\DB;

/**
 * When a Promoted Listing ends and the SKU is relisted, ebay_metrics keeps the
 * new item_id but ebay_campaign_ads still points at the ended one.
 */
final class EbayCampaignEndedListingRemap
{
    /**
     * Live eBay item_id for a SKU (prefer a non-ended metrics row, then Inventory API).
     *
     * @param  class-string  $metricClass
     */
    public static function liveItemIdForSku(
        ?string $sku,
        string $fallback = '',
        ?string $token = null,
        string $metricClass = EbayMetric::class,
    ): string {
        return self::resolveLiveListing($sku, $fallback, $token, $metricClass)['listing_id'];
    }

    /**
     * Find the current live listing when the campaign-ads row still has an
     * ended item_id. Tries the exact SKU, then OPEN BOX / USED / pack suffixes
     * (e.g. "KBB BLK HD OPEN BOX" → "KBB BLK HD", "CM 001 2Pcs" → "CM 001").
     *
     * @param  class-string  $metricClass
     * @return array{listing_id: string, sku: string, metric: ?object}
     */
    public static function resolveLiveListing(
        ?string $sku,
        string $fallback = '',
        ?string $token = null,
        string $metricClass = EbayMetric::class,
    ): array {
        $sku = trim((string) $sku);
        $fallback = trim($fallback);
        $empty = ['listing_id' => $fallback, 'sku' => $sku, 'metric' => null];
        if ($sku === '') {
            return $empty;
        }

        foreach (self::skuCandidates($sku) as $candidate) {
            $live = EbayListingEnded::preferredRow($metricClass, $candidate);
            $fromMetrics = trim((string) ($live?->item_id ?? ''));
            if ($fromMetrics !== '' && ! EbayListingEnded::isEnded($live->listing_status ?? null)) {
                return [
                    'listing_id' => $fromMetrics,
                    'sku' => trim((string) ($live->sku ?? $candidate)),
                    'metric' => $live,
                ];
            }

            if ($token) {
                $fromApi = EbaySellInventoryListingResolver::resolveListingIdBySku($token, $candidate);
                if (is_string($fromApi) && $fromApi !== '') {
                    $metric = $metricClass::query()->where('item_id', $fromApi)->first()
                        ?: EbayListingEnded::preferredRow($metricClass, $candidate);

                    return [
                        'listing_id' => $fromApi,
                        'sku' => trim((string) ($metric?->sku ?? $candidate)),
                        'metric' => $metric,
                    ];
                }
            }
        }

        $live = EbayListingEnded::preferredRow($metricClass, $sku);

        return [
            'listing_id' => $fallback !== '' ? $fallback : trim((string) ($live?->item_id ?? '')),
            'sku' => $sku,
            'metric' => $live,
        ];
    }

    /** @return list<string> */
    public static function skuCandidates(string $sku): array
    {
        $sku = trim(preg_replace('/\s+/u', ' ', $sku) ?? $sku);
        if ($sku === '') {
            return [];
        }

        $out = [$sku];
        $base = $sku;
        foreach (['OPEN BOX', 'OPENBOX', 'USED'] as $noise) {
            if (stripos($base, $noise) !== false) {
                $base = trim(preg_replace('/\s+/u', ' ', str_ireplace($noise, '', $base)) ?? $base);
                if ($base !== '' && strcasecmp($base, $sku) !== 0) {
                    $out[] = $base;
                }
            }
        }
        $stripped = trim((string) preg_replace('/\s+\d+\s*(pcs?|pieces?|pk|pack)\s*$/i', '', $base));
        if ($stripped !== '' && strcasecmp($stripped, $base) !== 0) {
            $out[] = $stripped;
        }

        return array_values(array_unique($out));
    }

    /**
     * Point the campaign-ads row at the new listing id. Drops the stale ENDED
     * row when the live listing already has its own row.
     *
     * @return string listing_id to use after remap
     */
    public static function remapAdsRow(string $adsTable, string $oldId, string $newId, ?string $sku = null): string
    {
        $oldId = trim($oldId);
        $newId = trim($newId);
        if ($oldId === '' || $newId === '' || $oldId === $newId) {
            return $oldId !== '' ? $oldId : $newId;
        }

        $existingNew = DB::table($adsTable)->where('listing_id', $newId)->first();
        if ($existingNew) {
            self::audit($adsTable, $oldId, $newId, 'archive_row', 'ended_row_superseded');
            DB::table($adsTable)->where('listing_id', $oldId)->delete();

            return $newId;
        }
        self::audit($adsTable, $oldId, $newId, 'remap_row', 'ended_row_relisted');

        $payload = [
            'listing_id' => $newId,
            'campaign_id' => null,
            'campaign_name' => null,
            'funding_strategy' => null,
            'campaign_status' => null,
            'ad_id' => null,
            'bid_percentage' => null,
            'updated_at' => now(),
        ];
        if ($sku !== null && trim($sku) !== '') {
            $payload['sku'] = trim($sku);
        }

        DB::table($adsTable)->where('listing_id', $oldId)->update($payload);

        return $newId;
    }

    /**
     * Keep the whole "before" row of every ad row this remap removes or rewrites, so it is never lost for good.
     * Best effort: a missing audit table (migration not run yet) must not stop the remap.
     */
    private static function audit(string $adsTable, string $oldId, string $newId, string $action, string $reason): void
    {
        try {
            if (! \Illuminate\Support\Facades\Schema::hasTable('ebay_ad_reconcile_audit')) {
                return;
            }
            $account = match ($adsTable) {
                'ebay2_campaign_ads' => 'ebay2',
                'ebay3_campaign_ads' => 'ebay3',
                default => 'ebay1',
            };
            foreach (DB::table($adsTable)->where('listing_id', $oldId)->get() as $row) {
                DB::table('ebay_ad_reconcile_audit')->insert([
                    'run_id' => null, 'account' => $account, 'action' => $action, 'ads_row_id' => $row->id,
                    'listing_id' => (string) $row->listing_id, 'new_listing_id' => $newId, 'sku' => $row->sku ?? null,
                    'reason' => $reason, 'before_row' => json_encode($row), 'created_at' => now(),
                ]);
            }
        } catch (\Throwable) {
            // never let bookkeeping break the remap
        }
    }

    /**
     * Remap every ENDED campaign-ads row whose SKU has a newer live item_id.
     *
     * @param  class-string  $metricClass
     */
    public static function remapEndedRows(string $adsTable, string $metricClass = EbayMetric::class): int
    {
        $ended = DB::table($adsTable)
            ->whereRaw("UPPER(TRIM(COALESCE(campaign_status, ''))) = 'ENDED'")
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->get(['listing_id', 'sku']);

        if ($ended->isEmpty()) {
            return 0;
        }

        $normSkus = $ended->pluck('sku')
            ->flatMap(fn ($s) => self::skuCandidates((string) $s))
            ->map(fn ($s) => strtoupper(trim((string) $s)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $placeholders = implode(',', array_fill(0, count($normSkus), '?'));
        $metrics = $metricClass::query()
            ->whereNotNull('item_id')
            ->whereRaw('UPPER(TRIM(sku)) IN ('.$placeholders.')', $normSkus)
            ->orderBy('id')
            ->get()
            ->groupBy(fn ($m) => strtoupper(trim((string) $m->sku)));

        $changed = 0;
        foreach ($ended as $row) {
            $oldId = trim((string) $row->listing_id);
            $sku = trim((string) $row->sku);
            if ($oldId === '' || $sku === '') {
                continue;
            }
            $live = null;
            $liveSku = $sku;
            foreach (self::skuCandidates($sku) as $candidate) {
                $live = EbayListingEnded::preferLiveMetric($metrics[strtoupper($candidate)] ?? []);
                if ($live && ! EbayListingEnded::isEnded($live->listing_status ?? null)) {
                    $liveSku = trim((string) ($live->sku ?? $candidate));
                    break;
                }
                $live = null;
            }
            $liveId = trim((string) ($live?->item_id ?? ''));
            if ($liveId === '' || $liveId === $oldId || EbayListingEnded::isEnded($live->listing_status ?? null)) {
                continue;
            }
            self::remapAdsRow($adsTable, $oldId, $liveId, $liveSku !== '' ? $liveSku : $sku);
            $changed++;
        }

        return $changed;
    }

    public static function isEndedListingError(string $msg): bool
    {
        $m = strtolower($msg);

        return str_contains($m, 'has ended')
            || str_contains($m, 'is invalid')
            || str_contains($m, 'invalid or has ended')
            || str_contains($m, 'no longer active')
            || EbayListingEnded::looksEndedError($msg);
    }

    /**
     * Skip RUNNING ads; remap ENDED SKUs to the current live listing id.
     *
     * @param  class-string  $metricClass
     * @return array{listing_id: string, ad: ?object, metric: ?object, sku: string, skip: ?string}
     */
    public static function resolveEnrollListing(
        string $adsTable,
        string $metricClass,
        string $requestedId,
        ?object $adRow,
        ?object $metric,
        ?string $token,
    ): array {
        $lid = (string) $requestedId;
        $sku = trim((string) ($adRow?->sku ?? $metric?->sku ?? ''));
        $status = strtoupper(trim((string) ($adRow?->campaign_status ?? '')));
        if (in_array($status, ['RUNNING', 'PAUSED', 'SYSTEM_PAUSED'], true)) {
            return [
                'listing_id' => $lid,
                'ad' => $adRow,
                'metric' => $metric,
                'sku' => $sku,
                'skip' => 'Already in a '.$status.' campaign',
            ];
        }

        $needsLive = in_array($status, ['ENDED', 'INACTIVE'], true)
            || ! $metric
            || EbayListingEnded::isEnded($metric->listing_status ?? null);
        if ($needsLive && $sku !== '') {
            $live = self::resolveLiveListing($sku, $lid, $token, $metricClass);
            $liveId = trim((string) ($live['listing_id'] ?? ''));
            $liveSku = trim((string) ($live['sku'] ?? $sku));
            if ($liveId !== '' && $liveId !== $lid) {
                $lid = self::remapAdsRow($adsTable, (string) $requestedId, $liveId, $liveSku !== '' ? $liveSku : $sku);
                $adRow = DB::table($adsTable)->where('listing_id', $lid)->first();
                $metric = $live['metric']
                    ?: $metricClass::query()->where('item_id', $lid)->first()
                    ?: EbayListingEnded::preferredRow($metricClass, $liveSku !== '' ? $liveSku : $sku);
                $sku = $liveSku !== '' ? $liveSku : $sku;
                $status = strtoupper(trim((string) ($adRow?->campaign_status ?? '')));
                if (in_array($status, ['RUNNING', 'PAUSED', 'SYSTEM_PAUSED'], true)) {
                    return [
                        'listing_id' => $lid,
                        'ad' => $adRow,
                        'metric' => $metric,
                        'sku' => $sku,
                        'skip' => 'SKU already '.$status.' on listing '.$lid,
                    ];
                }
            }
        }

        return [
            'listing_id' => $lid,
            'ad' => $adRow,
            'metric' => $metric,
            'sku' => $sku,
            'skip' => null,
        ];
    }
}
