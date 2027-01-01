<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AmazonDatasheet extends Model
{
    use HasFactory;

    protected $table = 'amazon_datsheets';

    protected $fillable = [
        'units_ordered_l7',
        'units_ordered_l15',
        'units_ordered_l30',
        'units_ordered_l60',
        'units_ordered_l90',
        'sessions_l1',
        'sessions_l7',
        'sessions_l15',
        'sessions_l30',
        'sessions_l60',
        'sessions_l90',
        'buy_box_percentage',
        'asin',
        'amazon_title',
        'sku',
        'price',
        'organic_views',
        'sold',
        'listing_status',
    ];

    /**
     * Collapse NBSP and runs of whitespace; uppercase. Used to prefer an exact
     * Product Master MSKU when multiple amazon_datsheets rows share one lookup key.
     */
    public static function normalizeSkuSpaces(?string $sku): string
    {
        if ($sku === null || $sku === '') {
            return '';
        }

        return strtoupper(preg_replace('/\s+/u', ' ', trim(str_replace("\xC2\xA0", ' ', $sku))) ?? '');
    }

    /**
     * Normalize a SKU the same way the amazon-tabulator-view page does for its
     * amazon_datsheets lookup: uppercase, NBSP -> space, trim, then remove ALL
     * spaces (so "DP 200 1 Pcs" and "DP200 1Pcs" map to the same key). Used so
     * /map-issues resolves the same listed/stock rows as the Amazon page.
     */
    public static function normalizeSkuForLookup(?string $sku): string
    {
        if ($sku === null) {
            return '';
        }
        $clean = strtoupper(str_replace("\xC2\xA0", ' ', trim($sku)));
        $clean = str_replace(' ', '', $clean);

        // Fold trailing piece-count spelling drift so "2 PCS" / "2PCS" / "2PIECES"
        // all match the datasheet's "2PC" (same idea as ReverbProduct::normalizeSkuForLookup).
        return preg_replace('/(\d+)(PCS?|PIECES?)$/', '$1PC', $clean);
    }

    /**
     * All datasheet rows grouped by {@see normalizeSkuForLookup}.
     * Callers must resolve collisions with {@see pickBestForProductSku}.
     *
     * @return Collection<string, Collection<int, self>>
     */
    public static function groupedByNormalizedSku(): Collection
    {
        return self::query()->get()->groupBy(function ($item) {
            return self::normalizeSkuForLookup($item->sku ?? '');
        });
    }

    /**
     * Map Product Master / grid SKUs to ASINs the same way /amazon-tabulator-view does:
     * compact lookup via {@see normalizeSkuForLookup}, then {@see pickBestForProductSku}.
     * Results are keyed by the original requested SKU so "GS EL Power" still resolves
     * when the datasheet row is stored as "GS EL POWER".
     *
     * @param  list<string>  $productSkus
     * @param  Collection<int, self>|iterable<int, object>|null  $candidates
     * @return array<string, string> product sku => ASIN
     */
    public static function asinsByProductSkus(array $productSkus, $candidates = null): array
    {
        $productSkus = array_values(array_unique(array_filter(array_map(
            static fn ($s) => trim((string) $s),
            $productSkus
        ))));
        if ($productSkus === []) {
            return [];
        }

        if ($candidates === null) {
            $candidates = self::query()
                ->whereNotNull('asin')
                ->where('asin', '!=', '')
                ->get(['id', 'sku', 'asin', 'price', 'updated_at']);
        }

        $grouped = collect($candidates)
            ->filter(static fn ($row) => trim((string) ($row->asin ?? '')) !== '')
            ->groupBy(static fn ($row) => self::normalizeSkuForLookup($row->sku ?? ''));

        $out = [];
        foreach ($productSkus as $sku) {
            $key = self::normalizeSkuForLookup($sku);
            if ($key === '') {
                continue;
            }
            $sheet = self::pickBestForProductSku($sku, $grouped->get($key));
            $asin = strtoupper(trim((string) ($sheet->asin ?? '')));
            if ($asin !== '') {
                $out[$sku] = $asin;
            }
        }

        return $out;
    }

    /**
     * When several amazon_datsheets rows share one compact key (e.g. "SS ECO 2PK ORG WoB"
     * and "SSECO2PKORGWoB"), prefer the space-normalized exact Product Master MSKU.
     * Otherwise prefer a priced row with the newest updated_at.
     *
     * @param  Collection<int, self>|iterable<int, self>|null  $candidates
     */
    public static function pickBestForProductSku(string $productSku, $candidates): ?self
    {
        $candidates = collect($candidates)->filter()->values();
        if ($candidates->isEmpty()) {
            return null;
        }
        if ($candidates->count() === 1) {
            return $candidates->first();
        }

        $want = self::normalizeSkuSpaces($productSku);
        if ($want !== '') {
            $exact = $candidates->first(
                fn ($row) => self::normalizeSkuSpaces($row->sku ?? '') === $want
            );
            if ($exact) {
                return $exact;
            }
        }

        return $candidates->sortByDesc(function ($row) {
            $hasPrice = (is_numeric($row->price) && (float) $row->price > 0) ? 1 : 0;
            $ts = $row->updated_at ? $row->updated_at->getTimestamp() : 0;

            return sprintf('%d-%020d-%d', $hasPrice, $ts, (int) ($row->id ?? 0));
        })->first();
    }

    /**
     * One ASIN can sit on two sheet rows ("DP 200 1PCS" and "DP 200 1 Pcs").
     * The push must use the row that matches the SKU on the page.
     *
     * @param  Collection<int, self>|iterable<int, self>|null  $rows
     */
    public static function sellerSkuFromAsinRows($rows, ?string $preferredSku = null): ?string
    {
        $rows = collect($rows)->filter(function ($row) {
            return trim((string) ($row->sku ?? '')) !== '';
        })->values();
        if ($rows->isEmpty()) {
            return null;
        }

        $preferred = trim(str_replace("\xc2\xa0", ' ', (string) $preferredSku));
        $picked = $preferred !== ''
            ? self::pickBestForProductSku($preferred, $rows)
            : $rows->sortBy(fn ($row) => (int) ($row->id ?? 0))->first();
        $sku = trim((string) ($picked->sku ?? ''));

        return $sku !== '' ? $sku : null;
    }

    /**
     * Sales & Traffic buyBoxPercentage is usually 0–100. Some payloads send 0–1.
     */
    public static function normalizeBuyBoxPercentage(mixed $raw): ?float
    {
        if (! is_numeric($raw)) {
            return null;
        }
        $n = (float) $raw;
        if ($n < 0) {
            return null;
        }
        if ($n > 0 && $n < 1) {
            $n *= 100;
        }

        return round(min($n, 100), 2);
    }

    /**
     * Match Product Master / grid key to `amazon_datsheets.sku` (spaces + case insensitive)
     * and return the stored seller MSKU string for SP-API Listings calls.
     *
     * If the grid sends a **short** code (e.g. "CS 04 2W") and the sheet has the full MSKU
     * ("CS 04 2W WoG"), exact match fails; a second pass finds a **unique** row whose
     * space-stripped MSKU starts with the same prefix (min 6 compact chars) so Listings
     * API gets the real seller SKU.
     */
    public static function resolveSellerMskuByProductKey(string $productOrGridSku): ?string
    {
        $raw = trim(str_replace("\xc2\xa0", ' ', $productOrGridSku));
        if ($raw === '') {
            return null;
        }

        // Amazon seller SKUs are case-sensitive. The listings report has the
        // spelling Seller Central accepts; the datasheet can drift (GH ST 3Pcs
        // vs GH ST 3PCS, GRack 7N1 vs GRACK 7N1) and then Buy Box / price
        // pulls fail with "invalid SKU", leaving Analytics on a stale price.
        $fromListing = self::sellerSkuFromListingsReport($raw);
        if ($fromListing !== null) {
            return $fromListing;
        }

        $normSpace = self::normalizeSkuSpaces($raw);
        $compact = strtoupper(str_replace([' ', "\xc2\xa0"], '', $raw));

        $compactExpr = 'UPPER(REPLACE(REPLACE(TRIM(sku), " ", ""), CHAR(9), ""))';

        $candidates = self::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where(function ($q) use ($normSpace, $compact, $compactExpr) {
                $q->whereRaw('UPPER(TRIM(sku)) = ?', [$normSpace])
                    ->orWhereRaw("{$compactExpr} = ?", [$compact]);
            })
            ->orderBy('id')
            ->get();

        $row = self::pickBestForProductSku($raw, $candidates);

        if (! $row && strlen($compact) >= 6) {
            $prefixCandidates = self::query()
                ->whereNotNull('sku')
                ->where('sku', '!=', '')
                ->whereRaw("{$compactExpr} LIKE ?", [$compact . '%'])
                ->orderBy('id')
                ->get();

            if ($prefixCandidates->count() === 1) {
                $row = $prefixCandidates->first();
            }
        }

        if (! $row) {
            return null;
        }

        $out = trim((string) ($row->sku ?? ''));

        return $out !== '' ? $out : null;
    }

    /**
     * Exact Amazon seller SKU from the merchant listings report, if one matches
     * this product / grid SKU by case, spaces, or the PCS/PC fold.
     */
    public static function sellerSkuFromListingsReport(string $productOrGridSku): ?string
    {
        $raw = trim(str_replace("\xc2\xa0", ' ', $productOrGridSku));
        if ($raw === '' || ! Schema::hasTable('amazon_listings_raw') || ! Schema::hasColumn('amazon_listings_raw', 'seller_sku')) {
            return null;
        }

        $upper = strtoupper($raw);
        $noSpace = strtoupper(str_replace([' ', "\xc2\xa0"], '', $raw));
        $compact = self::normalizeSkuForLookup($raw);
        $noSpaceExpr = 'UPPER(REPLACE(REPLACE(TRIM(seller_sku), UNHEX(\'C2A0\'), ""), " ", ""))';

        try {
            $listingSkus = DB::table('amazon_listings_raw')
                ->whereNotNull('seller_sku')
                ->where('seller_sku', '!=', '')
                ->where(function ($q) use ($raw, $upper, $noSpace, $compact, $noSpaceExpr) {
                    $q->where('seller_sku', $raw)
                        ->orWhereRaw('UPPER(TRIM(REPLACE(seller_sku, UNHEX(\'C2A0\'), " "))) = ?', [$upper])
                        ->orWhereRaw("{$noSpaceExpr} = ?", [$noSpace]);
                    if ($compact !== '' && $compact !== $noSpace) {
                        $q->orWhereRaw("{$noSpaceExpr} = ?", [$compact]);
                    }
                })
                ->pluck('seller_sku')
                ->all();
        } catch (\Throwable $e) {
            return null;
        }

        return self::pickSellerSkuFromListingSkus($raw, $listingSkus);
    }

    /**
     * Choose the listings-report seller SKU for a product / grid key.
     *
     * @param  list<mixed>  $listingSkus
     */
    public static function pickSellerSkuFromListingSkus(string $productOrGridSku, array $listingSkus): ?string
    {
        $raw = trim(str_replace("\xc2\xa0", ' ', $productOrGridSku));
        if ($raw === '') {
            return null;
        }

        $wantUpper = strtoupper($raw);
        $wantNoSpace = strtoupper(str_replace([' ', "\xc2\xa0"], '', $raw));
        $wantCompact = self::normalizeSkuForLookup($raw);
        $exact = null;
        $caseMatch = [];
        $compactMatch = [];

        foreach ($listingSkus as $listingSku) {
            $sku = trim(str_replace("\xc2\xa0", ' ', (string) $listingSku));
            if ($sku === '') {
                continue;
            }
            if ($sku === $raw) {
                $exact = $sku;
                break;
            }
            $upper = strtoupper($sku);
            $noSpace = strtoupper(str_replace([' ', "\xc2\xa0"], '', $sku));
            if ($upper === $wantUpper || $noSpace === $wantNoSpace) {
                $caseMatch[] = $sku;
                continue;
            }
            if ($wantCompact !== '' && self::normalizeSkuForLookup($sku) === $wantCompact) {
                $compactMatch[] = $sku;
            }
        }

        if ($exact !== null) {
            return $exact;
        }

        return self::preferMerchantListingSku($caseMatch)
            ?? self::preferMerchantListingSku($compactMatch);
    }

    /**
     * Prefer the merchant (non-FBA / non-FBM suffix) listing when several
     * spellings share one compact key.
     *
     * @param  list<string>  $skus
     */
    private static function preferMerchantListingSku(array $skus): ?string
    {
        $skus = array_values(array_unique($skus));
        if ($skus === []) {
            return null;
        }

        foreach ($skus as $sku) {
            if (! preg_match('/\s(FBA|FBM)$/i', $sku)) {
                return $sku;
            }
        }

        return $skus[0];
    }
}
