<?php

namespace App\Http\Controllers\MarketPlace;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProductMaster\TechnicalSpecificationsController;
use App\Models\EbayDataView;
use App\Models\EbayMetric;
use App\Support\Marketplace\EbayListingEnded;
use App\Models\ProductMaster;
use App\Services\EbayApiService;
use App\Services\Support\EbayTradingReviseItem;
use App\Services\MarketplaceManager\EbayLiveListingMapper;
use App\Support\Marketplace\AutomatedListingPage;
use App\Support\Marketplace\EbayCategoryTree;
use App\Support\Marketplace\EbaySpricePush;
use App\Support\Marketplace\ProductUpc;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * "Ebay1 Data": every eBay 1 listing row (the same Listed / Missing L decision as Listing eBay),
 * with the eBay 1 metrics of the SKU, shown category wise in tabs.
 */
class Ebay1DataController extends Controller
{
    /**
     * The eBay account this page works on. eBay 2 and eBay 3 extend this controller and only override this:
     * their own tables (ebay2_item_specifics ...), metrics, listing channel and eBay API service.
     * eBay 1 is the main page: what is changed there is repeated on the eBay 2 and eBay 3 pages.
     *
     * @return array{key: string, label: string, prefix: string, registry: string, base: string, metric: class-string, dataView: class-string, service: class-string, main: bool}
     */
    protected function cfg(): array
    {
        return [
            'key' => 'ebay1',
            'label' => 'eBay 1',
            'prefix' => 'ebay1',
            'registry' => 'ebay',
            'base' => '/ebay1-data',
            'metric' => EbayMetric::class,
            'dataView' => EbayDataView::class,
            'service' => EbayApiService::class,
            'main' => true,
        ];
    }

    /** Name of the title column as the page shows it (also the Edit Column name). */
    protected function titleName(): string
    {
        return (string) ($this->cfg()['title_name'] ?? 'eBay title');
    }

    protected function priceName(): string
    {
        return (string) ($this->cfg()['price_name'] ?? 'Price');
    }

    protected function titleMax(): int
    {
        return (int) ($this->cfg()['title_max'] ?? 80);
    }

    /** eBay shows a UPC column filled from CP Master; other channels do not. */
    protected function hasUpcColumn(): bool
    {
        return true;
    }

    /** The UPC column is shown on the page (CP Master code). A channel can show it without pushing it (Amz Data). */
    protected function showsUpcColumn(): bool
    {
        return $this->hasUpcColumn();
    }

    /**
     * Hook: columns a channel adds to the item specifics of a SKU (Temu: the attribute list of its category).
     *
     * @param  array<string, mixed>  $specifics
     * @param  array{category_path: string, specifics: array<string, mixed>}|null  $live
     * @return array<string, mixed>
     */
    protected function withChannelColumns(array $specifics, string $category, ?array $live): array
    {
        return $specifics;
    }

    /**
     * The eBay page fills Brand, MPN, Model and a few others with fixed values. A channel that shows the
     * marketplace's own values (Temu) turns this off, or the fetched values would be overwritten on every load.
     */
    protected function fillsFixedValues(): bool
    {
        return true;
    }

    /**
     * Manufacturer (5 Core), Condition (New) and Country of Origin (China): a missing listing always gets them, a listed one
     * only where the cell is blank. A channel that keeps the marketplace's own values can still turn just these on (TikTok).
     */
    protected function fillsMissingFixedValues(): bool
    {
        return $this->fillsFixedValues();
    }

    /**
     * Columns that always carry the exact SKU of their row, on every marketplace page. MPN and Model everywhere; a
     * marketplace with its own attribute names (Amazon, Temu, TikTok, other channels) also gets their usual aliases,
     * filled only where the category already has that column.
     *
     * @return array<string, string> aspect key => column name
     */
    protected function skuColumnMap(): array
    {
        $map = ['mpn' => 'MPN', 'model' => 'Model'];
        if (! $this->createsSkuColumns()) {
            $map += ['modelnumber' => 'Model Number', 'partnumber' => 'Part Number', 'manufacturerpartnumber' => 'Manufacturer Part Number'];
        }

        return $map;
    }

    /**
     * True on the eBay pages: MPN and Model are created for every SKU even when its category has no such column
     * (eBay accepts free item specifics). The other marketplaces only fill the columns their category defines.
     */
    protected function createsSkuColumns(): bool
    {
        return ($this->cfg()['channel'] ?? 'ebay') === 'ebay';
    }

    /** Hook: extra keys of the rows answer. @return array<string, mixed> */
    protected function rowsExtra(): array
    {
        return [];
    }

    /**
     * Hook: the title a channel shows from Title Master, by SKU key. A SKU without one keeps the title of its metrics.
     *
     * @return array<string, string>
     */
    protected function masterTitlesBySku(): array
    {
        return [];
    }

    /**
     * Hook: title, price and stock a page shows when the marketplace itself gave none (no API sync): taken from our masters.
     * Only blank cells use these values; what the marketplace holds always wins.
     *
     * @param  iterable<int, object>  $listing
     * @return array<string, array{title?: string, price?: float, stock?: float}>  SKU key => values
     */
    protected function masterRowValues(iterable $listing): array
    {
        return [];
    }

    /**
     * Hook: fills blank cells of the item specifics of a SKU from another source (Amz Data: the eBay 1 values).
     * Only columns the SKU already has are filled; no column is added.
     *
     * @param  array<string, mixed>  $specifics
     * @return array<string, mixed>
     */
    protected function fillSpecificsFromElsewhere(array $specifics, string $skuKey, string $sku = '', string $category = ''): array
    {
        return $specifics;
    }

    /**
     * Hook: the listing rows of the channel (CP Master SKUs with INV, REQ / NRL, Listed and the listing id).
     * Amazon builds its own, because its listing page does not use the channel registry.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    protected function listingRows(): \Illuminate\Support\Collection
    {
        return AutomatedListingPage::rows($this->cfg()['registry'], false, false);
    }

    /** Category Master column that holds this channel's category path of a SKU. */
    protected function categoryMasterColumn(): string
    {
        return 'category_ebay';
    }

    /** Table of this channel, e.g. t('item_specifics') = ebay1_item_specifics / ebay2_item_specifics. */
    protected function t(string $name): string
    {
        return $this->cfg()['prefix'].'_'.$name;
    }

    protected function cacheKey(string $name): string
    {
        return $this->cfg()['prefix'].'data.'.$name;
    }

    protected function metricsTable(): string
    {
        return (new ($this->cfg()['metric']))->getTable();
    }

    /** eBay item ID of the live listing of a SKU on this account, '' when it has none. */
    protected function liveItemId(string $sku): string
    {
        $metric = EbayListingEnded::preferredRow($this->cfg()['metric'], $sku);
        $itemId = trim((string) ($metric->item_id ?? ''));
        if ($metric === null
            || $itemId === ''
            || str_starts_with($itemId, 'UNSOLD-')
            || strcasecmp($itemId, $sku) === 0
            || EbayListingEnded::isEnded($metric->listing_status ?? null)
            || EbayListingEnded::isNotListed($metric->listing_status ?? null)) {
            return '';
        }

        return $itemId;
    }

    public function index(Request $request)
    {
        $cfg = $this->cfg();

        return view('market-places.ebay1-data', [
            'mode' => $request->query('mode', ''),
            'demo' => $request->query('demo', ''),
            'ebayCfg' => $cfg + ['dimwt' => $this->dimWtEnabled(), 'dimwt_note' => $this->dimWtNote(), 'dimwt_noid' => ! $this->dimWtNeedsLiveId()],
        ]);
    }

    /**
     * GET /ebay1-data/rows
     */
    public function rows(Request $request)
    {
        try {
            @set_time_limit(300);
            @ini_set('memory_limit', '512M');

            $listing = $this->listingRows();
            $metrics = $this->metricsBySku();
            $pulled = $this->pulledSpecificsBySku();
            $categories = $this->categoriesBySku($listing);
            // eBay pages only: Auto Push checks the live category of every SKU that has a category in the app.
            $catSync = str_starts_with((string) ($this->cfg()['key'] ?? ''), 'ebay');
            $extras = $this->extraColumnsByCategory();
            $sources = $this->columnSourcesByCategory();
            $mainHeads = $this->mainHeads();
            $copyHeads = $this->ebay1CopyHeads($listing);
            $techSpecs = ($extras === [] && $sources === [] && $mainHeads === null && $copyHeads === null) ? [] : $this->technicalSpecValuesBySku();
            $masterTitles = $this->masterTitlesBySku();
            $masterRow = $this->masterRowValues($listing);

            // UPC column: the code held in CP Master (product_master), as on Technical Specifications.
            $cpUpc = ProductUpc::forSkus($listing->map(static fn ($item) => trim((string) ($item->sku ?? '')))->filter()->values()->all());

            // Item specifics edited by hand and not pushed yet, and the stored value of every SKU before autofill:
            // the cells of both kinds are what Auto Push sends.
            $pendingByKey = $this->pendingSpecificsBySku();
            $upcPushed = $this->upcPushedMap();
            $origByIndex = [];

            $data = [];
            foreach ($listing as $item) {
                $sku = trim((string) ($item->sku ?? ''));
                if ($this->isParentRow($sku, (string) ($item->parent ?? ''))) {
                    continue;
                }
                $key = $this->skuKey($sku);
                $metric = $metrics[$key] ?? [];
                $live = $pulled[$key] ?? null;
                // The live eBay category of a pulled listing wins over the sheet categories.
                $category = ($live['category_path'] ?? '') !== '' ? $live['category_path'] : ($categories[$key] ?? '');

                // Columns added by hand to this category tab: the value comes from Technical Specifications.
                $specifics = $this->withChannelColumns($live['specifics'] ?? [], $category, $live);
                $specifics = $this->fillSpecificsFromElsewhere($specifics, $key, $sku, $category);
                foreach ($extras[$this->categoryHash($category)] ?? [] as $extraKey => $extraName) {
                    $already = false;
                    foreach (array_keys($specifics) as $existingName) {
                        if ($this->aspectKey((string) $existingName) === $extraKey) {
                            $already = true;
                            break;
                        }
                    }
                    if (! $already) {
                        $specifics[$extraName] = (string) ($techSpecs[$key][$extraKey] ?? '');
                    }
                }

                // Source Data: the column always shows the current Technical Specifications value of its source column.
                // A blank source value leaves what the column already had.
                foreach ($sources[$this->categoryHash($category)] ?? [] as $columnKey => $map) {
                    $target = $map['column_name'];
                    foreach (array_keys($specifics) as $existingName) {
                        if ($this->aspectKey((string) $existingName) === $columnKey) {
                            $target = (string) $existingName;
                            break;
                        }
                    }
                    $value = (string) ($techSpecs[$key][$map['source_key']] ?? '');
                    if ($value !== '') {
                        $specifics[$target] = $value;
                    } elseif (! array_key_exists($target, $specifics)) {
                        $specifics[$target] = '';
                    }
                }

                // eBay 2 / eBay 3: every column head of the eBay 1 page (its category) is a column here too.
                if ($mainHeads !== null) {
                    $headHashes = [$this->categoryHash($category)];
                    if (isset($mainHeads['skuCat'][$key])) {
                        $headHashes[] = $mainHeads['skuCat'][$key];
                    }
                    $headHashes = array_values(array_unique($headHashes));
                    $haveKeys = [];
                    foreach (array_keys($specifics) as $existingName) {
                        $haveKeys[$this->aspectKey((string) $existingName)] = (string) $existingName;
                    }
                    $mainVals = $mainHeads['vals'][$key] ?? [];
                    foreach ($headHashes as $headHash) {
                        foreach ($mainHeads['byCat'][$headHash] ?? [] as $headKey => $headName) {
                            if (! isset($haveKeys[$headKey])) {
                                $specifics[$headName] = (string) ($techSpecs[$key][$headKey] ?? '') !== ''
                                    ? (string) $techSpecs[$key][$headKey]
                                    : (string) ($mainVals[$headKey] ?? '');
                                $haveKeys[$headKey] = $headName;
                            }
                        }
                        foreach ($mainHeads['sources'][$headHash] ?? [] as $headKey => $map) {
                            $value = (string) ($techSpecs[$key][$map['source_key']] ?? '');
                            if ($value !== '') {
                                $specifics[$haveKeys[$headKey] ?? $map['column_name']] = $value;
                            }
                        }
                    }
                    // Same column heads as eBay 1: a column eBay 1 does not have for this category is not shown here
                    // (eBay 2 / eBay 3 pulls bring many aspects eBay 1 never had). The stored value stays in the database.
                    $allowed = [];
                    foreach ($headHashes as $headHash) {
                        foreach ($mainHeads['byCat'][$headHash] ?? [] as $headKey => $headName) {
                            $allowed[$headKey] = true;
                        }
                    }
                    if ($allowed !== [] || $this->mirrorsHeadsExactly()) {
                        foreach ($specifics as $specName => $specValue) {
                            if (str_starts_with((string) $specName, '__')) {
                                continue;
                            }
                            $mk = $this->aspectKey((string) $specName);
                            // A page that mirrors the main page exactly shows only its heads, never a column that has just a stored value there.
                            if (! isset($allowed[$mk]) && (! isset($mainVals[$mk]) || $this->mirrorsHeadsExactly()) && ! $this->keepsOwnColumn($mk)) {
                                unset($specifics[$specName]);
                            }
                        }
                    }
                    // A cell still blank takes the value eBay 1 has for the same SKU (the same product), never over an own value.
                    if ($mainVals !== []) {
                        foreach ($specifics as $specName => $specValue) {
                            if (str_starts_with((string) $specName, '__') || (is_scalar($specValue) && trim((string) $specValue) !== '') || ! is_scalar($specValue) && $specValue !== null) {
                                continue;
                            }
                            $mk = $this->aspectKey((string) $specName);
                            if (isset($mainVals[$mk])) {
                                $specifics[$specName] = $mainVals[$mk];
                            }
                        }
                    }
                }

                // Every other marketplace: the column heads eBay 1 has for this SKU (its eBay 1 category heads and its own
                // eBay 1 specifics) are columns here too, blank cells filled with the eBay 1 value. The category of the SKU
                // on this page is not changed, a value of this page is never replaced, a column deleted from this tab stays off.
                if ($copyHeads !== null) {
                    $copyTab = $this->categoryHash($category);
                    $copyRemoved = $copyHeads['removed'][$copyTab] ?? [];
                    $copyNames = [];
                    foreach ($copyHeads['byCat'][$copyHeads['skuCat'][$key] ?? ''] ?? [] as $copyKey => $copyName) {
                        $copyNames[$copyKey] = $copyName;
                    }
                    foreach ($copyHeads['skuNames'][$key] ?? [] as $copyKey => $copyName) {
                        $copyNames[$copyKey] ??= $copyName;
                    }
                    if ($copyNames !== []) {
                        $copyHave = [];
                        foreach (array_keys($specifics) as $existingName) {
                            if (! str_starts_with((string) $existingName, '__')) {
                                $copyHave[$this->aspectKey((string) $existingName)] ??= (string) $existingName;
                            }
                        }
                        $copyVals = $copyHeads['vals'][$key] ?? [];
                        foreach ($copyNames as $copyKey => $copyName) {
                            if (isset($copyRemoved[$copyKey]) && ! isset($extras[$copyTab][$copyKey])) {
                                continue;
                            }
                            $copyValue = (string) ($copyVals[$copyKey] ?? '') !== '' ? (string) $copyVals[$copyKey] : (string) ($techSpecs[$key][$copyKey] ?? '');
                            if (! isset($copyHave[$copyKey])) {
                                $specifics[$copyName] = $copyValue;
                                $copyHave[$copyKey] = $copyName;
                            } elseif ($copyValue !== '') {
                                $ownValue = $specifics[$copyHave[$copyKey]] ?? null;
                                if ($ownValue === null || $ownValue === '' || (is_string($ownValue) && trim($ownValue) === '')) {
                                    $specifics[$copyHave[$copyKey]] = $copyValue;
                                }
                            }
                        }
                    }
                }

                // A title typed in Edit Column waits here until Push. It wins over the metrics title,
                // and it is not an item specific, so it must not become its own column.
                $pendingTitle = trim((string) ($specifics['__ebay_title'] ?? ''));
                $pendingPrice = is_numeric($specifics['__ebay_price'] ?? null) ? round((float) $specifics['__ebay_price'], 2) : null;
                unset($specifics['__ebay_title'], $specifics['__ebay_price']);
                // Any other reserved key (such as the Temu goods name kept with the pull) is not a column.
                foreach (array_keys($specifics) as $reservedName) {
                    if (str_starts_with((string) $reservedName, '__')) {
                        unset($specifics[$reservedName]);
                    }
                }

                // Brand is always 5 Core, and Durability Guarantee is always 30, as on Technical Specifications.
                // A channel that shows the marketplace's own values (Temu) still has Brand fixed to 5 Core.
                foreach (array_keys($specifics) as $specName) {
                    $aspect = $this->aspectKey((string) $specName);
                    if ($aspect === 'brand') {
                        $specifics[$specName] = '5 Core';
                    } elseif ($aspect === 'durabilityguarantee' && $this->fillsFixedValues()) {
                        $specifics[$specName] = '30';
                    }
                }

                // UPC is the CP Master code, else the barcode Amazon holds for the SKU (the same order Technical
                // Specifications and Push use). It replaces "Does not apply", "Not Applicable" and a blank cell, and every
                // SKU with a UPC gets the column. A SKU with no UPC anywhere leaves the cell as it was.
                $upc = (string) ($cpUpc[$sku]['upc'] ?? '');
                // Auto Push also sends the UPC: it is waiting when it is a real code that was not pushed to eBay yet.
                $upcDigits = preg_replace('/\D+/', '', $upc) ?? '';
                $upcPending = $this->hasUpcColumn()
                    && preg_match('/^\d{8,14}$/', $upcDigits) === 1
                    && ($upcPushed[$this->upcMarkerKey($sku)] ?? '') !== $upcDigits;
                // A page that only shows the code (Amz Data) gives every SKU the column, blank when CP Master has no code.
                if ($this->showsUpcColumn() && ($upc !== '' || ! $this->hasUpcColumn())) {
                    $upcName = null;
                    foreach (array_keys($specifics) as $specName) {
                        if ($this->aspectKey((string) $specName) === 'upc') {
                            $upcName = (string) $specName;
                            break;
                        }
                    }
                    $specifics[$upcName ?? 'UPC'] = $upc;
                }

                $itemId = trim((string) ($item->listing_id ?? ''));
                if ($itemId === '' && ! empty($metric['item_id']) && ! in_array((string) ($metric['listing_status'] ?? ''), ['inactive', 'ended', 'unsold', 'completed', 'sold', 'missing', 'not_listed'], true)) {
                    $itemId = trim((string) $metric['item_id']);
                }

                // The stored copy follows eBay, so it is what autofill is compared with. A SKU with no stored copy
                // (null) is never auto pushed from autofill.
                $origKeys = null;
                if ($live !== null) {
                    $origKeys = [];
                    foreach (($live['specifics'] ?? []) as $origName => $origValue) {
                        if (str_starts_with((string) $origName, '__')) {
                            continue;
                        }
                        $origKeys[$this->aspectKey((string) $origName)] = is_scalar($origValue) ? trim((string) $origValue) : '';
                    }
                }
                $origByIndex[count($data)] = $origKeys;

                $data[] = [
                    'parent' => (string) ($item->parent ?? ''),
                    'sku' => $sku,
                    'inv' => (float) ($item->INV ?? 0),
                    'sold_l30' => (float) ($item->L30 ?? 0),
                    'nr_req' => (string) ($item->nr_req ?? 'REQ'),
                    'listed' => (string) ($item->listed ?? 'Pending'),
                    'item_id' => $itemId,
                    'buyer_link' => (string) ($item->buyer_link ?? ($metric['ebay_link'] ?? '')),
                    'ebay_title' => $pendingTitle !== '' ? $pendingTitle : ($masterTitles[$key] ?? (trim((string) ($metric['ebay_title'] ?? '')) !== '' ? (string) $metric['ebay_title'] : (string) ($masterRow[$key]['title'] ?? ''))),
                    'title_pending' => $pendingTitle !== '',
                    'ebay_price' => $pendingPrice !== null ? $pendingPrice : ($this->num($metric['ebay_price'] ?? null) ?: $this->num($masterRow[$key]['price'] ?? null)),
                    'price_pending' => $pendingPrice !== null,
                    'ebay_stock' => $this->num($metric['ebay_stock'] ?? null) ?? $this->num($masterRow[$key]['stock'] ?? null),
                    'ebay_l7' => $this->num($metric['ebay_l7'] ?? null),
                    'ebay_l30' => $this->num($metric['ebay_l30'] ?? null),
                    'ebay_l60' => $this->num($metric['ebay_l60'] ?? null),
                    'views' => $this->num($metric['views'] ?? null),
                    'l7_views' => $this->num($metric['l7_views'] ?? null),
                    'l1_views' => $this->num($metric['l1_views'] ?? null),
                    'organic_clicks' => $this->num($metric['organic_clicks'] ?? null),
                    'listing_status' => (string) ($metric['listing_status'] ?? ''),
                    'inactive_reason' => (string) ($metric['inactive_reason'] ?? ''),
                    'report_date' => (string) ($metric['report_date'] ?? ''),
                    'category' => $category,
                    'cat_sync' => $catSync && trim((string) ($categories[$key] ?? '')) !== '',
                    'specs_pulled' => $live !== null,
                    'specifics' => $specifics,
                    'upc_pending' => $upcPending,
                    // The code itself is always given (a real code only): the Push UPC button and Auto Push send it
                    // even when the app thinks it was pushed before, and the server compares it with the live listing.
                    'upc_value' => ($this->hasUpcColumn() && preg_match('/^\d{8,14}$/', $upcDigits) === 1) ? $upcDigits : '',
                ] + $this->extraRowFields($key) + ($this->dimWtEnabled() ? $this->dimWtRowFields($key) : []);
            }

            // Autofill rules, applied to every SKU of a category that has the column, missing listings included
            // (a missing listing has no pulled copy, so it would otherwise show these cells blank):
            //  - MPN and Model always carry the exact SKU of their own row, whatever eBay or an edit had there.
            //  - Brand is always 5 Core and Durability Guarantee is always 30.
            //  - Manufacturer (5 Core), Condition (New) and Country of Origin (China) are always applied to a
            //    missing listing. A listed row keeps what it has and only gets them when the cell is blank.
            // Temu keeps the marketplace's values; only Brand is fixed there.
            // MPN and Model equal the SKU on EVERY marketplace page (also Temu, TikTok, Amazon and the others, which
            // keep their own values for the remaining columns).
            $skuColumns = $this->skuColumnMap();
            $createSkuColumns = $this->createsSkuColumns();
            $alwaysColumns = $this->fillsFixedValues() ? ['brand' => '5 Core', 'durabilityguarantee' => '30'] : ['brand' => '5 Core'];
            $missingColumns = $this->fillsMissingFixedValues() ? ['manufacturer' => '5 Core', 'condition' => 'New', 'countryoforigin' => 'China'] : [];
            $present = [];
            foreach ($data as $entry) {
                foreach (array_keys($entry['specifics']) as $specName) {
                    $k = $this->aspectKey((string) $specName);
                    if (isset($skuColumns[$k]) || isset($alwaysColumns[$k]) || isset($missingColumns[$k])) {
                        $present[$this->categoryHash((string) $entry['category'])][$k] = (string) $specName;
                    }
                }
            }
            $isBlank = static function (string $value): bool {
                return in_array(strtolower(trim($value)), ['', 'does not apply', 'not applicable'], true);
            };
            foreach ($data as $i => $entry) {
                $hash = $this->categoryHash((string) $entry['category']);
                $isMissingListing = ! in_array((string) $entry['listed'], ['Listed', 'Created'], true);
                // MPN and Model are created for every real SKU even when its category has no such column yet,
                // so a listing never keeps a wrong / missing MPN or Model: both always equal the SKU.
                $columnsHere = $present[$hash] ?? [];
                if ($createSkuColumns && ! $this->isParentRow((string) $entry['sku'], (string) ($entry['parent'] ?? ''))) {
                    foreach (['mpn', 'model'] as $fixedKey) {
                        $fixedName = $skuColumns[$fixedKey] ?? null;
                        if ($fixedName !== null && ! isset($columnsHere[$fixedKey])) {
                            $columnsHere[$fixedKey] = $fixedName;
                        }
                    }
                }
                foreach ($columnsHere as $k => $columnName) {
                    $target = $columnName;
                    foreach (array_keys($entry['specifics']) as $specName) {
                        if ($this->aspectKey((string) $specName) === $k) {
                            $target = (string) $specName;
                            break;
                        }
                    }
                    if (isset($skuColumns[$k])) {
                    $data[$i]['specifics'][$target] = (string) $entry['sku'];
                    } elseif (isset($alwaysColumns[$k])) {
                        $data[$i]['specifics'][$target] = $alwaysColumns[$k];
                    } elseif ($isMissingListing || $isBlank((string) ($entry['specifics'][$target] ?? ''))) {
                        $data[$i]['specifics'][$target] = $missingColumns[$k];
                    }
                }
            }

            // push_cols: the item specifics Auto Push sends for the SKU. Those edited by hand and not pushed yet,
            // plus those autofill changed (UPC is not an item specific: Auto Push sends it separately, see upc_pending).
            $autofillKeys = array_merge(array_keys($skuColumns), array_keys($alwaysColumns), array_keys($missingColumns));
            foreach ($data as $i => $entry) {
                $pendingKeys = $pendingByKey[$this->skuKey((string) $entry['sku'])] ?? [];
                $orig = $origByIndex[$i] ?? null;
                $cols = [];
                foreach ($entry['specifics'] as $specName => $specValue) {
                    $k = $this->aspectKey((string) $specName);
                    $val = is_scalar($specValue) ? trim((string) $specValue) : '';
                    if ($val === '' || $k === 'upc' || str_starts_with((string) $specName, '__')) {
                        continue;
                    }
                    $edited = isset($pendingKeys[$k]);
                    $autofilled = $orig !== null && in_array($k, $autofillKeys, true) && ($orig[$k] ?? '') !== $val;
                    // A live listing that was never pulled has no stored copy to compare with, so the autofilled MPN / Model /
                    // Brand / Durability Guarantee were shown on this page but never reached eBay (eBay kept "Not provided").
                    // Send those four for it; Manufacturer / Condition / Country stay untouched because eBay may hold its own.
                    if (! $autofilled && $orig === null && trim((string) ($entry['item_id'] ?? '')) !== ''
                        && in_array((string) $entry['listed'], ['Listed', 'Created'], true)
                        && in_array($k, array_merge(array_keys($skuColumns), array_keys($alwaysColumns)), true)) {
                        $autofilled = true;
                    }
                    if ($edited || $autofilled) {
                        $cols[] = (string) $specName;
                    }
                }
                $data[$i]['push_cols'] = $cols;
            }

            return response()->json(array_merge([
                'status' => 200,
                'data' => $data,
                'auto_push' => $this->autoPushEnabled(),
                'fixed_fills' => ['always' => $this->fillsFixedValues(), 'missing' => $this->fillsMissingFixedValues()],
                'cell_styles' => (object) $this->cellStylesMap(),
                'sources' => array_values(array_merge($this->columnSourceList(), $mainHeads['list'] ?? [])),
                'column_groups' => $this->columnGroups(),
            ], $this->rowsExtra()));
        } catch (\Throwable $e) {
            Log::error('Ebay1Data: rows failed', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => 500,
                'message' => 'Failed to load Ebay1 Data: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * POST /ebay1-data/delete-specific
     * Removes one item specific from the live eBay 1 listing of each SKU, then from the stored copy.
     * The stored copy is only changed for SKUs where eBay accepted the change (or never had it), so a failed SKU can be retried.
     */
    public function deleteSpecific(Request $request)
    {
        $this->rememberCopyRemoved($request);
        $validated = $request->validate([
            'name' => 'nullable|string|max:191',
            'names' => 'nullable|array|max:500',
            'names.*' => 'required|string|max:191',
            'category' => 'nullable|string|max:500',
            'items' => 'nullable|array|max:20',
            'items.*.sku' => 'required|string|max:191',
            'items.*.item_id' => 'nullable|string|max:64',
        ]);
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_item_specifics is missing).'], 500);
        }
        @set_time_limit(300);

        // One or several columns: every SKU is changed once on eBay, whatever the number of columns.
        // A column goes by its exact spelling (case and spacing aside). "Type-", "Type:" and "Type" are different
        // columns here even though the page shows them together: deleting "Type-" must never take the real "Type"
        // (required by eBay in many categories) off a listing.
        $exactOf = static fn (string $n): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $n) ?? $n));
        $names = [];
        foreach (array_merge((array) ($validated['names'] ?? []), isset($validated['name']) ? [$validated['name']] : []) as $candidate) {
            $candidate = trim((string) $candidate);
            if ($candidate !== '' && $this->aspectKey($candidate) !== '') {
                $names[$exactOf($candidate)] = $candidate;
            }
        }
        if ($names === []) {
            return response()->json(['success' => false, 'message' => 'Choose a column.'], 422);
        }
        $wantedExact = array_keys($names);
        // Only a plain name (letters, digits and single spaces) owns the shared key tables (Source Data, edited cells).
        // A spelling variant such as "Type-" leaves the key of the real column alone.
        $plainKeys = [];
        foreach ($wantedExact as $exact) {
            if ($exact === trim(preg_replace('/\s+/u', ' ', preg_replace('/[^a-z0-9 ]+/i', '', $exact) ?? $exact) ?? $exact)) {
                $plainKeys[] = $this->aspectKey($exact);
            }
        }

        // Columns added by hand to this category tab are dropped as well (the live listings below are separate).
        if (array_key_exists('category', $validated) && Schema::hasTable($this->t('extra_columns'))) {
            $hash = $this->categoryHash((string) $validated['category']);
            foreach (DB::table($this->t('extra_columns'))->where('category_hash', $hash)->get(['id', 'name']) as $extra) {
                if (in_array($exactOf((string) $extra->name), $wantedExact, true)) {
                    DB::table($this->t('extra_columns'))->where('id', $extra->id)->delete();
                }
            }
            if ($plainKeys !== [] && Schema::hasTable($this->t('column_sources'))) {
                DB::table($this->t('column_sources'))->where('category_hash', $hash)->whereIn('column_key', $plainKeys)->delete();
            }
            Cache::forget($this->cacheKey('column_options'));
        }
        $validated['items'] = $validated['items'] ?? [];
        $service = app($this->cfg()['service']);
        $results = [];

        // The app's own copy of the item specifics of a SKU loses the columns.
        $dropStored = function (string $key) use ($wantedExact, $plainKeys, $exactOf): void {
            if ($plainKeys !== [] && Schema::hasTable($this->t('pending_specifics'))) {
                DB::table($this->t('pending_specifics'))->where('sku', $key)->whereIn('name_key', $plainKeys)->delete();
            }
            $stored = DB::table($this->t('item_specifics'))->where('sku', $key)->first();
            if (! $stored) {
                return;
            }
            $decoded = json_decode((string) $stored->specifics, true);
            $decoded = is_array($decoded) ? $decoded : [];
            foreach (array_keys($decoded) as $storedName) {
                if (in_array($exactOf((string) $storedName), $wantedExact, true)) {
                    unset($decoded[$storedName]);
                }
            }
            DB::table($this->t('item_specifics'))->where('sku', $key)->update([
                'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        };
        // eBay answers that mean the listing is simply not there (ended, deleted, wrong id).
        $listingGone = static fn (string $message): bool => (bool) preg_match('/\b(not found|no longer|has ended|ended|closed|does not exist|invalid item)\b/i', $message);

        foreach ($validated['items'] as $entry) {
            $sku = trim((string) $entry['sku']);
            $itemId = trim((string) ($entry['item_id'] ?? ''));
            $key = $this->skuKey($sku);

            // No live listing: the columns are still removed in the app.
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $dropStored($key);
                $results[] = ['sku' => $sku, 'status' => 'app_only', 'message' => 'No eBay listing. Removed in the app.'];

                continue;
            }

            try {
                $item = $service->getItem($itemId);
                if (! is_array($item)) {
                    $why = trim((string) ($service->lastGetItemError ?? ''));
                    // The listing is not on eBay (any more): remove in the app anyway.
                    $dropStored($key);
                    $results[] = ['sku' => $sku, 'status' => 'app_only', 'message' => 'Listing not on eBay'.($why !== '' ? ' ('.$why.')' : '').'. Removed in the app.'];

                    continue;
                }
                $ctx = $service->tradingReviseContext();
                $result = EbayTradingReviseItem::removeItemSpecific(
                    $ctx['endpoint'],
                    $ctx['compatLevel'],
                    $ctx['devId'],
                    $ctx['appId'],
                    $ctx['certId'],
                    $ctx['siteId'],
                    $ctx['authToken'],
                    $item,
                    array_values($names),
                    true
                );
            } catch (\Throwable $e) {
                Log::warning('Ebay1Data: delete specific failed', ['sku' => $sku, 'names' => array_values($names), 'error' => $e->getMessage()]);
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];

                continue;
            }
            if (! ($result['success'] ?? false)) {
                $message = (string) ($result['message'] ?? 'eBay rejected the change.');
                if ($listingGone($message)) {
                    $dropStored($key);
                    $results[] = ['sku' => $sku, 'status' => 'app_only', 'message' => $message.' Removed in the app.'];
                } else {
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $message];
                }

                continue;
            }

            $dropStored($key);
            $results[] = [
                'sku' => $sku,
                'status' => ($result['removed'] ?? false) ? 'deleted' : 'absent',
                'message' => ($result['removed'] ?? false) ? 'Removed from eBay.' : 'Was not on the eBay listing.',
            ];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * POST /ebay1-data/pull
     * Read the item specifics currently on each live eBay 1 listing and store them.
     * An edit that has not been pushed yet is left as the user typed it.
     */
    public function pullFromEbay(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5',
            'skus.*' => 'required|string|max:191',
        ]);
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'The item specifics table is missing.'], 500);
        }
        @set_time_limit(180);

        $service = app($this->cfg()['service']);
        $pending = $this->pendingSpecificsBySku();
        $results = [];

        foreach ($data['skus'] as $sku) {
            $sku = trim((string) $sku);
            $itemId = $this->liveItemId($sku);
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'No live eBay listing.'];

                continue;
            }
            try {
                $response = $service->getItem($itemId);
            } catch (\Throwable $e) {
                Log::warning('Ebay1Data: pull failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];

                continue;
            }
            if (! is_array($response)) {
                $why = trim((string) ($service->lastGetItemError ?? ''));
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $why !== '' ? $why : 'eBay did not return the listing.'];

                continue;
            }
            $item = $response['Item'] ?? null;
            if (! is_array($item)) {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'eBay returned no item.'];

                continue;
            }
            $written = $this->storePulledSpecifics($sku, $itemId, $item, $pending[$this->skuKey($sku)] ?? []);
            if ($written === 0) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'eBay returned no item specifics. The saved values were left as they were.'];

                continue;
            }
            $results[] = ['sku' => $sku, 'status' => 'pulled', 'message' => 'Filled '.$written.' empty cell'.($written === 1 ? '' : 's').' from eBay 1.'];
        }

        Cache::forget($this->cacheKey('column_options'));

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * @param  array<string, mixed>  $item  GetItem Item node
     * @param  array<string, string>  $pending  aspect key => display name still waiting to be pushed
     * @return int How many empty cells were filled. Existing values are never cleared or replaced.
     */
    protected function storePulledSpecifics(string $sku, string $itemId, array $item, array $pending): int
    {
        $key = $this->skuKey($sku);
        $existing = DB::table($this->t('item_specifics'))->where('sku', $key)->first();
        $stored = [];
        if ($existing) {
            $decoded = json_decode((string) ($existing->specifics ?? ''), true);
            $stored = is_array($decoded) ? $decoded : [];
        }

        $live = [];
        foreach (EbayTradingReviseItem::normalizeItemSpecificsNameValueLists($item['ItemSpecifics'] ?? null) as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $values = array_values(array_filter((array) ($row['values'] ?? []), static fn ($v) => trim((string) $v) !== ''));
            if ($name !== '' && $values !== []) {
                $live[$name] = implode(', ', $values);
            }
        }
        foreach (EbayLiveListingMapper::variationSpecificsForSku($item, $sku) as $name => $value) {
            $name = trim((string) $name);
            $value = trim((string) $value);
            if ($name !== '' && $value !== '') {
                $live[$name] = $value;
            }
        }
        if ($live === []) {
            return 0;
        }

        $blank = static function (mixed $value): bool {
            $text = strtolower(trim(is_scalar($value) ? (string) $value : ''));

            return in_array($text, ['', 'does not apply', 'not applicable', '—'], true);
        };
        $merged = $stored;
        $filled = 0;
        foreach ($live as $name => $value) {
            if ($blank($value) || isset($pending[$this->aspectKey((string) $name)])) {
                continue;
            }
            $target = (string) $name;
            foreach (array_keys($merged) as $existingName) {
                if ($this->aspectKey((string) $existingName) === $this->aspectKey((string) $name)) {
                    $target = (string) $existingName;
                    break;
                }
            }
            if (! $blank($merged[$target] ?? '')) {
                continue;
            }
            $merged[$target] = $value;
            $filled++;
        }
        if ($filled === 0) {
            return 0;
        }

        $categoryId = trim((string) ($item['PrimaryCategory']['CategoryID'] ?? ''));
        $now = now();
        $payload = [
            'item_id' => $itemId,
            'category_id' => $categoryId !== '' ? mb_substr($categoryId, 0, 32) : ($existing->category_id ?? null),
            'category_path' => $existing->category_path ?? null,
            'specifics' => json_encode($merged, JSON_UNESCAPED_UNICODE),
            'pulled_at' => $now,
            'updated_at' => $now,
        ];
        if ($existing) {
            DB::table($this->t('item_specifics'))->where('sku', $key)->update($payload);
        } else {
            DB::table($this->t('item_specifics'))->insert($payload + [
                'sku' => $key,
                'created_at' => $now,
            ]);
        }

        return $filled;
    }

    /**
     * GET /ebay1-data/column-options
     * Every column name available on Technical Specifications, plus the item specifics already pulled here.
     */
    public function columnOptions()
    {
        $names = Cache::remember($this->cacheKey('column_options'), 600, function () {
            $found = [];
            try {
                $response = app(TechnicalSpecificationsController::class)->getData(request());
                $payload = $response->getData(true);
                foreach ((array) ($payload['ebay_aspects'] ?? []) as $name) {
                    $found[] = (string) $name;
                }
            } catch (\Throwable $e) {
                Log::warning('Ebay1Data: could not read Technical Specifications columns', ['error' => $e->getMessage()]);
            }
            if (Schema::hasTable($this->t('item_specifics'))) {
                foreach (DB::table($this->t('item_specifics'))->pluck('specifics') as $json) {
                    $decoded = json_decode((string) $json, true);
                    foreach (is_array($decoded) ? array_keys($decoded) : [] as $name) {
                        $found[] = (string) $name;
                    }
                }
            }
            if (Schema::hasTable($this->t('extra_columns'))) {
                foreach (DB::table($this->t('extra_columns'))->pluck('name') as $name) {
                    $found[] = (string) $name;
                }
            }

            $unique = [];
            foreach ($found as $name) {
                $name = trim($name);
                $key = $this->aspectKey($name);
                if ($name !== '' && $key !== '' && strlen($name) <= 120 && ! preg_match('/[{};<>]|text-decoration|^\./', $name) && ! isset($unique[$key])) {
                    $unique[$key] = $name;
                }
            }
            $list = array_values($unique);
            usort($list, static fn ($a, $b) => strcasecmp($a, $b));

            return $list;
        });

        return response()->json(['success' => true, 'columns' => $names]);
    }

    /**
     * POST /ebay1-data/add-column
     * Adds a column to one category tab. The name is also written as a blank specification on the category's SKUs,
     * so Technical Specifications shows the same column. An unknown name simply becomes a new column.
     */
    public function addColumn(Request $request)
    {
        $validated = $request->validate([
            'name' => 'nullable|string|max:191',
            'names' => 'nullable|array|max:50',
            'names.*' => 'required|string|max:191',
            'category' => 'nullable|string|max:500',
            'skus' => 'required|array|min:1|max:3000',
            'skus.*' => 'required|string|max:191',
        ]);
        if (! Schema::hasTable($this->t('extra_columns'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_extra_columns is missing).'], 500);
        }

        $requested = array_merge((array) ($validated['names'] ?? []), isset($validated['name']) ? [$validated['name']] : []);
        $names = [];
        foreach ($requested as $candidate) {
            $candidate = trim(preg_replace('/\s+/u', ' ', (string) $candidate) ?? '');
            $candidateKey = $this->aspectKey($candidate);
            if ($candidate === '' || $candidateKey === '' || preg_match('/[{}<>;]/', $candidate)) {
                continue;
            }
            $names[$candidateKey] = $candidate;
        }
        if ($names === []) {
            return response()->json(['success' => false, 'message' => 'Enter a valid column name.'], 422);
        }
        @set_time_limit(300);

        $category = trim((string) ($validated['category'] ?? ''));
        $hash = $this->categoryHash($category);
        $skus = array_values(array_unique(array_filter(array_map('trim', $validated['skus']), static fn ($s) => $s !== '' && stripos($s, 'PARENT') === false)));

        // Technical Specifications: a column exists once a SKU of the category carries its name.
        $stored = [];
        foreach ($names as $key => $name) {
            $existing = DB::table($this->t('extra_columns'))->where('category_hash', $hash)->where('name_key', $key)->first();
            if ($existing) {
                $names[$key] = (string) $existing->name;
            } else {
                DB::table($this->t('extra_columns'))->insert([
                    'category' => $category,
                    'category_hash' => $hash,
                    'name' => $name,
                    'name_key' => $key,
                    'added_by' => $request->user()?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $stored[] = $names[$key];
        }

        $touched = 0;
        if (Schema::hasColumn('product_master', 'description_v2_specifications')) {
            foreach (array_chunk($skus, 200) as $chunk) {
                foreach (ProductMaster::query()->whereIn('sku', $chunk)->get() as $product) {
                    $specs = is_array($product->description_v2_specifications) ? $product->description_v2_specifications : [];
                    $have = [];
                    foreach ($specs as $spec) {
                        $have[$this->aspectKey((string) ($spec['key'] ?? ''))] = true;
                    }
                    $changed = false;
                    foreach ($names as $key => $name) {
                        if (! isset($have[$key])) {
                            $specs[] = ['key' => $name, 'value' => ''];
                            $changed = true;
                        }
                    }
                    if ($changed) {
                        $product->description_v2_specifications = $specs;
                        $product->save();
                        $touched++;
                    }
                }
            }
        }
        Cache::forget($this->cacheKey('column_options'));

        return response()->json([
            'success' => true,
            'names' => $stored,
            'skus_updated' => $touched,
        ]);
    }

    /**
     * POST /ebay1-data/push
     * Sends the item specifics shown in the table to the live eBay 1 listing of each SKU.
     * Blank values are never sent, and values that already match eBay are left alone.
     */
    public function pushSpecifics(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:10',
            'items.*.sku' => 'required|string|max:191',
            // Blank on a mirrored push from the eBay 1 page: the listing of this account is found by SKU.
            'items.*.item_id' => 'nullable|string|max:64',
            'items.*.specifics' => 'nullable|array|max:300',
            'items.*.title' => 'nullable|string|max:80',
            'items.*.price' => 'nullable|numeric|min:0.01|max:100000',
        ]);
        @set_time_limit(300);

        $service = app($this->cfg()['service']);
        $results = [];
        foreach ($validated['items'] as $entry) {
            $sku = trim((string) $entry['sku']);
            $itemId = trim((string) ($entry['item_id'] ?? ''));
            if ($itemId === '') {
                $itemId = $this->liveItemId($sku);
                if ($itemId === '') {
                    $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on '.$this->cfg()['label'].'.'];

                    continue;
                }
            }
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'No eBay item ID.'];

                continue;
            }

            $overrides = [];
            $upc = '';
            foreach ((array) ($entry['specifics'] ?? []) as $name => $value) {
                $name = trim((string) $name);
                $value = is_scalar($value) ? trim((string) $value) : '';
                // UPC is not an item specific: it lives in the listing's ProductListingDetails and is sent
                // with its own call (below). Only a real code is sent (8 to 14 digits), never "Does not apply".
                if ($name !== '' && $this->aspectKey($name) === 'upc') {
                    $digits = preg_replace('/\D+/', '', $value) ?? '';
                    if (preg_match('/^\d{8,14}$/', $digits)) {
                        $upc = $digits;
                    }

                    continue;
                }
                if ($name === '' || $value === '') {
                    continue;
                }
                // eBay answers "Unknown Error" (#17460) to an FCC ID of "Not Applicable" on every listing, so it is never sent.
                if ($this->aspectKey($name) === 'fccid' && in_array(strtolower($value), ['not applicable', 'does not apply', 'n/a'], true)) {
                    continue;
                }
                $overrides[] = ['name' => $name, 'value' => $value];
            }
            $title = trim((string) ($entry['title'] ?? ''));
            $price = is_numeric($entry['price'] ?? null) ? round((float) $entry['price'], 2) : 0.0;
            if ($overrides === [] && $upc === '' && $title === '' && $price <= 0) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'No values to send.'];

                continue;
            }

            $ctx = null;
            $result = ['success' => true, 'message' => ''];
            $upcResult = null;
            $rejectedFields = [];
            try {
                $ctx = $service->tradingReviseContext();
                if ($overrides !== [] || $upc !== '') {
                    $item = $service->getItem($itemId);
                    if (! is_array($item)) {
                        $why = trim((string) ($service->lastGetItemError ?? ''));
                        $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $why !== '' ? $why : 'eBay did not return the listing.'];

                        continue;
                    }
                }
                if ($overrides !== []) {
                    $result = EbayTradingReviseItem::reviseTechnicalSpecifications(
                        $ctx['endpoint'],
                        $ctx['compatLevel'],
                        $ctx['devId'],
                        $ctx['appId'],
                        $ctx['certId'],
                        $ctx['siteId'],
                        $ctx['authToken'],
                        $item,
                        $sku,
                        $overrides
                    );
                    // eBay refuses the whole revise when ONE value is bad (too long, not allowed for the category...).
                    // Then the fields are sent one after the other, each together with the ones eBay already accepted,
                    // so every good field is created / updated and only the bad ones are reported.
                    if (! ($result['success'] ?? false) && count($overrides) > 1) {
                        $accepted = [];
                        foreach ($overrides as $candidate) {
                            $try = array_merge($accepted, [$candidate]);
                            try {
                                $single = EbayTradingReviseItem::reviseTechnicalSpecifications(
                                    $ctx['endpoint'],
                                    $ctx['compatLevel'],
                                    $ctx['devId'],
                                    $ctx['appId'],
                                    $ctx['certId'],
                                    $ctx['siteId'],
                                    $ctx['authToken'],
                                    $item,
                                    $sku,
                                    $try
                                );
                            } catch (\Throwable $e) {
                                $single = ['success' => false, 'message' => $e->getMessage()];
                            }
                            if ($single['success'] ?? false) {
                                $accepted = $try;
                            } else {
                                $rejectedFields[] = $candidate['name'].' = '.$candidate['value'].' → '.trim((string) ($single['message'] ?? 'rejected by eBay'));
                            }
                        }
                        if ($accepted !== []) {
                            $result = [
                                'success' => true,
                                'message' => 'Sent '.count($accepted).' of '.count($overrides).' fields.',
                            ];
                            $overrides = $accepted;
                        }
                    }
                }
                // The UPC goes to ProductListingDetails; nothing is sent when eBay already has this code.
                if ($upc !== '' && ($result['success'] ?? false)) {
                    $upcResult = EbayTradingReviseItem::reviseUpc(
                        $ctx['endpoint'],
                        $ctx['compatLevel'],
                        $ctx['devId'],
                        $ctx['appId'],
                        $ctx['certId'],
                        $ctx['siteId'],
                        $ctx['authToken'],
                        $item,
                        $sku,
                        $upc
                    );
                    if (! ($upcResult['success'] ?? false)) {
                        $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'UPC: '.(string) ($upcResult['message'] ?? 'eBay rejected the UPC.')];

                        continue;
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Ebay1Data: push failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];

                continue;
            }

            if (! ($result['success'] ?? false)) {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => (string) ($result['message'] ?? 'eBay rejected the change.'), 'rejected' => $rejectedFields];

                continue;
            }

            // These cells are on eBay now, so they are no longer waiting for Auto Push.
            $this->clearPendingSpecifics($sku, array_column($overrides, 'name'));
            if ($upc !== '' && $upcResult !== null) {
                $this->markUpcPushed($sku, $upc);
            }

            // The stored copy follows eBay once eBay accepted the values.
            if ($overrides !== [] && Schema::hasTable($this->t('item_specifics'))) {
                $stored = DB::table($this->t('item_specifics'))->where('sku', $this->skuKey($sku))->first();
                if ($stored) {
                    $decoded = json_decode((string) $stored->specifics, true);
                    $decoded = is_array($decoded) ? $decoded : [];
                    foreach ($overrides as $row) {
                        $target = $row['name'];
                        foreach (array_keys($decoded) as $existing) {
                            if ($this->aspectKey((string) $existing) === $this->aspectKey($row['name'])) {
                                $target = (string) $existing;
                                break;
                            }
                        }
                        $decoded[$target] = $row['value'];
                    }
                    DB::table($this->t('item_specifics'))->where('sku', $this->skuKey($sku))->update([
                        'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
                }
            }

            $titleMessage = '';
            if ($title !== '') {
                try {
                    $titleResult = EbayTradingReviseItem::reviseListingTitle(
                        $ctx['endpoint'],
                        $ctx['compatLevel'],
                        $ctx['devId'],
                        $ctx['appId'],
                        $ctx['certId'],
                        $ctx['siteId'],
                        $ctx['authToken'],
                        $itemId,
                        $title,
                        $sku
                    );
                } catch (\Throwable $e) {
                    Log::warning('Ebay1Data: title push failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];

                    continue;
                }
                if (! ($titleResult['success'] ?? false)) {
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => (string) ($titleResult['message'] ?? 'eBay rejected the title.')];

                    continue;
                }
                $this->clearPendingTitle($sku);
                if (Schema::hasTable($this->metricsTable()) && Schema::hasColumn($this->metricsTable(), 'ebay_title')) {
                    DB::table($this->metricsTable())->where('sku', $sku)->update(['ebay_title' => $title]);
                }
                $titleMessage = (string) ($titleResult['message'] ?? '');
            }

            $priceMessage = '';
            if ($price > 0) {
                try {
                    $priceResult = $service->reviseFixedPriceItem($itemId, $price, null, null);
                    if (! (is_array($priceResult) && ! empty($priceResult['success'])) && EbaySpricePush::looksMultiVariation($priceResult)) {
                        $priceResult = $service->reviseFixedPriceItem($itemId, $price, null, $sku);
                    }
                } catch (\Throwable $e) {
                    Log::warning('Ebay1Data: price push failed', ['sku' => $sku, 'error' => $e->getMessage()]);
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'Price: '.$e->getMessage()];

                    continue;
                }
                if (! (is_array($priceResult) && ! empty($priceResult['success']))) {
                    $why = is_array($priceResult) ? (string) ($priceResult['message'] ?? 'eBay rejected the price.') : 'eBay rejected the price.';
                    if (is_array($priceResult) && ! empty($priceResult['errors'])) {
                        $why .= ': '.(is_string($priceResult['errors']) ? $priceResult['errors'] : json_encode($priceResult['errors']));
                    }
                    $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => 'Price: '.$why];

                    continue;
                }
                $this->clearPendingPrice($sku);
                EbaySpricePush::storeAcceptedPriceFor($this->cfg()['key'], $sku, $price);
                $priceMessage = 'Price set to '.number_format($price, 2).'.';
            }

            $upcMessage = $upcResult !== null ? (string) ($upcResult['message'] ?? '') : '';
            $upcChanged = $upcResult !== null && stripos($upcMessage, 'already on the listing') === false;
            $message = trim((string) ($result['message'] ?? '').($upcMessage !== '' ? ' '.$upcMessage : '').($titleMessage !== '' ? ' '.$titleMessage : '').($priceMessage !== '' ? ' '.$priceMessage : ''));
            $specsUnchanged = $overrides === [] || stripos((string) ($result['message'] ?? ''), 'No values changed') === 0;
            $unchanged = $title === '' && $price <= 0 && ! $upcChanged && $specsUnchanged;
            $results[] = ['sku' => $sku, 'status' => $unchanged ? 'unchanged' : 'pushed', 'message' => $message, 'rejected' => $rejectedFields];
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /**
     * POST /ebay1-data/nr-req
     * REQ / NRL of a SKU. It is stored exactly as the Listing eBay page stores it (ebay_data_view.value.NRL),
     * so both pages always show the same value.
     */
    public function saveNrReq(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:191',
            'nr_req' => 'required|string|in:REQ,NR,NRL',
        ]);
        $sku = trim((string) $validated['sku']);
        $isNr = in_array($validated['nr_req'], ['NR', 'NRL'], true);

        $record = $this->cfg()['dataView']::where('sku', $sku)->first();
        $existing = $record ? $record->value : [];
        if (! is_array($existing)) {
            $existing = json_decode((string) $existing, true) ?: [];
        }
        $existing['NRL'] = $isNr ? 'NRL' : 'REQ';

        $this->cfg()['dataView']::updateOrCreate(['sku' => $sku], ['value' => $existing]);

        return response()->json(['success' => true, 'sku' => $sku, 'nr_req' => $isNr ? 'NR' : 'REQ']);
    }

    /**
     * POST /ebay1-data/save-source
     * Saves (or, with a blank source, removes) the Technical Specifications column a tab column reads from.
     */
    public function saveSource(Request $request)
    {
        $validated = $request->validate([
            'category' => 'nullable|string|max:500',
            'column' => 'required|string|max:191',
            'source' => 'nullable|string|max:191',
        ]);
        if (! Schema::hasTable($this->t('column_sources'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_column_sources is missing).'], 500);
        }

        $category = trim((string) ($validated['category'] ?? ''));
        $hash = $this->categoryHash($category);
        $column = trim((string) $validated['column']);
        $columnKey = $this->aspectKey($column);
        $source = trim(preg_replace('/\s+/u', ' ', (string) ($validated['source'] ?? '')) ?? '');
        $sourceKey = $this->aspectKey($source);
        if ($columnKey === '') {
            return response()->json(['success' => false, 'message' => 'Choose a column.'], 422);
        }

        $query = DB::table($this->t('column_sources'))->where('category_hash', $hash)->where('column_key', $columnKey);
        if ($source === '' || $sourceKey === '') {
            $query->delete();

            return response()->json(['success' => true, 'removed' => true]);
        }

        $payload = [
            'category' => $category,
            'column_name' => $column,
            'source_name' => $source,
            'source_key' => $sourceKey,
            'saved_by' => $request->user()?->id,
            'updated_at' => now(),
        ];
        if ($query->exists()) {
            DB::table($this->t('column_sources'))->where('category_hash', $hash)->where('column_key', $columnKey)->update($payload);
        } else {
            DB::table($this->t('column_sources'))->insert($payload + [
                'category_hash' => $hash,
                'column_key' => $columnKey,
                'created_at' => now(),
            ]);
        }

        return response()->json(['success' => true, 'removed' => false, 'source' => $source]);
    }

    /**
     * POST /ebay1-data/edit-column
     * Sets one item-specific column to the same value on the given SKUs. The value is saved as the SKU's
     * Technical Specifications value and in the stored eBay 1 copy this page shows. Nothing is sent to eBay until Push.
     */
    public function editColumn(Request $request)
    {
        $data = $request->validate([
            'column' => 'required|string|max:191',
            'value' => 'nullable|string|max:2000',
            'skus' => 'required|array|min:1|max:300',
            'skus.*' => 'required|string|max:191',
        ]);
        $column = trim(preg_replace('/\s+/u', ' ', (string) $data['column']) ?? '');
        $columnKey = $this->aspectKey($column);
        if ($columnKey === '') {
            return response()->json(['success' => false, 'message' => 'Choose a column.'], 422);
        }
        $value = trim((string) ($data['value'] ?? ''));
        @set_time_limit(300);

        $skus = array_values(array_unique(array_filter(
            array_map('trim', $data['skus']),
            static fn ($s) => $s !== '' && stripos($s, 'PARENT') === false
        )));
        if (in_array($columnKey, ['ebaytitle', $this->aspectKey($this->titleName())], true)) {
            return $this->saveEbayTitles($skus, $value);
        }
        if (in_array($columnKey, ['price', $this->aspectKey($this->priceName())], true)) {
            return $this->saveEbayPrices($skus, $value);
        }

        $specsUpdated = 0;
        if (Schema::hasColumn('product_master', 'description_v2_specifications')) {
            foreach (ProductMaster::query()->whereIn('sku', $skus)->get() as $product) {
                $specs = is_array($product->description_v2_specifications) ? $product->description_v2_specifications : [];
                $found = false;
                foreach ($specs as &$spec) {
                    if ($this->aspectKey((string) ($spec['key'] ?? '')) === $columnKey) {
                        $spec['value'] = $value;
                        $found = true;
                    }
                }
                unset($spec);
                if (! $found) {
                    $specs[] = ['key' => $column, 'value' => $value];
                }
                $product->description_v2_specifications = $specs;
                $product->save();
                $specsUpdated++;
            }
        }

        $copiesUpdated = 0;
        if (Schema::hasTable($this->t('item_specifics'))) {
            foreach ($skus as $sku) {
                $stored = DB::table($this->t('item_specifics'))->where('sku', $this->skuKey($sku))->first();
                $decoded = $stored ? json_decode((string) $stored->specifics, true) : [];
                $decoded = is_array($decoded) ? $decoded : [];
                $changed = false;
                foreach (array_keys($decoded) as $name) {
                    if ($this->aspectKey((string) $name) === $columnKey) {
                        $decoded[$name] = $value;
                        $changed = true;
                    }
                }
                if (! $changed) {
                    // The listing did not carry this item specific yet; it gets it so the cell shows and Push sends it.
                    $decoded[$column] = $value;
                    $changed = true;
                }
                if ($changed) {
                    $payload = [
                        'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ];
                    if ($stored) {
                        DB::table($this->t('item_specifics'))->where('sku', $this->skuKey($sku))->update($payload);
                    } else {
                        // A SKU never pulled from eBay (for example a Missing L row) has no stored copy yet. Without one
                        // the pasted value only reached Technical Specifications and this page showed it blank again
                        // after a refresh, so the copy is created here.
                        DB::table($this->t('item_specifics'))->insert($payload + [
                            'sku' => $this->skuKey($sku),
                            'created_at' => now(),
                        ]);
                    }
                    $copiesUpdated++;
                    // An edited cell waits for Auto Push (or the Push button) until it is on eBay.
                    $this->markPendingSpecific($sku, $column);
                }
            }
        }

        return response()->json(['success' => true, 'skus' => count($skus), 'specs_updated' => $specsUpdated, 'copies_updated' => $copiesUpdated]);
    }

    /**
     * POST /ebay1-data/column-groups
     * Replaces the whole list of headers and the columns in each (a column can be in several headers).
     */
    public function saveColumnGroups(Request $request)
    {
        $data = $request->validate([
            'groups' => 'present|array|max:100',
            'groups.*.name' => 'required|string|max:100',
            'groups.*.columns' => 'nullable|array|max:2000',
            'groups.*.columns.*' => 'nullable|string|max:191',
        ]);
        if (! Schema::hasTable($this->groupsTable())) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_column_groups is missing).'], 500);
        }

        $groups = [];
        foreach ($data['groups'] as $group) {
            $name = trim(preg_replace('/\s+/u', ' ', (string) ($group['name'] ?? '')) ?? '');
            if ($name === '' || isset($groups[strtolower($name)])) {
                continue;
            }
            $columns = [];
            foreach ((array) ($group['columns'] ?? []) as $column) {
                $column = trim((string) $column);
                if ($column !== '' && $this->aspectKey($column) !== '') {
                    $columns[$this->aspectKey($column)] = $column;
                }
            }
            $groups[strtolower($name)] = ['name' => $name, 'columns' => array_values($columns)];
        }

        DB::transaction(function () use ($groups, $request) {
            DB::table($this->groupsTable())->delete();
            $order = 0;
            foreach ($groups as $group) {
                DB::table($this->groupsTable())->insert([
                    'name' => $group['name'],
                    'columns' => json_encode($group['columns'], JSON_UNESCAPED_UNICODE),
                    'sort_order' => $order++,
                    'saved_by' => $request->user()?->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return response()->json(['success' => true, 'groups' => array_values($groups)]);
    }

    /**
     * Table of the column headers (groups). eBay 2 and eBay 3 share the eBay 1 headers, so they always match.
     */
    protected function groupsTable(): string
    {
        $from = $this->cfg()['heads_from'] ?? null;

        return ($from ?: $this->cfg()['prefix']).'_column_groups';
    }

    /**
     * True on a page that must show exactly the column heads of its main page (TikTok 2 = TikTok 1): a category the main
     * page has no heads for shows no head-less columns here either. eBay 2 / 3 keep their own columns in that case.
     */
    protected function mirrorsHeadsExactly(): bool
    {
        return false;
    }

    /** Columns every eBay page always has (set by the autofill rules), so they are never dropped to match eBay 1. */
    protected function keepsOwnColumn(string $aspectKey): bool
    {
        return in_array($aspectKey, ['mpn', 'model', 'upc'], true);
    }

    private ?array $mainHeadsMemo = null;

    /**
     * eBay 2 / eBay 3: the column heads (item specifics) eBay 1 has, so every head of the eBay 1 page is also a column here.
     * Null on eBay 1 and on every other channel. Heads of a category = item specifics of its eBay 1 SKUs, the columns added by
     * hand and the Source Data columns. A blank cell takes the value eBay 1 has for the same SKU ('vals'), then Technical
     * Specifications; a value of this account is never replaced. App only, nothing is pushed to eBay.
     *
     * @return array{byCat: array<string, array<string, string>>, skuCat: array<string, string>, sources: array<string, array<string, array{column_name: string, source_key: string}>>, list: list<array{category: string, column: string, source: string}>}|null
     */
    protected function mainHeads(): ?array
    {
        return $this->headsFrom((string) ($this->cfg()['heads_from'] ?? ''));
    }

    /** @var array<string, array|null> */
    private array $headsMemo = [];

    /**
     * Column heads and values of the page whose tables start with $from (ebay1, tiktok1 ...), see mainHeads().
     * 'skuNames' = the item specific names each SKU itself has stored there.
     */
    protected function headsFrom(string $from): ?array
    {
        if ($from === '' || ! Schema::hasTable($from.'_item_specifics')) {
            return null;
        }
        if ($from === (string) ($this->cfg()['heads_from'] ?? '') && $this->mainHeadsMemo !== null) {
            return $this->mainHeadsMemo;
        }
        if (isset($this->headsMemo[$from])) {
            return $this->headsMemo[$from];
        }

        $byCat = [];
        $skuCat = [];
        $skuNames = [];
        $vals = [];
        $sources = [];
        $list = [];
        foreach (DB::table($from.'_item_specifics')->select(['sku', 'category_path', 'specifics'])->get() as $row) {
            $path = trim((string) ($row->category_path ?? ''));
            $hash = $path === '' ? null : $this->categoryHash($path);
            if ($hash !== null) {
                $skuCat[$this->skuKey((string) $row->sku)] = $hash;
            }
            $decoded = json_decode((string) $row->specifics, true);
            foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
                $name = trim((string) $name);
                $key = $this->aspectKey($name);
                if ($name !== '' && $key !== '' && ! str_starts_with($name, '__') && strlen($name) <= 120) {
                    if ($hash !== null && ! isset($byCat[$hash][$key])) {
                        $byCat[$hash][$key] = $name;
                    }
                    $skuNames[$this->skuKey((string) $row->sku)][$key] ??= $name;
                    if (is_scalar($value) && trim((string) $value) !== '') {
                        $vals[$this->skuKey((string) $row->sku)][$key] = trim((string) $value);
                    }
                }
            }
        }
        if (Schema::hasTable($from.'_extra_columns')) {
            foreach (DB::table($from.'_extra_columns')->orderBy('id')->get(['category_hash', 'name', 'name_key']) as $row) {
                $byCat[(string) $row->category_hash][(string) $row->name_key] ??= (string) $row->name;
            }
        }
        if (Schema::hasTable($from.'_column_sources')) {
            foreach (DB::table($from.'_column_sources')->get(['category', 'category_hash', 'column_key', 'column_name', 'source_name', 'source_key']) as $row) {
                $hash = (string) $row->category_hash;
                $sources[$hash][(string) $row->column_key] = ['column_name' => (string) $row->column_name, 'source_key' => (string) $row->source_key];
                $byCat[$hash][(string) $row->column_key] ??= (string) $row->column_name;
                $list[] = ['category' => (string) $row->category, 'column' => (string) $row->column_name, 'source' => (string) $row->source_name];
            }
        }

        $heads = ['byCat' => $byCat, 'skuCat' => $skuCat, 'skuNames' => $skuNames, 'vals' => $vals, 'sources' => $sources, 'list' => $list];
        if ($from === (string) ($this->cfg()['heads_from'] ?? '')) {
            $this->mainHeadsMemo = $heads;
        }

        return $this->headsMemo[$from] = $heads;
    }

    // ---- Copy of the eBay 1 column heads (item specifics) and their values onto every other marketplace's Item Data ----

    /**
     * True on every Item Data page except the eBay ones (eBay 2 / eBay 3 already mirror eBay 1 through heads_from).
     * Each SKU gets, besides its own columns, every item specific column eBay 1 has for it (the heads of its eBay 1
     * category and the specifics it has stored there), filled with the eBay 1 value where its own cell is blank.
     * The category of the SKU on this page is never changed. Display only: nothing is stored or pushed.
     */
    protected function copiesEbay1Heads(): bool
    {
        return ! str_starts_with((string) ($this->cfg()['key'] ?? ''), 'ebay') && ($this->cfg()['copy_ebay1'] ?? true);
    }

    /**
     * The category each SKU has on eBay 1 (the live category, else Category Master / CAT-5C / Product Master), by SKU key.
     *
     * @param  iterable<int, object>  $listing
     * @return array<string, string>
     */
    public function ebay1CategoryPaths(iterable $listing): array
    {
        return $this->categoriesBySku($listing);
    }

    /** Columns deleted from a tab of this page after they were copied from eBay 1: category hash => name key => true. */
    private function copyRemovedTable(): ?string
    {
        $table = 'item_data_ebay1_copy_removed';
        try {
            if (! Schema::hasTable($table)) {
                Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) {
                    $blueprint->id();
                    $blueprint->string('prefix', 60);
                    $blueprint->char('category_hash', 40);
                    $blueprint->string('name_key', 191);
                    $blueprint->timestamps();
                    $blueprint->unique(['prefix', 'category_hash', 'name_key'], 'idcr_unique');
                });
            }

            return Schema::hasTable($table) ? $table : null;
        } catch (\Throwable $e) {
            Log::warning('Item data: could not create the copy-removed table', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Called by Delete Column: the columns deleted from a category tab stay off that tab even though eBay 1 has them.
     */
    protected function rememberCopyRemoved(Request $request): void
    {
        if (! $this->copiesEbay1Heads() || ! $request->filled('category')) {
            return;
        }
        $table = $this->copyRemovedTable();
        if ($table === null) {
            return;
        }
        $hash = $this->categoryHash((string) $request->input('category'));
        foreach (array_merge((array) $request->input('names', []), $request->filled('name') ? [$request->input('name')] : []) as $candidate) {
            $key = $this->aspectKey(trim((string) $candidate));
            if ($key === '') {
                continue;
            }
            $exists = DB::table($table)->where('prefix', $this->cfg()['prefix'])->where('category_hash', $hash)->where('name_key', $key)->exists();
            if (! $exists) {
                DB::table($table)->insert([
                    'prefix' => $this->cfg()['prefix'], 'category_hash' => $hash, 'name_key' => $key,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Everything the rows answer needs for the eBay 1 copy, null when this page does not copy.
     *
     * @param  iterable<int, object>  $listing
     * @return array{byCat: array, skuCat: array<string, string>, skuNames: array, vals: array, removed: array<string, array<string, true>>}|null
     */
    protected function ebay1CopyHeads(iterable $listing): ?array
    {
        if (! $this->copiesEbay1Heads()) {
            return null;
        }
        try {
            $heads = $this->headsFrom('ebay1');
            if ($heads === null) {
                return null;
            }
            // SKUs eBay 1 has no stored copy for: the category it would show them under.
            $skuCat = $heads['skuCat'];
            foreach (app(Ebay1DataController::class)->ebay1CategoryPaths($listing) as $skuKey => $path) {
                if (! isset($skuCat[$skuKey]) && trim((string) $path) !== '') {
                    $skuCat[$skuKey] = $this->categoryHash((string) $path);
                }
            }
            $removed = [];
            $table = Schema::hasTable('item_data_ebay1_copy_removed') ? 'item_data_ebay1_copy_removed' : null;
            if ($table !== null) {
                foreach (DB::table($table)->where('prefix', $this->cfg()['prefix'])->get(['category_hash', 'name_key']) as $row) {
                    $removed[(string) $row->category_hash][(string) $row->name_key] = true;
                }
            }

            return ['byCat' => $heads['byCat'], 'skuCat' => $skuCat, 'skuNames' => $heads['skuNames'], 'vals' => $heads['vals'], 'removed' => $removed];
        } catch (\Throwable $e) {
            Log::warning('Item data: could not read the eBay 1 column heads', ['page' => $this->cfg()['key'] ?? '', 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return list<array{name: string, columns: list<string>}>
     */
    protected function columnGroups(): array
    {
        if (! Schema::hasTable($this->groupsTable())) {
            return [];
        }
        $out = [];
        foreach (DB::table($this->groupsTable())->orderBy('sort_order')->orderBy('id')->get(['name', 'columns']) as $row) {
            $decoded = json_decode((string) $row->columns, true);
            $out[] = [
                'name' => (string) $row->name,
                'columns' => array_values(array_filter(is_array($decoded) ? $decoded : [], 'is_string')),
            ];
        }

        return $out;
    }

    /**
     * Column sources: category hash => [column key => {column_name, source_name, source_key}].
     *
     * @return array<string, array<string, array{column_name: string, source_name: string, source_key: string}>>
     */
    protected function columnSourcesByCategory(): array
    {
        if (! Schema::hasTable($this->t('column_sources'))) {
            return [];
        }
        $out = [];
        foreach (DB::table($this->t('column_sources'))->get(['category_hash', 'column_key', 'column_name', 'source_name', 'source_key']) as $row) {
            $out[(string) $row->category_hash][(string) $row->column_key] = [
                'column_name' => (string) $row->column_name,
                'source_name' => (string) $row->source_name,
                'source_key' => (string) $row->source_key,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{category: string, column: string, source: string}>
     */
    protected function columnSourceList(): array
    {
        if (! Schema::hasTable($this->t('column_sources'))) {
            return [];
        }

        return DB::table($this->t('column_sources'))->get(['category', 'column_name', 'source_name'])
            ->map(static fn ($row) => ['category' => (string) $row->category, 'column' => (string) $row->column_name, 'source' => (string) $row->source_name])
            ->all();
    }

    /**
     * Hand-added columns: category hash => [name key => name].
     *
     * @return array<string, array<string, string>>
     */
    protected function extraColumnsByCategory(): array
    {
        if (! Schema::hasTable($this->t('extra_columns'))) {
            return [];
        }
        $out = [];
        foreach (DB::table($this->t('extra_columns'))->orderBy('id')->get(['category_hash', 'name', 'name_key']) as $row) {
            $out[(string) $row->category_hash][(string) $row->name_key] = (string) $row->name;
        }

        return $out;
    }

    /**
     * Technical Specifications values: SKU key => [name key => value].
     *
     * @return array<string, array<string, string>>
     */
    protected function technicalSpecValuesBySku(): array
    {
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'description_v2_specifications')) {
            return [];
        }
        $out = [];
        ProductMaster::query()
            ->whereNotNull('description_v2_specifications')
            ->select(['id', 'sku', 'description_v2_specifications'])
            ->chunkById(500, function ($products) use (&$out) {
                foreach ($products as $product) {
                    $specs = is_array($product->description_v2_specifications) ? $product->description_v2_specifications : [];
                    foreach ($specs as $spec) {
                        $value = trim((string) ($spec['value'] ?? ''));
                        $specKey = $this->aspectKey((string) ($spec['key'] ?? ''));
                        if ($value !== '' && $specKey !== '') {
                            $out[$this->skuKey((string) $product->sku)][$specKey] = $value;
                        }
                    }
                }
            });

        return $out;
    }

    /**
     * Placeholder parent rows ("PARENT ...") stay off this page.
     * A real CP Master product whose SKU is its own parent name (GSS UKU, MS MOB) stays.
     */
    protected function isParentRow(string $sku, string $parent): bool
    {
        $sku = trim($sku);

        return $sku === '' || stripos($sku, 'PARENT') !== false;
    }

    protected function categoryHash(string $category): string
    {
        return sha1(strtolower(trim($category)));
    }

    protected function aspectKey(string $name): string
    {
        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? $name);
    }

    /**
     * Stored one-time pulls, by SKU key.
     *
     * @return array<string, array{category_path: string, specifics: array<string, string>}>
     */
    protected function pulledSpecificsBySku(): array
    {
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return [];
        }
        $out = [];
        foreach (DB::table($this->t('item_specifics'))->select(['sku', 'category_path', 'specifics'])->get() as $row) {
            $decoded = json_decode((string) $row->specifics, true);
            $out[$this->skuKey((string) $row->sku)] = [
                'category_path' => trim((string) ($row->category_path ?? '')),
                'specifics' => is_array($decoded) ? $decoded : [],
            ];
        }

        return $out;
    }

    /**
     * Latest ebay_metrics row per SKU.
     *
     * @return array<string, array<string, mixed>>
     */
    protected function metricsBySku(): array
    {
        if (! Schema::hasTable($this->metricsTable())) {
            return [];
        }
        $wanted = [
            'sku', 'item_id', 'ebay_title', 'ebay_link', 'ebay_price', 'ebay_stock', 'ebay_l7', 'ebay_l30', 'ebay_l60',
            'views', 'l7_views', 'l1_views', 'organic_clicks', 'listing_status', 'inactive_reason', 'report_date',
        ];
        $columns = array_values(array_filter($wanted, fn ($column) => Schema::hasColumn($this->metricsTable(), $column)));
        if (! in_array('sku', $columns, true)) {
            return [];
        }

        $out = [];
        DB::table($this->metricsTable())
            ->whereNotNull('sku')
            ->orderBy('id')
            ->select($columns)
            ->chunk(1000, function ($rows) use (&$out) {
                foreach ($rows as $row) {
                    // Later rows replace earlier ones, so the newest row of a SKU wins.
                    $out[$this->skuKey((string) $row->sku)] = (array) $row;
                }
            });

        return $out;
    }

    /**
     * eBay category path per SKU. A SKU without one takes the category of a sibling under the same parent.
     *
     * @param  iterable<int, object>  $listing
     * @return array<string, string>
     */
    protected function categoriesBySku(iterable $listing): array
    {
        // Most specific first: the eBay category from Category Master, then CAT-5C, then the Product Master category.
        $byKey = [];
        if (Schema::hasTable('category_masters')) {
            $ownColumn = $this->categoryMasterColumn();
            $columns = array_values(array_filter(['sku', $ownColumn, 'category_5c'], static fn ($c) => Schema::hasColumn('category_masters', $c)));
            if (in_array('sku', $columns, true)) {
                foreach (DB::table('category_masters')->select($columns)->get() as $row) {
                    $path = trim((string) ($row->{$ownColumn} ?? ''));
                    if ($path === '') {
                        $path = trim((string) ($row->category_5c ?? ''));
                    }
                    if ($path !== '') {
                        $byKey[$this->skuKey((string) $row->sku)] = $path;
                    }
                }
            }
        }

        if (Schema::hasTable('product_master')) {
            $hasName = Schema::hasColumn('product_master', 'category');
            $hasId = Schema::hasColumn('product_master', 'category_id') && Schema::hasTable('product_categories');
            if ($hasName || $hasId) {
                $query = DB::table('product_master')->select('product_master.sku');
                if ($hasName) {
                    $query->addSelect('product_master.category as category_name_text');
                }
                if ($hasId) {
                    $query->leftJoin('product_categories', 'product_categories.id', '=', 'product_master.category_id')
                        ->addSelect('product_categories.category_name as category_name_fk');
                }
                foreach ($query->get() as $row) {
                    $key = $this->skuKey((string) $row->sku);
                    if (isset($byKey[$key])) {
                        continue;
                    }
                    $name = trim((string) ($row->category_name_fk ?? ''));
                    if ($name === '') {
                        $name = trim((string) ($row->category_name_text ?? ''));
                    }
                    if ($name !== '') {
                        $byKey[$key] = $name;
                    }
                }
            }
        }

        $byParent = [];
        foreach ($listing as $item) {
            $key = $this->skuKey((string) ($item->sku ?? ''));
            $parent = $this->skuKey((string) ($item->parent ?? ''));
            if ($parent !== '' && isset($byKey[$key]) && ! isset($byParent[$parent])) {
                $byParent[$parent] = $byKey[$key];
            }
        }

        $out = $byKey;
        foreach ($listing as $item) {
            $key = $this->skuKey((string) ($item->sku ?? ''));
            if (isset($out[$key])) {
                continue;
            }
            $parent = $this->skuKey((string) ($item->parent ?? ''));
            if ($parent !== '' && isset($byParent[$parent])) {
                $out[$key] = $byParent[$parent];
            }
        }

        return $out;
    }

    /**
     * Keeps an edited eBay title on the SKU until Push sends it. eBay allows 80 characters.
     */
    protected function saveEbayTitles(array $skus, string $value)
    {
        if ($value === '') {
            return response()->json(['success' => false, 'message' => $this->titleName().' cannot be blank.'], 422);
        }
        if (mb_strlen($value) > $this->titleMax()) {
            return response()->json(['success' => false, 'message' => $this->titleName().' can be at most '.$this->titleMax().' characters.'], 422);
        }

        if (Schema::hasTable($this->metricsTable()) && Schema::hasColumn($this->metricsTable(), 'ebay_title')) {
            DB::table($this->metricsTable())->whereIn('sku', $skus)->update(['ebay_title' => $value]);
        }

        return $this->storePending($skus, '__ebay_title', $value);
    }

    /**
     * Keeps an edited price on the SKU until Push sends it. The live price on the metrics row is not touched.
     */
    protected function saveEbayPrices(array $skus, string $value)
    {
        $clean = str_replace([',', '$', ' '], '', $value);
        if (! is_numeric($clean) || (float) $clean < 0.01 || (float) $clean > 100000) {
            return response()->json(['success' => false, 'message' => 'Price must be a number above 0.'], 422);
        }

        return $this->storePending($skus, '__ebay_price', number_format((float) $clean, 2, '.', ''));
    }

    protected function storePending(array $skus, string $field, string $value)
    {
        $copiesUpdated = 0;
        if (Schema::hasTable($this->t('item_specifics'))) {
            foreach ($skus as $sku) {
                $key = $this->skuKey($sku);
                $stored = DB::table($this->t('item_specifics'))->where('sku', $key)->first();
                $decoded = $stored ? json_decode((string) $stored->specifics, true) : [];
                $decoded = is_array($decoded) ? $decoded : [];
                $decoded[$field] = $value;
                $payload = [
                    'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
                    'updated_at' => now(),
                ];
                if ($stored) {
                    DB::table($this->t('item_specifics'))->where('sku', $key)->update($payload);
                } else {
                    DB::table($this->t('item_specifics'))->insert($payload + [
                        'sku' => $key,
                        'created_at' => now(),
                    ]);
                }
                $copiesUpdated++;
            }
        }

        return response()->json(['success' => true, 'skus' => count($skus), 'specs_updated' => 0, 'copies_updated' => $copiesUpdated]);
    }

    // ---- Cell colours (text colour and background, like Excel), shared by every user. ----

    /**
     * @return array<string, array<string, array{0: ?string, 1: ?string}>> SKU key => field => [text colour, background]
     */
    protected function cellStylesMap(): array
    {
        if (! Schema::hasTable($this->t('cell_styles'))) {
            return [];
        }
        $out = [];
        foreach (DB::table($this->t('cell_styles'))->select(['sku', 'field', 'color', 'bg'])->get() as $row) {
            $out[$this->skuKey((string) $row->sku)][(string) $row->field] = [$row->color, $row->bg];
        }

        return $out;
    }

    /**
     * POST /ebay1-data/cell-styles
     * Sets the text colour and/or background of the given cells. A key that is sent as null/blank clears it
     * (default colour); a key that is not sent stays as it is.
     */
    public function saveCellStyles(Request $request)
    {
        $data = $request->validate([
            'cells' => 'required|array|min:1|max:2000',
            'cells.*.sku' => 'required|string|max:191',
            'cells.*.field' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_]+$/'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'bg' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        if (! Schema::hasTable($this->t('cell_styles'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_cell_styles is missing).'], 500);
        }
        $setColor = $request->exists('color');
        $setBg = $request->exists('bg');
        if (! $setColor && ! $setBg) {
            return response()->json(['success' => false, 'message' => 'Nothing to change.'], 422);
        }
        $newColor = $setColor && ! empty($data['color']) ? strtolower((string) $data['color']) : null;
        $newBg = $setBg && ! empty($data['bg']) ? strtolower((string) $data['bg']) : null;

        $cells = [];
        foreach ($data['cells'] as $cell) {
            $cells[$this->skuKey((string) $cell['sku']).'|'.$cell['field']] = ['sku' => $this->skuKey((string) $cell['sku']), 'field' => (string) $cell['field']];
        }
        $existing = [];
        foreach (array_chunk(array_values(array_unique(array_column($cells, 'sku'))), 500) as $skuChunk) {
            foreach (DB::table($this->t('cell_styles'))->whereIn('sku', $skuChunk)->get() as $row) {
                $existing[$this->skuKey((string) $row->sku).'|'.$row->field] = $row;
            }
        }

        $now = now();
        $userId = $request->user()?->id;
        $inserts = [];
        $deletes = [];
        $updates = []; // "color|bg" => [ids]
        foreach ($cells as $key => $cell) {
            $row = $existing[$key] ?? null;
            $color = $setColor ? $newColor : ($row->color ?? null);
            $bg = $setBg ? $newBg : ($row->bg ?? null);
            if ($row) {
                if ($color === null && $bg === null) {
                    $deletes[] = $row->id;
                } elseif ($color !== ($row->color ?? null) || $bg !== ($row->bg ?? null)) {
                    $updates[($color ?? '').'|'.($bg ?? '')][] = $row->id;
                }
            } elseif ($color !== null || $bg !== null) {
                $inserts[] = $cell + ['color' => $color, 'bg' => $bg, 'updated_by' => $userId, 'created_at' => $now, 'updated_at' => $now];
            }
        }

        DB::transaction(function () use ($inserts, $deletes, $updates, $userId, $now) {
            foreach (array_chunk($deletes, 500) as $ids) {
                DB::table($this->t('cell_styles'))->whereIn('id', $ids)->delete();
            }
            foreach ($updates as $pair => $ids) {
                [$color, $bg] = explode('|', (string) $pair, 2);
                foreach (array_chunk($ids, 500) as $chunk) {
                    DB::table($this->t('cell_styles'))->whereIn('id', $chunk)->update([
                        'color' => $color !== '' ? $color : null,
                        'bg' => $bg !== '' ? $bg : null,
                        'updated_by' => $userId,
                        'updated_at' => $now,
                    ]);
                }
            }
            foreach (array_chunk($inserts, 300) as $chunk) {
                DB::table($this->t('cell_styles'))->insert($chunk);
            }
        });

        return response()->json(['success' => true, 'cells' => count($cells)]);
    }

    // ---- Change category: every leaf category of the eBay US tree, and a multi-SKU category change. ----

    /**
     * GET /ebay1-data/ebay-categories?q=&refresh=1
     * Searches the eBay category tree (fetched from eBay on first use, then kept in a file).
     */
    public function ebayCategories(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '1024M');
        $result = EbayCategoryTree::search((string) $request->query('q', ''), 200, $request->boolean('refresh'));
        if ($result['total'] === 0 && $result['fetched_at'] === '') {
            return response()->json([
                'success' => false,
                'message' => EbayCategoryTree::$error !== '' ? EbayCategoryTree::$error : 'The eBay categories could not be loaded.',
                'results' => [],
                'total' => 0,
            ], 502);
        }

        return response()->json(['success' => true] + $result);
    }

    /**
     * GET /ebay1-data/category-suggestions?q=<title>&paths[]=<category path of a sibling>
     * Suggestions for the Change Category window: what eBay itself suggests for the title (Taxonomy API), and the eBay
     * category ID of every category the sibling SKUs already sit in, so a click on it can be applied straight away.
     */
    public function categorySuggestions(Request $request)
    {
        @set_time_limit(120);
        @ini_set('memory_limit', '1024M');
        $title = trim((string) $request->query('q', ''));
        $paths = array_slice(array_values(array_unique(array_filter(array_map(
            static fn ($p) => trim((string) $p),
            (array) $request->query('paths', [])
        )))), 0, 30);

        $siblings = [];
        foreach ($paths as $path) {
            $hit = EbayCategoryTree::byPath($path);
            if ($hit !== null) {
                $siblings[] = ['id' => $hit['id'], 'path' => $hit['path'], 'from' => $path];
            }
        }

        $ebay = [];
        $note = '';
        if ($title !== '') {
            try {
                $service = new \App\Services\Ebay2ApiService();
                if ($service->isConfigured()) {
                    $found = $service->getCategorySuggestions(mb_substr($title, 0, 350));
                    if ($found['success'] ?? false) {
                        foreach (array_slice((array) ($found['categories'] ?? []), 0, 8) as $cat) {
                            $id = trim((string) ($cat['id'] ?? ''));
                            if ($id === '') {
                                continue;
                            }
                            $known = EbayCategoryTree::byId($id);
                            $ebay[] = ['id' => $id, 'path' => $known['path'] ?? (string) ($cat['path'] ?? $id)];
                        }
                    } else {
                        $note = (string) ($found['message'] ?? '');
                    }
                } else {
                    $note = 'The eBay API is not configured on this server.';
                }
            } catch (\Throwable $e) {
                $note = $e->getMessage();
            }
        }

        return response()->json(['success' => true, 'siblings' => $siblings, 'ebay' => $ebay, 'note' => $note]);
    }

    /**
     * POST /ebay1-data/change-category
     * Moves the given SKUs to one eBay category: on the live eBay 1 listing when there is one, and in this app
     * (Category Master, so Technical Specifications follows, and the stored eBay 1 pull of each SKU, which is what
     * puts a SKU under a category tab here). A SKU that eBay rejects is left unchanged everywhere.
     */
    public function changeCategory(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5000',
            'skus.*' => 'required|string|max:191',
            'category_id' => 'required|string|max:64',
            'category_path' => 'nullable|string|max:500',
        ]);
        $categoryId = trim((string) $data['category_id']);
        $path = trim((string) ($data['category_path'] ?? ''));
        $known = EbayCategoryTree::byId($categoryId);
        if ($known === null && $path === '') {
            return response()->json(['success' => false, 'message' => 'That eBay category is not in the eBay category tree.'], 422);
        }
        if ($known !== null) {
            $path = $known['path']; // the path eBay has, whatever the browser sent
        }
        if (mb_strlen($path) > 255) {
            return response()->json(['success' => false, 'message' => 'The category path is longer than 255 characters.'], 422);
        }

        @set_time_limit(300);
        $skus = array_values(array_unique(array_filter(array_map('trim', $data['skus']))));
        $now = now();
        $userId = $request->user()?->id;
        $masters = 0;
        $pulls = 0;

        // eBay 1 first: a SKU with a live eBay 1 listing is moved on eBay (ReviseFixedPriceItem), and only moved
        // in the app when eBay accepted it, so the app and the marketplace never disagree. A SKU with no live
        // eBay 1 listing (Missing L) is changed in the app only.
        $results = [];
        $toSave = [];
        $ebay = null;
        foreach ($skus as $sku) {
            $metric = EbayListingEnded::preferredRow($this->cfg()['metric'], $sku);
            $itemId = trim((string) ($metric->item_id ?? ''));
            $live = $metric !== null
                && $itemId !== ''
                && ! str_starts_with($itemId, 'UNSOLD-')
                && strcasecmp($itemId, $sku) !== 0
                && ! EbayListingEnded::isEnded($metric->listing_status ?? null)
                && ! EbayListingEnded::isNotListed($metric->listing_status ?? null);
            if (! $live) {
                $results[] = ['sku' => $sku, 'ebay' => 'not_live', 'message' => 'No live '.$this->cfg()['label'].' listing: changed in the app only.'];
                $toSave[] = $sku;

                continue;
            }
            try {
                $ebay ??= app($this->cfg()['service']);
                $pushed = $ebay->updateCategory($itemId, $categoryId);
            } catch (\Throwable $e) {
                $pushed = ['success' => false, 'message' => $e->getMessage()];
            }
            if ($pushed['success'] ?? false) {
                $results[] = ['sku' => $sku, 'ebay' => 'pushed', 'item_id' => $itemId, 'message' => (string) ($pushed['message'] ?? 'Changed on eBay.')];
                $toSave[] = $sku;
            } else {
                $results[] = ['sku' => $sku, 'ebay' => 'failed', 'item_id' => $itemId, 'message' => (string) ($pushed['message'] ?? 'eBay rejected the category change.')];
            }
            Log::info('Ebay1 Data change category', [
                'user_id' => $userId, 'sku' => $sku, 'item_id' => $itemId, 'category_id' => $categoryId, 'ok' => (bool) ($pushed['success'] ?? false),
            ]);
        }
        $failed = count(array_filter($results, static fn ($r) => $r['ebay'] === 'failed'));
        $skus = $toSave;
        if ($skus === []) {
            return response()->json([
                'success' => false,
                'message' => 'eBay did not accept the change for any SKU, so nothing was changed in the app.',
                'skus' => 0,
                'failed' => $failed,
                'results' => $results,
                'category_id' => $categoryId,
                'category_path' => $path,
            ], 422);
        }

        DB::transaction(function () use ($skus, $categoryId, $path, $now, $userId, &$masters, &$pulls) {
            if (Schema::hasTable('category_masters') && Schema::hasColumn('category_masters', 'category_ebay')) {
                $hasId = Schema::hasColumn('category_masters', 'category_ebay_id');
                $parents = [];
                if (Schema::hasTable('product_master')) {
                    foreach (array_chunk($skus, 500) as $chunk) {
                        foreach (DB::table('product_master')->whereIn('sku', $chunk)->get(['sku', 'parent']) as $pm) {
                            $parents[$this->skuKey((string) $pm->sku)] = trim((string) ($pm->parent ?? ''));
                        }
                    }
                }
                $existing = [];
                foreach (array_chunk($skus, 500) as $chunk) {
                    foreach (DB::table('category_masters')->whereIn('sku', $chunk)->get() as $row) {
                        $existing[$this->skuKey((string) $row->sku)] = $row;
                    }
                }
                foreach ($skus as $sku) {
                    $key = $this->skuKey($sku);
                    $payload = ['category_ebay' => $path, 'updated_at' => $now];
                    if ($hasId) {
                        $payload['category_ebay_id'] = $categoryId;
                    }
                    if (Schema::hasColumn('category_masters', 'updated_by')) {
                        $payload['updated_by'] = $userId;
                    }
                    if (isset($existing[$key])) {
                        DB::table('category_masters')->where('id', $existing[$key]->id)->update($payload);
                    } else {
                        $parent = $parents[$key] ?? '';
                        DB::table('category_masters')->insert($payload + [
                            'sku' => $sku,
                            'parent' => $parent !== '' ? $parent : null,
                            'created_at' => $now,
                        ]);
                    }
                    $masters++;
                }
            }

            if (Schema::hasTable($this->t('item_specifics'))) {
                $hasId = Schema::hasColumn($this->t('item_specifics'), 'category_id');
                // The SKU arrives in the new category without the item specifics of the old one. Only the pending
                // eBay title and price (keys starting with __) stay, because they are not item specifics.
                foreach (array_chunk($skus, 500) as $chunk) {
                    foreach (DB::table($this->t('item_specifics'))->whereIn('sku', $chunk)->get(['id', 'specifics']) as $row) {
                        $decoded = json_decode((string) $row->specifics, true);
                        $kept = [];
                        foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
                            if (str_starts_with((string) $name, '__')) {
                                $kept[$name] = $value;
                            }
                        }
                        $payload = [
                            'category_path' => $path,
                            'specifics' => json_encode($kept, JSON_UNESCAPED_UNICODE),
                            'updated_at' => $now,
                        ];
                        if ($hasId) {
                            $payload['category_id'] = $categoryId;
                        }
                        DB::table($this->t('item_specifics'))->where('id', $row->id)->update($payload);
                        $pulls++;
                    }
                }
            }

            // Old edits waiting for Auto Push belong to the old category, so they are dropped too.
            if (Schema::hasTable($this->t('pending_specifics'))) {
                $pendingSkus = array_map(fn ($sku) => $this->skuKey($sku), $skus);
                foreach (array_chunk($pendingSkus, 500) as $chunk) {
                    DB::table($this->t('pending_specifics'))->whereIn('sku', $chunk)->delete();
                }
            }
        });

        return response()->json([
            'success' => true,
            'skus' => count($skus),
            'failed' => $failed,
            'results' => $results,
            'category_master_rows' => $masters,
            'pull_rows' => $pulls,
            'category_id' => $categoryId,
            'category_path' => $path,
        ]);
    }

    // ---- Item weight and size from Dim/Wt Master (Product Master Values), pushed to the live listings ----

    /** True on a page that shows the Dim/Wt Master columns and offers Push Dim/Wt (eBay, Amazon, Temu, TikTok, Newegg, Reverb). */
    protected function dimWtEnabled(): bool
    {
        return str_starts_with((string) ($this->cfg()['key'] ?? ''), 'ebay');
    }

    /** What the push changes on this marketplace, for the confirmation text. */
    protected function dimWtNote(): string
    {
        return 'the shipping package weight and size';
    }

    /** True when a SKU needs a live item id on this page to be pushed (false where the marketplace is found by SKU). */
    protected function dimWtNeedsLiveId(): bool
    {
        return true;
    }

    /** @var array<string, array{wt: ?float, l: ?float, w: ?float, h: ?float}>|null */
    private ?array $dimWtMemo = null;

    /** @var array<string, string>|null sku key => hash of the values last sent */
    private ?array $dimWtSyncMemo = null;

    protected function dimWtTable(): string
    {
        return $this->t('dimwt_sync');
    }

    /** What the last Dim/Wt push sent for each SKU (a hash of the sent values), to tell synced from changed. */
    private function ensureDimWtTable(): void
    {
        static $done = [];
        $table = $this->dimWtTable();
        if (isset($done[$table])) {
            return;
        }
        $done[$table] = true;
        try {
            if (! Schema::hasTable($table)) {
                Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $blueprint) {
                    $blueprint->id();
                    $blueprint->string('sku', 191)->unique();
                    $blueprint->char('values_hash', 32);
                    $blueprint->string('sent', 255)->nullable();
                    $blueprint->timestamp('pushed_at')->nullable();
                    $blueprint->timestamps();
                });
            }
        } catch (\Throwable $e) {
            Log::warning('Dim/Wt sync table could not be created', ['table' => $table, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Item weight (lb) and size (inches) of every SKU in Dim/Wt Master: Itm wt GW, Item L / W / H IN (the Decl value
     * is used when the actual one is empty, a weight in kg is converted). A SKU with no figure at all is left out.
     *
     * @return array<string, array{wt: ?float, l: ?float, w: ?float, h: ?float}>
     */
    protected function dimWtMap(): array
    {
        if ($this->dimWtMemo !== null) {
            return $this->dimWtMemo;
        }
        $this->dimWtMemo = [];
        if (! Schema::hasTable('product_master') || ! Schema::hasColumn('product_master', 'Values')) {
            return $this->dimWtMemo;
        }
        foreach (DB::table('product_master')->whereNotNull('sku')->select(['sku', 'Values'])->get() as $row) {
            $dw = self::dimWtFromValues($row->Values ?? null);
            if ($dw !== null) {
                $this->dimWtMemo[$this->skuKey((string) $row->sku)] = $dw;
            }
        }

        return $this->dimWtMemo;
    }

    /**
     * @param  mixed  $raw  Product Master "Values" (json text or array)
     * @return array{wt: ?float, l: ?float, w: ?float, h: ?float}|null
     */
    private static function dimWtFromValues(mixed $raw): ?array
    {
        $values = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($values)) {
            return null;
        }
        $num = static function (array $keys) use ($values): ?float {
            foreach ($keys as $key) {
                $v = $values[$key] ?? null;
                if (is_string($v)) {
                    $v = str_replace(',', '', trim($v));
                }
                if ($v !== null && $v !== '' && is_numeric($v) && (float) $v > 0) {
                    return round((float) $v, 3);
                }
            }

            return null;
        };
        $wt = $num(['wt_act', 'wt_decl']);
        if ($wt === null) {
            $kg = $num(['wt_act_kg']);
            $wt = $kg !== null ? round($kg * 2.20462, 3) : null;
        }
        $dw = ['wt' => $wt, 'l' => $num(['l', 'l_decl']), 'w' => $num(['w', 'w_decl']), 'h' => $num(['h', 'h_decl'])];
        if ($dw['wt'] === null && $dw['l'] === null && $dw['w'] === null && $dw['h'] === null) {
            return null;
        }

        return $dw;
    }

    /** @param array{wt: ?float, l: ?float, w: ?float, h: ?float} $dw */
    private function dimWtHash(array $dw): string
    {
        return md5(implode('|', [number_format((float) ($dw['wt'] ?? 0), 3, '.', ''), number_format((float) ($dw['l'] ?? 0), 3, '.', ''),
            number_format((float) ($dw['w'] ?? 0), 3, '.', ''), number_format((float) ($dw['h'] ?? 0), 3, '.', '')]));
    }

    /** @return array<string, string> */
    private function dimWtSyncMap(): array
    {
        if ($this->dimWtSyncMemo === null) {
            $this->dimWtSyncMemo = [];
            $this->ensureDimWtTable();
            if (Schema::hasTable($this->dimWtTable())) {
                foreach (DB::table($this->dimWtTable())->select(['sku', 'values_hash'])->get() as $row) {
                    $this->dimWtSyncMemo[(string) $row->sku] = (string) $row->values_hash;
                }
            }
        }

        return $this->dimWtSyncMemo;
    }

    /**
     * The dw_* fields of a row: weight and size from Dim/Wt Master and whether they were sent
     * ('' no figures, pending = never sent, changed = changed since the last push, synced).
     *
     * @return array<string, mixed>
     */
    protected function dimWtRowFields(string $skuKey): array
    {
        $dw = $this->dimWtMap()[$skuKey] ?? null;
        $state = '';
        if ($dw !== null) {
            $stored = $this->dimWtSyncMap()[$skuKey] ?? null;
            $state = $stored === null ? 'pending' : ($stored === $this->dimWtHash($dw) ? 'synced' : 'changed');
        }

        return [
            'dw_wt' => $dw['wt'] ?? null,
            'dw_l' => $dw['l'] ?? null,
            'dw_w' => $dw['w'] ?? null,
            'dw_h' => $dw['h'] ?? null,
            'dw_state' => $state,
        ];
    }

    /**
     * Sends one SKU's figures to the marketplace. The default calls the service of the page: updateDimWt($sku ...) or
     * updateShippingPackage($itemId ...) (eBay: weight and all three sides are needed together).
     *
     * @param  array{wt: ?float, l: ?float, w: ?float, h: ?float}  $dw
     * @return array{success: bool, message?: string}
     */
    protected function pushDimWtOne(string $sku, string $itemId, array $dw): array
    {
        $service = app($this->cfg()['service']);
        $hasDims = $dw['l'] !== null && $dw['w'] !== null && $dw['h'] !== null;
        $l = (float) ($hasDims ? $dw['l'] : 0);
        $w = (float) ($hasDims ? $dw['w'] : 0);
        $h = (float) ($hasDims ? $dw['h'] : 0);
        $wt = (float) ($dw['wt'] ?? 0);
        if (method_exists($service, 'updateDimWt')) {
            return $service->updateDimWt($sku, $l, $w, $h, $wt);
        }
        if (method_exists($service, 'updateShippingPackage')) {
            if (! $hasDims || $wt <= 0) {
                return ['success' => false, 'message' => $this->cfg()['label'].' needs the weight and the length, width and height together; Dim/Wt Master has only some of them.'];
            }

            return $service->updateShippingPackage($itemId, $l, $w, $h, $wt);
        }

        return ['success' => false, 'message' => 'Dim/Wt is not sent to '.$this->cfg()['label'].' yet.'];
    }

    /**
     * POST /{page}/push-dimwt
     * Sends the item weight (pounds) and size (inches) of Dim/Wt Master to the live listing of each SKU.
     * "auto": only a SKU whose figures changed since the last push is sent; a SKU never pushed is left for the button.
     */
    public function pushDimWt(Request $request)
    {
        if (! $this->dimWtEnabled()) {
            return response()->json(['success' => false, 'message' => 'Dim/Wt is not sent from this page.'], 404);
        }
        $validated = $request->validate([
            'skus' => 'required|array|min:1|max:10',
            'skus.*' => 'required|string|max:191',
            'auto' => 'nullable|boolean',
        ]);
        @set_time_limit(300);
        $this->ensureDimWtTable();
        $auto = $request->boolean('auto');
        $results = [];

        foreach (array_values(array_unique(array_map('trim', $validated['skus']))) as $sku) {
            $key = $this->skuKey($sku);
            $itemId = $this->liveItemId($sku);
            if ($this->dimWtNeedsLiveId() && $itemId === '') {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on '.$this->cfg()['label'].'.'];

                continue;
            }
            $dw = $this->dimWtMap()[$key] ?? null;
            if ($dw === null) {
                // A combo SKU takes its size and weight from its components (same rule as the listing publisher).
                $pkg = \App\Support\Marketplace\ListingManagerAmazonHydrator::dimWtPackage($sku);
                $wt = round((float) ($pkg['weight_lb'] ?? 0) + ((float) ($pkg['weight_oz'] ?? 0) / 16), 3);
                $dw = ['wt' => $wt > 0 ? $wt : null, 'l' => (float) ($pkg['length'] ?? 0) ?: null, 'w' => (float) ($pkg['width'] ?? 0) ?: null, 'h' => (float) ($pkg['height'] ?? 0) ?: null];
                if ($dw['wt'] === null && $dw['l'] === null && $dw['w'] === null && $dw['h'] === null) {
                    $dw = null;
                }
            }
            if ($dw === null) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'No weight or size for this SKU in Dim/Wt Master.'];

                continue;
            }
            $hash = $this->dimWtHash($dw);
            $stored = $this->dimWtSyncMap()[$key] ?? null;
            if ($auto && ($stored === null || $stored === $hash)) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => $stored === null ? 'Not pushed yet: use Push Dim/Wt.' : 'Already up to date.'];

                continue;
            }
            $hasDims = $dw['l'] !== null && $dw['w'] !== null && $dw['h'] !== null;
            if (! $hasDims && $dw['wt'] === null) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Length, width and height are all needed (only some are in Dim/Wt Master).'];

                continue;
            }

            try {
                $r = $this->pushDimWtOne($sku, $itemId, $dw);
            } catch (\Throwable $e) {
                $r = ['success' => false, 'message' => $e->getMessage()];
            }
            if ($r['success'] ?? false) {
                $sent = ($hasDims ? $dw['l'].' x '.$dw['w'].' x '.$dw['h'].' in' : 'no size').', '.($dw['wt'] !== null ? $dw['wt'].' lb' : 'no weight');
                DB::table($this->dimWtTable())->updateOrInsert(['sku' => $key], ['values_hash' => $hash, 'sent' => $sent, 'pushed_at' => now(), 'updated_at' => now(), 'created_at' => now()]);
                $this->dimWtSyncMemo[$key] = $hash;
                $note = trim((string) ($r['message'] ?? ''));
                $results[] = ['sku' => $sku, 'status' => 'pushed', 'message' => str_starts_with($note, 'Partly') ? $note : $this->cfg()['label'].' accepted '.$sent.'.'];
            } else {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => (string) ($r['message'] ?? $this->cfg()['label'].' rejected it.')];
            }
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    // ---- Category sync: the eBay category in Category Master is pushed to the live listing when they differ. ----

    /**
     * Category Master / Product Master category path per SKU key (the one the page shows when nothing is pulled),
     * cached for a minute so that a run of sync requests does not rebuild it every time.
     *
     * @return array<string, string>
     */
    protected function appCategoryPaths(): array
    {
        return Cache::remember($this->cacheKey('app_category_paths'), 60, fn () => $this->categoriesBySku($this->listingRows()));
    }

    /**
     * The category the app holds for each SKU: sku key => {path, id}. The path comes from the same chain the page uses
     * (Category Master eBay category, CAT-5C, Product Master, parent SKU); the id is Category Master's eBay category id.
     *
     * @param  list<string>  $skus
     * @return array<string, array{path: string, id: string}>
     */
    protected function desiredCategoryInputs(array $skus): array
    {
        $out = [];
        $paths = $this->appCategoryPaths();
        $ids = [];
        if (Schema::hasTable('category_masters')) {
            $idCol = $this->categoryMasterColumn().'_id';
            if (Schema::hasColumn('category_masters', 'sku') && Schema::hasColumn('category_masters', $idCol)) {
                foreach (DB::table('category_masters')->whereIn('sku', array_values($skus))->get(['sku', $idCol]) as $row) {
                    $ids[$this->skuKey((string) $row->sku)] = trim((string) ($row->{$idCol} ?? ''));
                }
            }
        }
        foreach ($skus as $sku) {
            $key = $this->skuKey($sku);
            $path = trim((string) ($paths[$key] ?? ''));
            $id = $ids[$key] ?? '';
            if ($path !== '' || $id !== '') {
                $out[$key] = ['path' => $path, 'id' => $id];
            }
        }

        return $out;
    }

    /**
     * The eBay leaf category of those inputs. The path is tried first (Category Master can be edited without its
     * stored id being refreshed), then the id.
     *
     * @param  array{path: string, id: string}  $input
     * @return array{id: string, path: string}|null
     */
    protected function resolveEbayLeaf(array $input): ?array
    {
        $leaf = $input['path'] !== '' ? EbayCategoryTree::byPath($input['path']) : null;
        if ($leaf === null && $input['id'] !== '') {
            $leaf = EbayCategoryTree::byId($input['id']);
        }

        return $leaf === null ? null : ['id' => (string) $leaf['id'], 'path' => (string) $leaf['path']];
    }

    /**
     * POST /ebay1-data/sync-category
     * For each SKU with a live listing: reads the category eBay has now and, when it is not the eBay category held in
     * Category Master, moves the live listing there (ReviseFixedPriceItem). Used by Auto Push, so a category changed in
     * the app reaches eBay by itself. A category eBay refuses is reported and left as it is.
     */
    public function syncCategories(Request $request)
    {
        $data = $request->validate([
            'skus' => 'required|array|min:1|max:5',
            'skus.*' => 'required|string|max:191',
        ]);
        @set_time_limit(180);
        $skus = array_values(array_unique(array_filter(array_map('trim', $data['skus']))));
        $inputs = $this->desiredCategoryInputs($skus);
        $service = null;
        $results = [];

        foreach ($skus as $sku) {
            $key = $this->skuKey($sku);
            $input = $inputs[$key] ?? null;
            if ($input === null) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'No category is set for this SKU in the app.'];

                continue;
            }
            $itemId = $this->liveItemId($sku);
            if (! preg_match('/^\d{9,15}$/', $itemId)) {
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => 'Not listed on '.$this->cfg()['label'].'.'];

                continue;
            }
            // Already confirmed to match: no eBay call for a week (a change of category gives a new key).
            $cacheKey = 'ebay_cat_sync:'.$this->cfg()['key'].':'.md5($key.'|'.$input['path'].'|'.$input['id'].'|'.$itemId);
            if (Cache::has($cacheKey)) {
                $results[] = ['sku' => $sku, 'status' => 'same', 'message' => 'Category already matches.'];

                continue;
            }
            $want = $this->resolveEbayLeaf($input);
            if ($want === null) {
                $why = EbayCategoryTree::load()['categories'] ?? [];
                $results[] = ['sku' => $sku, 'status' => 'skipped', 'message' => $why === []
                    ? 'The eBay category list could not be loaded.'
                    : '"'.($input['path'] !== '' ? $input['path'] : $input['id']).'" is not an eBay leaf category (set it from Change Category).'];

                continue;
            }
            try {
                $service ??= app($this->cfg()['service']);
                $response = $service->getItem($itemId);
            } catch (\Throwable $e) {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $e->getMessage()];

                continue;
            }
            $item = is_array($response) ? ($response['Item'] ?? null) : null;
            if (! is_array($item)) {
                $why = trim((string) ($service->lastGetItemError ?? ''));
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => $why !== '' ? $why : 'eBay did not return the listing.'];

                continue;
            }
            $liveId = trim((string) ($item['PrimaryCategory']['CategoryID'] ?? ''));
            if ($liveId !== '' && $liveId === $want['id']) {
                Cache::put($cacheKey, 1, now()->addDays(7));
                $this->storeSyncedCategory($sku, $want, false);
                $results[] = ['sku' => $sku, 'status' => 'same', 'message' => 'Category already matches.'];

                continue;
            }

            try {
                $pushed = $service->updateCategory($itemId, $want['id']);
            } catch (\Throwable $e) {
                $pushed = ['success' => false, 'message' => $e->getMessage()];
            }
            Log::info('Ebay Data category sync', [
                'page' => $this->cfg()['key'], 'sku' => $sku, 'item_id' => $itemId, 'from' => $liveId, 'to' => $want['id'], 'ok' => (bool) ($pushed['success'] ?? false),
            ]);
            if ($pushed['success'] ?? false) {
                Cache::put($cacheKey, 1, now()->addDays(7));
                $this->storeSyncedCategory($sku, $want, true);
                $results[] = ['sku' => $sku, 'status' => 'changed', 'from' => $liveId, 'to' => $want['id'], 'message' => 'Moved to '.$want['path'].'.'];
            } else {
                $results[] = ['sku' => $sku, 'status' => 'failed', 'message' => (string) ($pushed['message'] ?? 'eBay rejected the category change.')];
            }
        }

        return response()->json(['success' => true, 'results' => $results]);
    }

    /** Keeps the stored pull of a SKU on the category eBay now has. A real change also drops the old category's specifics. */
    protected function storeSyncedCategory(string $sku, array $want, bool $changed): void
    {
        $table = $this->t('item_specifics');
        if (! Schema::hasTable($table)) {
            return;
        }
        $key = $this->skuKey($sku);
        $row = DB::table($table)->where('sku', $key)->first(['id', 'specifics']);
        if (! $row) {
            return;
        }
        $payload = ['category_path' => $want['path'], 'updated_at' => now()];
        if (Schema::hasColumn($table, 'category_id')) {
            $payload['category_id'] = $want['id'];
        }
        if ($changed) {
            $kept = [];
            $decoded = json_decode((string) $row->specifics, true);
            foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
                if (str_starts_with((string) $name, '__')) {
                    $kept[$name] = $value;
                }
            }
            $payload['specifics'] = json_encode($kept, JSON_UNESCAPED_UNICODE);
            if (Schema::hasTable($this->t('pending_specifics'))) {
                DB::table($this->t('pending_specifics'))->where('sku', $key)->delete();
            }
        }
        DB::table($table)->where('id', $row->id)->update($payload);
    }

    // ---- CSV: Export CSV takes every row, category and item specific out; Import CSV puts them back (or enters them). ----

    /** Hook: a cell set by Import CSV waits for Push / Auto Push (false on a page that cannot push to its marketplace). */
    protected function importMarksPending(): bool
    {
        return true;
    }

    /**
     * GET /ebay1-data/export-csv?category=
     * Every row of the page (or of one category) with its category, title, price and every item specific as a column.
     * The file can be changed and given back to Import CSV.
     */
    public function exportCsv(Request $request)
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '768M');

        $payload = $this->rows($request)->getData(true);
        if ((int) ($payload['status'] ?? 500) !== 200) {
            abort(500, (string) ($payload['message'] ?? 'The data could not be loaded.'));
        }
        $category = trim((string) $request->query('category', ''));
        $rows = array_values(array_filter(
            (array) ($payload['data'] ?? []),
            static fn ($row) => $category === '' || trim((string) ($row['category'] ?? '')) === $category
        ));

        // Columns: every item specific any exported row has, in the order they first appear.
        $columns = [];
        foreach ($rows as $row) {
            foreach (array_keys((array) ($row['specifics'] ?? [])) as $name) {
                $name = (string) $name;
                $key = $this->aspectKey($name);
                if ($key !== '' && ! str_starts_with($name, '__') && ! isset($columns[$key])) {
                    $columns[$key] = $name;
                }
            }
        }

        $slug = $category === '' ? '' : '_'.trim((string) preg_replace('/[^a-z0-9]+/i', '_', $category), '_');
        $fileName = $this->cfg()['key'].'_item_data'.mb_substr($slug, 0, 60).'.csv';
        $header = array_merge(['SKU', 'Parent', 'Category', 'Listing ID', $this->titleName(), $this->priceName()], array_values($columns));

        return response()->streamDownload(function () use ($rows, $columns, $header) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the file as UTF-8
            fputcsv($out, $header);
            foreach ($rows as $row) {
                $specifics = (array) ($row['specifics'] ?? []);
                $byKey = [];
                foreach ($specifics as $name => $value) {
                    $byKey[$this->aspectKey((string) $name)] = is_scalar($value) ? (string) $value : '';
                }
                $line = [
                    (string) ($row['sku'] ?? ''),
                    (string) ($row['parent'] ?? ''),
                    (string) ($row['category'] ?? ''),
                    (string) ($row['item_id'] ?? ''),
                    (string) ($row['ebay_title'] ?? ''),
                    ($row['ebay_price'] ?? null) === null ? '' : (string) $row['ebay_price'],
                ];
                foreach (array_keys($columns) as $key) {
                    $line[] = $byKey[$key] ?? '';
                }
                fputcsv($out, $line);
            }
            fclose($out);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * POST /ebay1-data/import-csv   (multipart: file)
     * Enters data from a CSV: one row per SKU. Column "SKU" says which SKU, "Category" (optional) moves it to that tab,
     * the title and price columns set the title and price, and every other column is an item specific (a new
     * name becomes a new column). A blank cell leaves what the SKU has; a SKU that is not a CP Master SKU is skipped.
     * The file Export CSV gives is accepted as it is.
     */
    public function importCsv(Request $request)
    {
        $request->validate(['file' => 'required|file|max:20480']);
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return response()->json(['success' => false, 'message' => 'The data table of this page is missing.'], 500);
        }
        @set_time_limit(600);
        @ini_set('memory_limit', '768M');

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if ($handle === false) {
            return response()->json(['success' => false, 'message' => 'The file could not be read.'], 422);
        }
        $firstLine = ltrim((string) fgets($handle), "\xEF\xBB\xBF");
        rewind($handle);
        $delimiter = ',';
        foreach ([';', "\t", '|'] as $candidate) {
            if (substr_count($firstLine, $candidate) > substr_count($firstLine, $delimiter)) {
                $delimiter = $candidate;
            }
        }
        $utf8 = static function ($value): string {
            $value = (string) $value;

            return mb_check_encoding($value, 'UTF-8') ? $value : (string) mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
        };

        $header = fgetcsv($handle, 0, $delimiter);
        if (! is_array($header) || count($header) < 2) {
            fclose($handle);

            return response()->json(['success' => false, 'message' => 'The first row must be the column names (SKU, Category, and one column for each item specific).'], 422);
        }

        $skuAliases = ['sku', 'sellersku', 'itemsku', 'productsku', 'skucode', 'merchantsku', 'childsku'];
        $catAliases = ['category', 'categorypath', 'producttype', 'categoryname', 'marketplacecategory'];
        if (isset($this->cfg()['col_titles']['category'])) {
            $catAliases[] = $this->aspectKey((string) $this->cfg()['col_titles']['category']);
        }
        $titleKeys = array_unique(array_filter([$this->aspectKey($this->titleName()), 'title', 'producttitle', 'listingtitle', 'ebaytitle', 'productname']));
        $priceKeys = array_unique(array_filter([$this->aspectKey($this->priceName()), 'price']));
        $ignoreKeys = ['parent', 'listingid', 'itemid', 'productid', 'goodsid', 'listed', 'inv', 'nrreq', 'upc', 'buyerlink'];

        $skuCol = $catCol = $titleCol = $priceCol = null;
        $specCols = [];
        foreach ($header as $index => $label) {
            $label = trim($utf8($index === 0 ? ltrim((string) $label, "\xEF\xBB\xBF") : $label));
            $key = $this->aspectKey($label);
            if ($key === '') {
                continue;
            }
            if ($skuCol === null && in_array($key, $skuAliases, true)) {
                $skuCol = $index;
            } elseif ($catCol === null && in_array($key, $catAliases, true)) {
                $catCol = $index;
            } elseif ($titleCol === null && in_array($key, $titleKeys, true)) {
                $titleCol = $index;
            } elseif ($priceCol === null && in_array($key, $priceKeys, true)) {
                $priceCol = $index;
            } elseif (! in_array($key, $ignoreKeys, true) && ! preg_match('/[{}<>;]/', $label) && mb_strlen($label) <= 120) {
                $specCols[$index] = $label;
            }
        }
        if ($skuCol === null) {
            fclose($handle);

            return response()->json(['success' => false, 'message' => 'The file has no SKU column. The first row must hold the column names, and one of them must be "SKU".'], 422);
        }

        // The rows as the page shows them now: the SKUs that exist, and the value of each cell, so a file that repeats
        // what the page shows (the file Export gives) changes nothing.
        $shown = $this->rows($request)->getData(true);
        if ((int) ($shown['status'] ?? 500) !== 200) {
            fclose($handle);

            return response()->json(['success' => false, 'message' => (string) ($shown['message'] ?? 'The current data could not be loaded.')], 500);
        }
        $known = [];
        $shownRow = [];
        foreach ((array) ($shown['data'] ?? []) as $entry) {
            $sku = trim((string) ($entry['sku'] ?? ''));
            if ($sku === '') {
                continue;
            }
            $key = $this->skuKey($sku);
            $known[$key] = $sku;
            $cellsShown = [];
            foreach ((array) ($entry['specifics'] ?? []) as $shownName => $shownValue) {
                $cellsShown[$this->aspectKey((string) $shownName)] = is_scalar($shownValue) ? trim((string) $shownValue) : '';
            }
            $shownRow[$key] = [
                'category' => trim((string) ($entry['category'] ?? '')),
                'title' => trim((string) ($entry['ebay_title'] ?? '')),
                'price' => $entry['ebay_price'] ?? null,
                'cells' => $cellsShown,
            ];
        }
        unset($shown);
        $stored = [];
        foreach (DB::table($this->t('item_specifics'))->select(['sku', 'category_path', 'specifics'])->get() as $row) {
            $stored[$this->skuKey((string) $row->sku)] = $row;
        }

        $markPending = $this->importMarksPending();
        $now = now();
        $skusChanged = $cells = $categoriesChanged = $unchanged = $blank = 0;
        $unknown = [];
        $problems = [];
        $seen = [];
        $line = 1;
        while (($cols = fgetcsv($handle, 0, $delimiter)) !== false) {
            $line++;
            $sku = trim($utf8($cols[$skuCol] ?? ''));
            if ($sku === '') {
                continue;
            }
            $key = $this->skuKey($sku);
            if (! isset($known[$key])) {
                $unknown[] = $sku;

                continue;
            }
            $seen[$key] = true;
            $realSku = $known[$key];
            $category = $catCol !== null ? trim($utf8($cols[$catCol] ?? '')) : '';
            $changes = [];
            foreach ($specCols as $index => $name) {
                $value = trim($utf8($cols[$index] ?? ''));
                if ($value !== '') {
                    $changes[$name] = mb_substr($value, 0, 2000);
                }
            }
            $title = $titleCol !== null ? trim($utf8($cols[$titleCol] ?? '')) : '';
            $priceText = $priceCol !== null ? str_replace([',', '$', ' '], '', trim($utf8($cols[$priceCol] ?? ''))) : '';
            if ($category === '' && $changes === [] && $title === '' && $priceText === '') {
                $blank++;

                continue;
            }

            $row = $stored[$key] ?? null;
            $decoded = $row ? json_decode((string) $row->specifics, true) : [];
            $decoded = is_array($decoded) ? $decoded : [];
            $rowCells = 0;
            $changedNames = [];
            foreach ($changes as $name => $value) {
                $target = $name;
                foreach (array_keys($decoded) as $existing) {
                    if ($this->aspectKey((string) $existing) === $this->aspectKey($name)) {
                        $target = (string) $existing;
                        break;
                    }
                }
                $shownValue = $shownRow[$key]['cells'][$this->aspectKey($name)] ?? null;
                if ($shownValue === $value) {
                    continue; // the page already shows this value
                }
                if (isset($decoded[$target]) && is_scalar($decoded[$target]) && trim((string) $decoded[$target]) === $value) {
                    continue;
                }
                $decoded[$target] = $value;
                $changedNames[] = $target;
                $rowCells++;
            }
            if ($title !== '') {
                if ($title === $shownRow[$key]['title']) {
                    // already what the page shows
                } elseif (mb_strlen($title) > $this->titleMax()) {
                    $problems[] = 'Row '.$line.' ('.$realSku.'): '.$this->titleName().' is longer than '.$this->titleMax().' characters, not changed.';
                } else {
                    $decoded['__ebay_title'] = $title;
                    $rowCells++;
                }
            }
            if ($priceText !== '' && is_numeric($priceText) && (float) $priceText == 0.0) {
                // a price of 0 means "no price": left as it is
            } elseif ($priceText !== '') {
                if (! is_numeric($priceText) || (float) $priceText < 0.01 || (float) $priceText > 100000) {
                    $problems[] = 'Row '.$line.' ('.$realSku.'): '.$this->priceName().' "'.$priceText.'" is not a number above 0, not changed.';
                } else {
                    $price = number_format((float) $priceText, 2, '.', '');
                    $shownPrice = $shownRow[$key]['price'];
                    if (is_numeric($shownPrice) && abs((float) $shownPrice - (float) $price) < 0.005) {
                        // already what the page shows
                    } else {
                        $decoded['__ebay_price'] = $price;
                        $rowCells++;
                    }
                }
            }
            $currentPath = trim((string) ($row->category_path ?? ''));
            // The category the page shows (the stored one, else Category Master / CAT-5C / Product Master) is not a change.
            $categoryChanged = $category !== '' && $category !== $shownRow[$key]['category'];
            if ($rowCells === 0 && ! $categoryChanged) {
                $unchanged++;

                continue;
            }

            $payload = ['specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE), 'updated_at' => $now];
            if ($categoryChanged) {
                $payload['category_path'] = mb_substr($category, 0, 500);
                $categoriesChanged++;
            }
            if ($row) {
                DB::table($this->t('item_specifics'))->where('sku', $key)->update($payload);
            } else {
                DB::table($this->t('item_specifics'))->insert($payload + ['sku' => $key, 'created_at' => $now]);
            }
            $stored[$key] = (object) [
                'sku' => $key,
                'category_path' => $payload['category_path'] ?? $currentPath,
                'specifics' => $payload['specifics'],
            ];
            if ($markPending) {
                foreach ($changedNames as $name) {
                    $this->markPendingSpecific($realSku, $name);
                }
            }
            $skusChanged++;
            $cells += $rowCells;
        }
        fclose($handle);
        Cache::forget($this->cacheKey('column_options'));

        Log::info($this->cfg()['label'].' item data: CSV import', [
            'user_id' => $request->user()?->id, 'skus' => $skusChanged, 'cells' => $cells, 'categories' => $categoriesChanged, 'unknown' => count($unknown),
        ]);

        return response()->json([
            'success' => true,
            'rows' => count($seen),
            'skus_changed' => $skusChanged,
            'cells' => $cells,
            'categories_changed' => $categoriesChanged,
            'unchanged' => $unchanged,
            'blank_rows' => $blank,
            'unknown_skus' => array_slice(array_values(array_unique($unknown)), 0, 50),
            'unknown_count' => count(array_unique($unknown)),
            'problems' => array_slice($problems, 0, 50),
        ]);
    }

    // ---- Missing item specifics history: one figure per day, over every category. ----

    /**
     * POST /ebay2-item-data/sync-from-main (and eBay 3)
     * Brings this page in line with the eBay 1 page: item specifics and category of every SKU, and the columns
     * added by hand or filled from Technical Specifications. App only, nothing is sent to eBay. The eBay title,
     * the pending title and price, and the eBay item ID are never copied (each account has its own).
     */
    public function syncFromMain()
    {
        if ($this->cfg()['main']) {
            return response()->json(['success' => false, 'message' => 'This is the main page.'], 422);
        }
        foreach (['item_specifics'] as $name) {
            if (! Schema::hasTable($this->t($name)) || ! Schema::hasTable('ebay1_'.$name)) {
                return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (eBay 2 / eBay 3 data tables are missing).'], 500);
            }
        }
        @set_time_limit(600);
        $own = $this->t('item_specifics');
        $skus = 0;
        $now = now();

        DB::table('ebay1_item_specifics')->orderBy('id')->chunkById(500, function ($chunk) use ($own, $now, &$skus) {
            $mine = DB::table($own)->whereIn('sku', $chunk->pluck('sku')->all())->get()->keyBy('sku');
            foreach ($chunk as $main) {
                $mainSpecs = json_decode((string) $main->specifics, true);
                $mainSpecs = is_array($mainSpecs) ? $mainSpecs : [];
                $row = $mine->get($main->sku);
                $specs = $row ? json_decode((string) $row->specifics, true) : [];
                $specs = is_array($specs) ? $specs : [];
                foreach ($mainSpecs as $name => $value) {
                    if (str_starts_with((string) $name, '__')) {
                        continue;
                    }
                    $target = (string) $name;
                    foreach (array_keys($specs) as $existing) {
                        if ($this->aspectKey((string) $existing) === $this->aspectKey((string) $name)) {
                            $target = (string) $existing;
                            break;
                        }
                    }
                    $specs[$target] = $value;
                }
                $payload = [
                    'category_id' => $main->category_id,
                    'category_path' => $main->category_path,
                    'specifics' => json_encode($specs, JSON_UNESCAPED_UNICODE),
                    'updated_at' => $now,
                ];
                if ($row) {
                    DB::table($own)->where('id', $row->id)->update($payload);
                } else {
                    DB::table($own)->insert($payload + ['sku' => $main->sku, 'item_id' => null, 'pulled_at' => $main->pulled_at, 'created_at' => $now]);
                }
                $skus++;
            }
        });

        $columns = 0;
        foreach ([
            'extra_columns' => ['category_hash', 'name_key'],
            'column_sources' => ['category_hash', 'column_key'],
        ] as $name => $keys) {
            if (! Schema::hasTable($this->t($name)) || ! Schema::hasTable('ebay1_'.$name)) {
                continue;
            }
            foreach (DB::table('ebay1_'.$name)->get() as $main) {
                $has = DB::table($this->t($name))->where($keys[0], $main->{$keys[0]})->where($keys[1], $main->{$keys[1]})->exists();
                if (! $has) {
                    $payload = (array) $main;
                    unset($payload['id']);
                    DB::table($this->t($name))->insert($payload);
                    $columns++;
                }
            }
        }
        Cache::forget($this->cacheKey('column_options'));

        return response()->json(['success' => true, 'skus' => $skus, 'columns' => $columns]);
    }

    /**
     * GET /ebay1-data/missing-history
     * The last 120 days, newest first.
     */
    public function missingHistory()
    {
        if (! Schema::hasTable($this->t('missing_history'))) {
            return response()->json(['success' => true, 'days' => [], 'message' => 'Run php artisan migrate to start the history.']);
        }
        $days = DB::table($this->t('missing_history'))
            ->orderByDesc('snapshot_date')
            ->limit(120)
            ->get(['snapshot_date', 'total_missing', 'total_cells', 'categories_count', 'categories', 'updated_at'])
            ->map(static fn ($row) => [
                'date' => (string) $row->snapshot_date,
                'missing' => (int) $row->total_missing,
                'cells' => (int) $row->total_cells,
                'categories_count' => (int) $row->categories_count,
                'categories' => json_decode((string) $row->categories, true) ?: [],
                'updated_at' => (string) $row->updated_at,
            ])
            ->values();

        return response()->json(['success' => true, 'days' => $days]);
    }

    /**
     * POST /ebay1-data/missing-history
     * Saves today's figure (the latest one sent today replaces the earlier one).
     */
    public function saveMissingHistory(Request $request)
    {
        $data = $request->validate([
            'missing' => 'required|integer|min:0|max:100000000',
            'cells' => 'required|integer|min:0|max:100000000',
            'categories' => 'nullable|array|max:500',
            'categories.*.name' => 'required|string|max:255',
            'categories.*.missing' => 'required|integer|min:0',
            'categories.*.cells' => 'nullable|integer|min:0',
        ]);
        if (! Schema::hasTable($this->t('missing_history'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_missing_history is missing).'], 500);
        }
        $categories = array_values(array_map(static fn ($c) => [
            'name' => (string) $c['name'],
            'missing' => (int) $c['missing'],
            'cells' => (int) ($c['cells'] ?? 0),
        ], (array) ($data['categories'] ?? [])));
        $today = now()->toDateString();
        $payload = [
            'total_missing' => (int) $data['missing'],
            'total_cells' => (int) $data['cells'],
            'categories_count' => count($categories),
            'categories' => json_encode($categories),
            'updated_at' => now(),
        ];
        if (DB::table($this->t('missing_history'))->where('snapshot_date', $today)->exists()) {
            DB::table($this->t('missing_history'))->where('snapshot_date', $today)->update($payload);
        } else {
            DB::table($this->t('missing_history'))->insert($payload + ['snapshot_date' => $today, 'created_at' => now()]);
        }

        return response()->json(['success' => true, 'date' => $today]);
    }

    // ---- Auto Push: the on/off switch and the item specifics edited by hand that are not on eBay yet. ----

    protected function autoPushEnabled(): bool
    {
        if (! Schema::hasTable($this->t('settings'))) {
            return false;
        }

        return (string) DB::table($this->t('settings'))->where('key', 'auto_push')->value('value') === '1';
    }

    /**
     * POST /ebay1-data/auto-push
     */
    public function setAutoPush(Request $request)
    {
        $data = $request->validate(['enabled' => 'required|boolean']);
        if (! Schema::hasTable($this->t('settings'))) {
            return response()->json(['success' => false, 'message' => 'Run php artisan migrate first (table ebay1_settings is missing).'], 500);
        }
        $enabled = (bool) $data['enabled'];
        $exists = DB::table($this->t('settings'))->where('key', 'auto_push')->exists();
        if ($exists) {
            DB::table($this->t('settings'))->where('key', 'auto_push')->update(['value' => $enabled ? '1' : '0', 'updated_at' => now()]);
        } else {
            DB::table($this->t('settings'))->insert(['key' => 'auto_push', 'value' => $enabled ? '1' : '0', 'created_at' => now(), 'updated_at' => now()]);
        }

        return response()->json(['success' => true, 'enabled' => $enabled]);
    }

    /**
     * @return array<string, array<string, string>> SKU key => [aspect key => column name]
     */
    protected function pendingSpecificsBySku(): array
    {
        if (! Schema::hasTable($this->t('pending_specifics'))) {
            return [];
        }
        $out = [];
        foreach (DB::table($this->t('pending_specifics'))->select(['sku', 'name_key', 'name'])->get() as $row) {
            $out[$this->skuKey((string) $row->sku)][(string) $row->name_key] = (string) $row->name;
        }

        return $out;
    }

    protected function markPendingSpecific(string $sku, string $name): void
    {
        $key = $this->aspectKey($name);
        if ($key === '' || ! Schema::hasTable($this->t('pending_specifics'))) {
            return;
        }
        $where = ['sku' => $this->skuKey($sku), 'name_key' => $key];
        if (DB::table($this->t('pending_specifics'))->where($where)->exists()) {
            DB::table($this->t('pending_specifics'))->where($where)->update(['name' => $name, 'updated_at' => now()]);
        } else {
            DB::table($this->t('pending_specifics'))->insert($where + ['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * @param  list<string>  $names
     */
    protected function clearPendingSpecifics(string $sku, array $names): void
    {
        if ($names === [] || ! Schema::hasTable($this->t('pending_specifics'))) {
            return;
        }
        $keys = array_values(array_filter(array_map(fn ($n) => $this->aspectKey((string) $n), $names)));
        if ($keys !== []) {
            DB::table($this->t('pending_specifics'))->where('sku', $this->skuKey($sku))->whereIn('name_key', $keys)->delete();
        }
    }

    protected function clearPending(string $sku, string $field): void
    {
        if (! Schema::hasTable($this->t('item_specifics'))) {
            return;
        }
        $key = $this->skuKey($sku);
        $stored = DB::table($this->t('item_specifics'))->where('sku', $key)->first();
        if (! $stored) {
            return;
        }
        $decoded = json_decode((string) $stored->specifics, true);
        if (! is_array($decoded) || ! array_key_exists($field, $decoded)) {
            return;
        }
        unset($decoded[$field]);
        DB::table($this->t('item_specifics'))->where('sku', $key)->update([
            'specifics' => json_encode($decoded, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
    }

    protected function clearPendingTitle(string $sku): void
    {
        $this->clearPending($sku, '__ebay_title');
    }

    protected function clearPendingPrice(string $sku): void
    {
        $this->clearPending($sku, '__ebay_price');
    }

    /**
     * Settings key that remembers the UPC last confirmed on eBay for a SKU (settings keys are limited to 100 characters).
     * "u2.": the first version ("u.") could be saved while eBay still showed "Does not apply", so every SKU is checked again once.
     */
    protected function upcMarkerKey(string $sku): string
    {
        return 'u2.'.md5($this->skuKey($sku));
    }

    /** @return array<string, string> marker key => UPC last pushed */
    protected function upcPushedMap(): array
    {
        if (! Schema::hasTable($this->t('settings'))) {
            return [];
        }

        return DB::table($this->t('settings'))->where('key', 'like', 'u2.%')->pluck('value', 'key')
            ->map(static fn ($v) => (string) $v)->all();
    }

    protected function markUpcPushed(string $sku, string $upc): void
    {
        if (! Schema::hasTable($this->t('settings'))) {
            return;
        }
        $key = $this->upcMarkerKey($sku);
        if (DB::table($this->t('settings'))->where('key', $key)->exists()) {
            DB::table($this->t('settings'))->where('key', $key)->update(['value' => $upc, 'updated_at' => now()]);
        } else {
            DB::table($this->t('settings'))->insert(['key' => $key, 'value' => $upc, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /**
     * Extra fields of a row for pages that show more than the eBay columns (Amz Data: the browse category).
     *
     * @return array<string, mixed>
     */
    protected function extraRowFields(string $skuKey): array
    {
        return [];
    }

    protected function skuKey(string $sku): string
    {
        return strtoupper(trim(str_replace("\u{00a0}", ' ', $sku)));
    }

    protected function num(mixed $value): ?float
    {
        if ($value === null || $value === '' || ! is_numeric($value)) {
            return null;
        }

        return (float) $value;
    }
}
