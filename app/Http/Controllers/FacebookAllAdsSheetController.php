<?php

namespace App\Http\Controllers;

use App\Http\Controllers\MarketPlace\ShopifyAdsMasterController;
use App\Http\Controllers\Sales\FacebookMarketplaceController;
use App\Models\FacebookAdType;
use App\Models\FacebookAllAdsSheet;
use App\Models\FacebookB2bB2cOption;
use App\Models\FacebookCampaignSheetTag;
use App\Models\FacebookSheetTag;
use App\Services\ShopifyMarketingReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv as CsvReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Backs the "Facebook All Ads Sheet" page (/facebook-all-ads-sheet).
 *
 * The page is a generic sheet importer: users upload any CSV / Excel / TSV
 * file and the rows are stored verbatim as JSON in `facebook_all_ads_sheet`.
 * Each upload type (Campaign / Spend / Sales) keeps only its newest batch;
 * CH and Ad Type copy onto the new rows by Campaign ID. The Tabulator
 * renders whichever columns the upload carried, without any schema change.
 */
class FacebookAllAdsSheetController extends Controller
{
    /**
     * Allowed ad-type values for each page-type filter. The first two keys
     * (`video` / `carousal`) are the legacy combined buckets that back the
     * standalone `/facebook-video-ads-sheet` + `/facebook-carousal-ads-sheet`
     * pages. The four single-type keys back the per-ad_type child pages
     * under `/facebook-ads/*` and `/instagram-ads/*`.
     */
    private const TYPE_FILTERS = [
        'video'           => ['GROUP VIDEO',    'PARENT VIDEO'],
        'carousal'        => ['GROUP CAROUSAL', 'PARENT CAROUSAL'],
        'group-video'     => ['GROUP VIDEO'],
        'group-carousal'  => ['GROUP CAROUSAL'],
        'parent-video'    => ['PARENT VIDEO'],
        'parent-carousal' => ['PARENT CAROUSAL'],
        // Music Store / Music School — same Meta dataset, lensed to a single
        // ad_type. These back the /music-store-ads-sheet + /music-school-ads-sheet
        // pages under the Facebook menu.
        'music-store'     => ['MUSIC STORE'],
        'music-school'    => ['MUSIC SCHOOL'],
    ];

    /** All-ads page (no ad_type filter, full dropdown). */
    public function index()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'all',
            'pageTitle'      => 'Meta Ads All',
            'pageSubtitle'   => 'Generic CSV / Excel / TSV importer — upload any sheet and view it as a table',
            'allowedAdTypes'    => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes'  => true,
            'chOptions'         => FacebookAllAdsSheet::CH_OPTIONS,
        ]);
    }

    /** Video-only page — shows GROUP VIDEO + PARENT VIDEO rows. */
    public function videoIndex()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'video',
            'pageTitle'      => 'Facebook Video Ads Sheet',
            'pageSubtitle'   => 'Rows tagged GROUP VIDEO or PARENT VIDEO',
            'allowedAdTypes' => self::TYPE_FILTERS['video'],
            'chOptions'      => FacebookAllAdsSheet::CH_OPTIONS,
        ]);
    }

    /** Facebook channel page — same sheet, lensed to CH = "FB" rows. */
    public function facebookIndex()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'all',
            'pageTitle'      => 'Facebook',
            'pageSubtitle'   => 'Campaigns tagged CH = FB',
            'allowedAdTypes'    => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes'  => true,
            'chOptions'         => FacebookAllAdsSheet::CH_OPTIONS,
            'chFilter'          => 'FB',
        ]);
    }

    /**
     * Render a child page lensed to a single (CH, ad_type) pair. Backs the eight
     * `/facebook-ads/*` and `/instagram-ads/*` single-type children. The shared
     * blade only needs `pageType` + `chFilter` + an `allowedAdTypes` whitelist.
     */
    private function renderTypedChannelChild(string $chFilter, string $typeKey, string $shortLabel): \Illuminate\View\View
    {
        $allowed = self::TYPE_FILTERS[$typeKey] ?? FacebookAllAdsSheet::allAdTypes();
        $channelLabel = $chFilter === 'FB' ? 'Facebook' : 'Instagram';

        return view('facebook-all-ads-sheet', [
            'pageType'       => $typeKey,
            'pageTitle'      => $channelLabel.' — '.$shortLabel,
            'pageSubtitle'   => 'CH = '.$chFilter.' · '.implode(' / ', $allowed).' rows',
            'allowedAdTypes' => $allowed,
            'chOptions'      => FacebookAllAdsSheet::CH_OPTIONS,
            'chFilter'       => $chFilter,
        ]);
    }

    /** Facebook → G VIDEO child page: CH = "FB" + ad_type = "GROUP VIDEO". */
    public function facebookGroupVideoIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('FB', 'group-video', 'G Video');
    }

    /** Facebook → G CAROUSAL child page: CH = "FB" + ad_type = "GROUP CAROUSAL". */
    public function facebookGroupCarousalIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('FB', 'group-carousal', 'G Carousal');
    }

    /** Facebook → P VIDEO child page: CH = "FB" + ad_type = "PARENT VIDEO". */
    public function facebookParentVideoIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('FB', 'parent-video', 'P Video');
    }

    /** Facebook → P CAROUSAL child page: CH = "FB" + ad_type = "PARENT CAROUSAL". */
    public function facebookParentCarousalIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('FB', 'parent-carousal', 'P Carousal');
    }

    /** Instagram channel page — same sheet, lensed to CH = "Insta" rows. */
    public function instagramIndex()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'all',
            'pageTitle'      => 'Instagram',
            'pageSubtitle'   => 'Campaigns tagged CH = Insta',
            'allowedAdTypes'    => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes'  => true,
            'chOptions'         => FacebookAllAdsSheet::CH_OPTIONS,
            'chFilter'          => 'Insta',
        ]);
    }

    /** Instagram → G VIDEO child page: CH = "Insta" + ad_type = "GROUP VIDEO". */
    public function instagramGroupVideoIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('Insta', 'group-video', 'G Video');
    }

    /** Instagram → G CAROUSAL child page: CH = "Insta" + ad_type = "GROUP CAROUSAL". */
    public function instagramGroupCarousalIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('Insta', 'group-carousal', 'G Carousal');
    }

    /** Instagram → P VIDEO child page: CH = "Insta" + ad_type = "PARENT VIDEO". */
    public function instagramParentVideoIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('Insta', 'parent-video', 'P Video');
    }

    /** Instagram → P CAROUSAL child page: CH = "Insta" + ad_type = "PARENT CAROUSAL". */
    public function instagramParentCarousalIndex(): \Illuminate\View\View
    {
        return $this->renderTypedChannelChild('Insta', 'parent-carousal', 'P Carousal');
    }

    /** Music Store page — Meta dataset lensed to ad_type = MUSIC STORE. */
    public function musicStoreIndex()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'music-store',
            'pageTitle'      => 'Music Store',
            'pageSubtitle'      => 'Meta campaigns tagged Type = MUSIC STORE',
            'allowedAdTypes'    => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes'  => true,
            'chOptions'         => FacebookAllAdsSheet::CH_OPTIONS,
        ]);
    }

    /** B2B page — Meta dataset lensed to B2B / B2C = B2B. */
    public function b2bIndex()
    {
        return $this->renderB2bB2cPage('B2B');
    }

    /** B2C page — Meta dataset lensed to B2B / B2C = B2C. */
    public function b2cIndex()
    {
        return $this->renderB2bB2cPage('B2C');
    }

    /** Any saved B2B / B2C option, including ones added from the sheet. */
    public function b2bB2cOptionIndex(string $option)
    {
        $match = null;
        foreach (FacebookB2bB2cOption::options() as $name) {
            if (FacebookAllAdsSheet::b2bSlug($name) === strtolower($option)) {
                $match = $name;
                break;
            }
        }
        abort_unless($match, 404);

        return $this->renderB2bB2cPage($match);
    }

    private function renderB2bB2cPage(string $tag): \Illuminate\View\View
    {
        return view('facebook-all-ads-sheet', [
            'pageType' => 'all',
            'pageTitle' => $tag,
            'pageSubtitle' => 'Meta campaigns tagged B2B / B2C = '.$tag,
            'allowedAdTypes' => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes' => true,
            'chOptions' => FacebookAllAdsSheet::CH_OPTIONS,
            'b2bFilter' => $tag,
        ]);
    }

    /** Music School page — Meta dataset lensed to ad_type = MUSIC SCHOOL. */
    public function musicSchoolIndex()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'music-school',
            'pageTitle'      => 'Music School',
            'pageSubtitle'      => 'Meta campaigns tagged Type = MUSIC SCHOOL',
            'allowedAdTypes'    => FacebookAllAdsSheet::allAdTypes(),
            'canManageAdTypes'  => true,
            'chOptions'         => FacebookAllAdsSheet::CH_OPTIONS,
        ]);
    }

    /** Carousal-only page — shows GROUP CAROUSAL + PARENT CAROUSAL rows. */
    public function carousalIndex()
    {
        return view('facebook-all-ads-sheet', [
            'pageType'       => 'carousal',
            'pageTitle'      => 'Facebook Carousal Ads Sheet',
            'pageSubtitle'   => 'Rows tagged GROUP CAROUSAL or PARENT CAROUSAL',
            'allowedAdTypes' => self::TYPE_FILTERS['carousal'],
            'chOptions'      => FacebookAllAdsSheet::CH_OPTIONS,
        ]);
    }

    /**
     * Tabulator data feed. Returns `{columns, data}` where columns are derived
     * from the union of keys present in the latest batch (or the requested
     * batch_id), and data is the row payloads.
     */
    public function getData(Request $request)
    {
        $batchId  = $request->query('batch_id');
        $view     = $request->query('view');     // 'merged' | null
        $typeKey  = $request->query('type');     // 'video' | 'carousal' | null
        $typeList = self::TYPE_FILTERS[$typeKey] ?? null;
        // Channel lens — 'FB' | 'Insta' (Facebook / Instagram pages).
        $chFilter = $request->query('ch');
        if (! in_array($chFilter, FacebookAllAdsSheet::CH_OPTIONS, true)) {
            $chFilter = null;
        }
        $b2bFilter = $this->normalizeB2bFilter($request->query('b2b'));

        // Merged view: join the most recent Campaign batch with the most
        // recent Spend batch by `Campaign ID`. Default when no specific batch
        // is asked for, so the user sees one unified table out of the box.
        if ($batchId === null && ($view === 'merged' || $view === null)) {
            $merged = $this->getMergedView($typeList, $chFilter, $b2bFilter, true);
            if ($merged !== null) {
                return response()->json($merged);
            }
            // No data yet — fall through to the empty-payload below.
        }

        $query = FacebookAllAdsSheet::query()->orderBy('row_index');

        if ($typeList) {
            $query->whereIn('ad_type', $typeList);
        }

        if ($chFilter) {
            $query->where('ch', $chFilter);
        }

        if ($batchId) {
            $query->where('import_batch_id', $batchId);
        } else {
            // No batches at all — return an empty payload.
            return response()->json(array_merge([
                'success' => true,
                'columns' => [],
                'data'    => [],
                'batch'   => null,
            ], $this->tcosPayloadMatchingMaster()));
        }

        $rows = $query->get(['id', 'row_index', 'row_data', 'ad_type', 'ch', 'b2b_b2c', 'creator', 'source_filename', 'created_at']);

        // Build column list from the union of keys observed in this batch.
        // Skip any `__*` meta keys (e.g. `__upload_type`) — those are
        // controller-internal and shouldn't render as a column.
        $columns = [];
        foreach ($rows as $r) {
            foreach (array_keys($r->row_data ?? []) as $k) {
                if (str_starts_with($k, '__')) continue;
                if (! isset($columns[$k])) {
                    $columns[$k] = true;
                }
            }
        }
        $columnList = array_map(fn($k) => [
            'title' => $k,
            'field' => $k,
        ], array_keys($columns));

        // Flatten row_data, but hoist `__upload_type` to a top-level
        // `_upload_type` (matches the convention used by `_id`, `_row_index`)
        // and strip every `__*` key from the visible payload.
        $data = $rows->map(function ($r) {
            $rd          = $r->row_data ?? [];
            $uploadType  = $rd['__upload_type'] ?? null;
            $cleanedData = array_filter(
                $rd,
                fn($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $b2b = $this->resolvedB2bB2c($r->b2b_b2c, $cleanedData);
            if ($b2b) {
                $cleanedData = $this->writeB2bIntoRowData($cleanedData, $b2b);
            }
            return array_merge(
                [
                    '_id'          => $r->id,
                    '_row_index'   => $r->row_index,
                    '_upload_type' => $uploadType,
                    '_campaign_id' => $this->findCampaignId($cleanedData),
                    'ad_type'      => $r->ad_type,
                    'ch'           => $r->ch,
                    'b2b_b2c'      => $b2b,
                    'creator'      => $r->creator,
                ],
                $cleanedData
            );
        });
        if ($b2bFilter) {
            $data = $data->filter(fn ($row) => ($row['b2b_b2c'] ?? null) === $b2bFilter)->values();
        }
        $data = collect($this->attachSheetTags($data->all()));

        $meta = FacebookAllAdsSheet::query()
            ->where('import_batch_id', $batchId)
            ->select('source_filename', DB::raw('MIN(created_at) as uploaded_at'), DB::raw('COUNT(*) as row_count'))
            ->groupBy('source_filename')
            ->first();

        // Pluck the batch's upload_type from the first row's row_data.
        $batchUploadType = $rows->first()->row_data['__upload_type'] ?? null;

        return response()->json(array_merge([
            'success' => true,
            'columns' => $columnList,
            'data'    => $data,
            'batch'   => [
                'id'              => $batchId,
                'source_filename' => $meta->source_filename ?? null,
                'upload_type'     => $batchUploadType,
                'uploaded_at'     => $meta->uploaded_at ?? null,
                'row_count'       => $meta ? (int) $meta->row_count : 0,
            ],
        ], $this->tcosPayloadMatchingMaster()));
    }

    /**
     * TCOS for /facebook-ads:
     *   Facebook Ad Spend (CH=FB, Active) / FB Marketplace L30 sales × 100
     * Denominator is Facebook's own uploaded sales (sold_price × qty), same
     * window as /facebook-marketplace, not Shopify store sales.
     *
     * @return array{
     *   facebook_sales: float,
     *   facebook_ad_spend: float,
     *   tcos_percent: float
     * }
     */
    private function tcosPayloadMatchingMaster(): array
    {
        $sales = 0.0;
        $adSpend = 0.0;
        try {
            $range = FacebookMarketplaceController::l30PacificRange();
            $live = FacebookMarketplaceController::computeSalesMetricsForPacificRange(
                $range['start'],
                $range['end']
            );
            $sales = (float) ($live['total_sales'] ?? 0);
        } catch (\Throwable $e) {
            Log::warning('facebook-ads TCOS FB Marketplace sales lookup failed: ' . $e->getMessage());
        }
        try {
            $adSpend = (float) (app(ShopifyAdsMasterController::class)->getFacebookChannelSpend()['spend'] ?? 0);
        } catch (\Throwable $e) {
            Log::warning('facebook-ads TCOS spend lookup failed: ' . $e->getMessage());
        }

        $tcos = $sales > 0 ? ($adSpend / $sales) * 100 : ($adSpend > 0 ? 100.0 : 0.0);

        return [
            'facebook_sales' => round($sales, 2),
            'facebook_ad_spend' => round($adSpend, 2),
            'tcos_percent' => round($tcos, 1),
        ];
    }

    /**
     * Amazon-style audit page for Facebook campaigns (Fixed? + details, red/green 30-day dot + history).
     */
    public function auditPage()
    {
        return view('facebook-ads-audit');
    }

    /**
     * One row per Facebook campaign (from the merged view) with Cvr / CPC, its audit history and
     * dot status. Sorted oldest-audited (or never audited) first — same shape as /amazon-ads/audit.
     */
    public function auditPageData(): \Illuminate\Http\JsonResponse
    {
        $merged = $this->getMergedView(null, null);
        $rows = $merged['data'] ?? [];

        $histByCid = \App\Models\FacebookAdsAuditHistory::orderBy('created_at')
            ->get()
            ->groupBy(fn ($h) => (string) $h->campaign_id);

        $now = \Illuminate\Support\Carbon::now();
        $greenDays = 30;
        $data = [];
        $seen = [];
        foreach ($rows as $r) {
            $cid = trim((string) ($r['CAMPAIGN ID'] ?? ''));
            if ($cid === '' || isset($seen[$cid])) {
                continue;
            }
            $seen[$cid] = true;

            $clk = $this->parseNumeric($r['CLK'] ?? null);
            $spend = $this->parseNumeric($r['SPEND'] ?? null);
            $sold = $this->parseNumeric($r['SOLD'] ?? null);
            $impr = $this->parseNumeric($r['IMPR'] ?? null);
            $sales = $this->parseNumeric($r['SALES'] ?? null);
            $cvr = ($clk !== null && $clk > 0 && $sold !== null) ? round(($sold / $clk) * 100, 2) : null;
            $cpc = ($clk !== null && $clk > 0 && $spend !== null) ? round($spend / $clk, 2) : null;
            $ctr = ($impr !== null && $impr > 0 && $clk !== null) ? round(($clk / $impr) * 100, 2) : null;
            // ACOS = spend / sales * 100 (spend without sales = 100%, no spend = 0%).
            if ($spend === null) {
                $acos = null;
            } elseif ($spend <= 0) {
                $acos = 0.0;
            } elseif ($sales === null || $sales <= 0) {
                $acos = 100.0;
            } else {
                $acos = round(($spend / $sales) * 100, 2);
            }

            $link = trim((string) ($r['Link'] ?? ''));
            if ($link === '') {
                $link = route('facebook.all.ads.sheet');
            }

            $hist = $histByCid->get($cid, collect());
            $historyArr = [];
            foreach ($hist as $h) {
                $historyArr[] = [
                    'fixed' => (bool) $h->fixed,
                    'details' => (string) $h->details,
                    'created_at' => optional($h->created_at)->format('Y-m-d H:i'),
                ];
            }
            $latest = $hist->last();
            $latestAt = $latest && $latest->created_at ? $latest->created_at : null;
            $isGreen = $latestAt !== null && $latestAt->gt($now->copy()->subDays($greenDays));

            $data[] = [
                'campaign_id' => $cid,
                'campaign_name' => (string) ($r['Campaign name'] ?? ''),
                'cvr' => $cvr,
                'ctr' => $ctr,
                'acos' => $acos,
                'cpc' => $cpc,
                'link' => $link,
                'dot' => $isGreen ? 'green' : 'red',
                'latest_audit_at' => $latestAt ? $latestAt->format('Y-m-d H:i') : null,
                'latest_audit_ts' => $latestAt ? $latestAt->getTimestamp() : 0,
                'history' => $historyArr,
            ];
        }

        usort($data, fn ($a, $b) => $a['latest_audit_ts'] <=> $b['latest_audit_ts']);

        return response()->json(['data' => $data]);
    }

    /**
     * Record an audit submission for a Facebook campaign (both fields mandatory).
     */
    public function auditPageSave(Request $request): \Illuminate\Http\JsonResponse
    {
        $validated = $request->validate([
            'campaign_id' => ['required', 'string', 'max:255'],
            'campaign_name' => ['nullable', 'string', 'max:255'],
            'fixed' => ['required', 'boolean'],
            'details' => ['required', 'string'],
        ]);

        \App\Models\FacebookAdsAuditHistory::create([
            'campaign_id' => $validated['campaign_id'],
            'campaign_name' => $validated['campaign_name'] ?? null,
            'fixed' => (bool) $validated['fixed'],
            'details' => $validated['details'],
            'user_id' => auth()->id(),
            'created_at' => \Illuminate\Support\Carbon::now(),
        ]);

        $hist = \App\Models\FacebookAdsAuditHistory::where('campaign_id', $validated['campaign_id'])
            ->orderBy('created_at')->get();
        $historyArr = $hist->map(fn ($h) => [
            'fixed' => (bool) $h->fixed,
            'details' => (string) $h->details,
            'created_at' => optional($h->created_at)->format('Y-m-d H:i'),
        ])->all();
        $latest = $hist->last();
        $latestAt = $latest && $latest->created_at ? $latest->created_at : null;
        $isGreen = $latestAt !== null && $latestAt->gt(\Illuminate\Support\Carbon::now()->subDays(30));

        return response()->json([
            'ok' => true,
            'dot' => $isGreen ? 'green' : 'red',
            'latest_audit_at' => $latestAt ? $latestAt->format('Y-m-d H:i') : null,
            'history' => $historyArr,
        ]);
    }

    /**
     * Build a merged row set: latest Campaign upload joined with latest
     * Spend upload by `Campaign ID`. Returns an associative array shaped
     * like {success, columns, data, batch} ready to JSON-encode, or null
     * when there are no batches yet.
     *
     * Type filtering (`$typeList` from /facebook-{video|carousal}-… pages)
     * is applied to the merged set just like it is to individual batches.
     */
    public function getMergedView(?array $typeList, ?string $chFilter = null, ?string $b2bFilter = null, bool $withUnattributed = false): ?array
    {
        $latestByType = $this->latestBatchPerType();
        // API-only mode: Spend / Impr / Clk / Status come from the Meta API and
        // Sales / Orders / Sessions from Shopify (overlays below). The old Spend /
        // Sales uploads are no longer read, so a failed API call leaves the cell
        // blank instead of showing a stale uploaded number. (The rows are kept in
        // the table because they carry Ad Type / CH / B2B-B2C tags.)
        if (self::API_ONLY) {
            unset($latestByType['spend'], $latestByType['sales']);
        }
        if (empty($latestByType)) {
            return null;
        }

        $batchIds = array_values($latestByType);
        $rowsQ = FacebookAllAdsSheet::query()
            ->whereIn('import_batch_id', $batchIds)
            ->orderBy('id');
        if ($typeList) {
            $rowsQ->whereIn('ad_type', $typeList);
        }
        $rows = $rowsQ->get(['id', 'row_index', 'row_data', 'ad_type', 'ch', 'b2b_b2c', 'creator', 'import_batch_id']);

        // Build a `lowercase Campaign name → Campaign ID` lookup from the
        // Campaign batch. Used as a fallback for Spend / Sales rows whose
        // sheets don't carry a Campaign ID column — they still join cleanly
        // as long as the Campaign name matches a known campaign.
        $nameToCid = $this->buildNameToCidLookup($latestByType['campaign'] ?? null);
        $cidsByLength = $this->buildCampaignIdsByLength($latestByType['campaign'] ?? null);

        // We do an INNER JOIN: only show campaigns that appear in BOTH
        // the latest Campaign sheet AND the latest Spend sheet. Campaigns
        // present in only one of the two are dropped from the merged view
        // (they're still visible by selecting their batch directly).
        $merged          = [];   // campaign_id => merged row payload
        $presence        = [];   // campaign_id => set of upload_types it appears in
        $rowsWithoutCid  = 0;    // diagnostic: rows skipped for missing both id + name match

        foreach ($rows as $r) {
            $rd          = $r->row_data ?? [];
            $uploadType  = $rd['__upload_type'] ?? null;
            $cleanedData = array_filter(
                $rd,
                fn($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $cid = $this->findCampaignId($cleanedData);

            // Spend / Sales exports opened in Excel often carry the id as
            // "1.2025517862028E+17" — map it back to the real Campaign id.
            if ($cid !== null && $cid !== '' && $cidsByLength) {
                $nm  = $cleanedData['Campaign name'] ?? null;
                $cid = $this->resolveRoundedCid($cid, $cidsByLength, $nameToCid, is_string($nm) ? $nm : null);
                // Shopify's "Marketing campaign" is often the campaign NAME (the
                // utm_campaign), not its id — join those on the Campaign list's name.
                if (! ctype_digit($cid) && isset($nameToCid[mb_strtolower(trim($cid))])) {
                    $cid = $nameToCid[mb_strtolower(trim($cid))];
                }
            }

            // Fallback: if the row has no Campaign ID but does have a
            // Campaign name that matches a row in the Campaign batch, use
            // that batch's id as the merge key.
            if (($cid === null || $cid === '') && $nameToCid) {
                $name = $cleanedData['Campaign name'] ?? null;
                if (is_string($name) && trim($name) !== '') {
                    $cid = $nameToCid[mb_strtolower(trim($name))] ?? null;
                }
            }

            if ($cid === null || $cid === '') {
                $rowsWithoutCid++;
                continue; // can't match without either id or known name
            }

            $presence[$cid][$uploadType ?? '_unknown'] = true;

            $resolvedB2b = $this->resolvedB2bB2c($r->b2b_b2c, $cleanedData);
            if (! isset($merged[$cid])) {
                $merged[$cid] = [
                    '_id'          => $r->id,
                    '_row_index'   => $r->row_index,
                    '_upload_type' => $uploadType,
                    '_campaign_id' => $cid,
                    'ad_type'      => $r->ad_type,
                    'ch'           => $r->ch,
                    'b2b_b2c'      => $resolvedB2b,
                    'creator'      => $r->creator,
                ];
            } elseif (($merged[$cid]['b2b_b2c'] ?? '') === '' && $resolvedB2b) {
                $merged[$cid]['b2b_b2c'] = $resolvedB2b;
            }

            // Don't let later rows overwrite a previously-filled cell with
            // an empty value (so blanks in Spend don't wipe Campaign data).
            foreach ($cleanedData as $k => $v) {
                // The new Shopify sales export also carries Impressions;
                // Meta's Spend sheet is the source of truth for that metric.
                if ($uploadType === 'sales' && $k === 'Impressions') {
                    continue;
                }
                $existing       = $merged[$cid][$k] ?? null;
                $emptyExisting  = $existing === null || $existing === '';
                $emptyIncoming  = $v === null || (is_string($v) && trim($v) === '');
                if ($emptyExisting && ! $emptyIncoming) {
                    $merged[$cid][$k] = $v;
                }
            }

            // Prefer the campaign-batch row as the persistence target for
            // ad_type edits, since the Campaign list is the canonical row.
            if ($uploadType === 'campaign') {
                $merged[$cid]['_id']     = $r->id;
                $merged[$cid]['ad_type'] = $r->ad_type;
                $merged[$cid]['ch']      = $r->ch;
                $merged[$cid]['creator'] = $r->creator;
                // A saved tag on the campaign row wins. A blank campaign
                // row must not wipe a tag already read from spend/sales
                // or from the campaign name.
                if ($r->b2b_b2c) {
                    $merged[$cid]['b2b_b2c'] = $r->b2b_b2c;
                } elseif (($merged[$cid]['b2b_b2c'] ?? '') === '' && $resolvedB2b) {
                    $merged[$cid]['b2b_b2c'] = $resolvedB2b;
                }
            }
        }

        // LEFT JOIN with the Campaign batch as the canonical base.
        // We want the user to always see EVERY campaign from their Campaign
        // list (e.g. all 326 rows) with Spend/Sales metrics filled in where
        // matched, instead of dropping rows just because a metric is
        // missing. Falls back to Spend, then Sales, when Campaign hasn't
        // been uploaded yet — whichever type exists becomes the base.
        $availableTypes = array_keys($latestByType);
        $baseType = null;
        foreach (['campaign', 'spend', 'sales'] as $t) {
            if (isset($latestByType[$t])) { $baseType = $t; break; }
        }

        $unmatchedFromOtherSheets = 0; // diag: cids that exist in spend/sales but not in the base
        if ($baseType !== null) {
            // Campaigns that have real sales but are missing from the Campaign
            // list (e.g. paused / deleted since the export) would silently lose
            // those sales. Keep them as extra rows, and fold in their Spend row
            // (whose id Excel rounded to 1.2025496798117E+17) by id prefix.
            $orphans = [];
            if ($baseType === 'campaign') {
                foreach ($merged as $cid => $row) {
                    if (! empty($presence[$cid][$baseType])) continue;
                    if (! ctype_digit((string) $cid) || strlen((string) $cid) < 16) continue;
                    $sales  = $this->parseNumeric($row['Total sales (last non-direct click)'] ?? ($row['Sales'] ?? null)) ?? 0;
                    $orders = $this->parseNumeric($row['Orders (last non-direct click)'] ?? ($row['Orders'] ?? null)) ?? 0;
                    if ($sales > 0 || $orders > 0) {
                        $orphans[(string) $cid] = true;
                    }
                }
                if ($orphans) {
                    foreach ($merged as $cid => $row) {
                        if (isset($orphans[(string) $cid]) || ! empty($presence[$cid][$baseType])) continue;
                        if (! preg_match('/^(\d+)(?:\.(\d+))?e\+?(\d+)$/i', trim((string) $cid), $m)) continue;
                        $length = (int) $m[3] + strlen($m[1]);
                        $prefix = rtrim($m[1] . ($m[2] ?? ''), '0');
                        if ($prefix === '') continue;
                        $hits = array_values(array_filter(
                            array_keys($orphans),
                            fn($o) => strlen($o) === $length && str_starts_with($o, $prefix)
                        ));
                        if (count($hits) !== 1) continue;
                        $target = $hits[0];
                        foreach ($row as $k => $v) {
                            if (str_starts_with((string) $k, '_') || $k === 'ad_type' || $k === 'ch' || $k === 'b2b_b2c' || $k === 'creator') continue;
                            $existing = $merged[$target][$k] ?? null;
                            if (($existing === null || $existing === '') && $v !== null && $v !== '') {
                                $merged[$target][$k] = $v;
                            }
                        }
                        if (empty($merged[$target]['b2b_b2c']) && ! empty($row['b2b_b2c'])) {
                            $merged[$target]['b2b_b2c'] = $row['b2b_b2c'];
                        }
                        unset($merged[$cid]);
                    }
                    foreach (array_keys($orphans) as $o) {
                        if (! isset($merged[$o]['Campaign name']) || trim((string) $merged[$o]['Campaign name']) === '') {
                            $merged[$o]['Campaign name'] = 'Campaign ' . $o . ' (not in Campaign list)';
                        }
                    }
                }
            }
            foreach ($merged as $cid => $_) {
                if (isset($orphans[(string) $cid])) continue;
                if (empty($presence[$cid][$baseType])) {
                    unset($merged[$cid]);
                    $unmatchedFromOtherSheets++;
                }
            }
        }
        $unmatched = $unmatchedFromOtherSheets;

        // Live Shopify overlay (ShopifyQL, last 30 days, cached 15 min):
        // SALES / SOLD / Sessions come straight from Shopify per campaign id
        // (summed over Meta channels), so Acos / CVR / CPS / Sbgt below all
        // calculate from live numbers. A campaign Shopify has no row for has
        // really sold nothing → 0. If Shopify can't be reached ($liveShopify
        // is null) the uploaded Shopify export values are kept as a fallback.
        $liveShopify = $this->liveShopifyCampaignStats(30);
        if ($liveShopify !== null) {
            foreach ($merged as $cid => &$mRow) {
                $key = (string) ($mRow['_campaign_id'] ?? $cid);
                if (! preg_match('/^\d{6,}$/', $key)) {
                    continue; // unresolved / non-id rows keep their uploaded values
                }
                $ls = $liveShopify[$key] ?? ['sales' => 0.0, 'orders' => 0, 'sessions' => 0];
                $mRow['Total sales (last non-direct click)']  = (string) round($ls['sales'], 2);
                $mRow['Orders (last non-direct click)']       = (string) $ls['orders'];
                $mRow['Sessions']                             = (string) $ls['sessions'];
                // Dedicated "Shopify Sales" / "Shopify Sold" columns: live Shopify only
                // (no uploaded-file fallback), so they stay blank when Shopify is down.
                $mRow['Shopify live sales']                   = '$' . number_format((float) $ls['sales'], 2);
                $mRow['Shopify live sold']                    = (string) $ls['orders'];
            }
            unset($mRow);
        }

        // Live Meta overlay (synced Meta Marketing API data: meta_campaigns +
        // meta_insights_daily). SPEND / IMPR / CLK / Status come from the API
        // for the latest 30 synced days — the same window Shopify is read for
        // above — so the Meta Spend upload is only a fallback. Campaigns
        // Meta has no synced row for, non-USD ad accounts, or a stale / empty
        // sync all keep the uploaded values.
        $liveMeta = $this->liveMetaCampaignStats(
            array_values(array_filter(array_map(
                fn ($r) => (string) ($r['_campaign_id'] ?? ''),
                $merged
            ), fn ($c) => preg_match('/^\d{6,}$/', $c) === 1))
        );
        if ($liveMeta !== null) {
            foreach ($merged as $cid => &$mRow) {
                $lm = $liveMeta[(string) ($mRow['_campaign_id'] ?? $cid)] ?? null;
                if ($lm === null) {
                    continue;
                }
                $mRow['Amount spent (USD)'] = (string) round($lm['spend'], 2);
                $mRow['Impressions']        = (string) $lm['impr'];
                $mRow['Clicks (all)']       = (string) $lm['clk'];
                if ($lm['status'] !== null) {
                    $mRow['Campaign delivery'] = $lm['status'];
                }
            }
            unset($mRow);
        }

        // Live Meta DAILY BUDGET per campaign — exactly what Ads Manager shows. The
        // Sbgt column is only a rule-based recommendation (it moves whenever spend /
        // sales / lifetime ACOS move) while the budget on Meta changes only when it is
        // pushed or edited in Ads Manager, so the two drift apart. Showing the real
        // budget next to Sbgt (highlighted when they differ) keeps that visible.
        $liveBudgets = $this->liveMetaDailyBudgets(
            array_values(array_filter(array_map(
                fn ($r) => (string) ($r['_campaign_id'] ?? ''),
                $merged
            ), fn ($c) => preg_match('/^\d{6,}$/', $c) === 1))
        );
        foreach ($merged as $cid => &$mRow) {
            $key = (string) ($mRow['_campaign_id'] ?? $cid);
            if (array_key_exists($key, $liveBudgets) && $liveBudgets[$key] !== null) {
                $mRow['Meta daily budget'] = (string) $liveBudgets[$key];
            }
        }
        unset($mRow);

        // Project each merged row to the curated MERGED_COLUMNS set in two
        // passes: pass 1 resolves columns with `sources`, pass 2 computes
        // columns with `formula = [num, den, decimals]` using the values
        // resolved in pass 1.
        // Lifetime (all-time) spend / sales per campaign. Loaded up front because the
        // Sbgt rule below bands on LIFETIME ACOS, and the Lifetime columns reuse it.
        $lifetime = [];
        if (Schema::hasTable('facebook_campaign_lifetime_stats')) {
            $ltCids = [];
            foreach ($merged as $mRow) {
                $c = (string) ($mRow['_campaign_id'] ?? '');
                if (preg_match('/^\d{6,}$/', $c)) {
                    $ltCids[] = $c;
                }
            }
            foreach (array_chunk(array_values(array_unique($ltCids)), 1000) as $chunk) {
                foreach (DB::table('facebook_campaign_lifetime_stats')
                    ->whereIn('campaign_id', $chunk)
                    ->get(['campaign_id', 'spend', 'sales', 'sold', 'impr', 'clk']) as $lt) {
                    $lifetime[(string) $lt->campaign_id] = $lt;
                }
            }
        }

        $projected = [];
        foreach ($merged as $cid => $row) {
            $clean = [
                '_id'          => $row['_id'],
                '_row_index'   => $row['_row_index'],
                '_upload_type' => $row['_upload_type'],
                '_campaign_id' => $row['_campaign_id'],
                'ad_type'      => $row['ad_type'],
                'ch'           => $row['ch'] ?? null,
                'b2b_b2c'      => $row['b2b_b2c'] ?? null,
                'creator'      => $row['creator'] ?? null,
            ];
            // Pass 1 — sources
            foreach (self::MERGED_COLUMNS as $col) {
                if (! isset($col['sources'])) continue;
                $value = null;
                foreach ($col['sources'] as $src) {
                    if (array_key_exists($src, $row) && $row[$src] !== null && $row[$src] !== '') {
                        $value = $row[$src];
                        break;
                    }
                }
                $clean[$col['title']] = $value;
            }
            // Pass 2 — formula columns (need pass-1 values)
            foreach (self::MERGED_COLUMNS as $col) {
                if (! isset($col['formula'])) continue;
                $numCol   = $col['formula'][0];
                $denCol   = $col['formula'][1];
                $decimals = $col['formula'][2] ?? 2;
                $mode     = $col['formula'][3] ?? null;
                $num      = $clean[$numCol] ?? null;
                $den      = $clean[$denCol] ?? null;
                if ($mode === 'acos') {
                    $clean[$col['title']] = $this->acosPct($num, $den, $decimals);
                } elseif ($mode === 'cps') {
                    $clean[$col['title']] = $this->cpsValue($num, $den, $decimals);
                } else {
                    $clean[$col['title']] = $this->divPct($num, $den, $decimals);
                }
            }
            // Pass 2b — `rule` columns. Run before formatters so the rule
            // sees raw numeric SPEND / SALES rather than "$1,234" strings.
            foreach (self::MERGED_COLUMNS as $col) {
                if (! isset($col['rule'])) continue;
                if ($col['rule'] === 'acos_budget') {
                    // Bands on LIFETIME ACOS (all-time spend ÷ all-time sales). The
                    // Spend condition still reads the L30 spend. Campaigns with no
                    // lifetime row yet fall back to L30 ACOS (`_sbgt_basis` says which).
                    $lt = $lifetime[(string) ($clean['_campaign_id'] ?? '')] ?? null;
                    $match = $this->acosBudgetMatch(
                        $clean['SPEND'] ?? null,
                        $clean['SALES'] ?? null,
                        $lt ? $lt->spend : null,
                        $lt ? $lt->sales : null
                    );
                    $clean['_sbgt_basis'] = $lt ? 'lifetime' : 'l30';
                    $clean[$col['title']] = $match['sbgt'];
                    // Hidden field — the JS Sbgt/Acos formatter paints
                    // the cell background with this colour so users
                    // can scan the recommendation strength at a glance.
                    $clean['_sbgt_color'] = $match['color'];
                    // Sbgt 0 on a matched band pauses the campaign on Meta
                    // (automatically when the sheet loads, and again on Push)
                    // and flags the Audit cell.
                    $clean['_pause'] = ! empty($match['pause']);
                }
            }
            // Pass 3 — apply `formatter` to source-based columns.
            foreach (self::MERGED_COLUMNS as $col) {
                if (empty($col['formatter'])) continue;
                $clean[$col['title']] = $this->applyFormatter(
                    $clean[$col['title']] ?? null,
                    $col['formatter']
                );
            }
            $projected[] = $clean;
        }

        // Pass 4 — attach the latest audit for each campaign id so the
        // Audit / History columns can render from $row._audit_*. One
        // grouped query keeps this O(1) regardless of row count.
        $cids = collect($projected)
            ->pluck('CAMPAIGN ID')
            ->filter(fn($v) => is_string($v) && $v !== '')
            ->unique()
            ->values()
            ->all();
        $latestAudits = $this->latestAuditsFor($cids);
        foreach ($projected as &$row) {
            $cid = $row['CAMPAIGN ID'] ?? '';
            $a   = $latestAudits[$cid] ?? null;
            $row['_audit_score']    = $a['score_pct']      ?? null;
            $row['_audit_at']       = $a['audited_at']     ?? null;
            $row['_audit_by']       = $a['audited_by_name'] ?? null;
            $row['_audit_comments'] = $a['comments']       ?? null;
        }
        unset($row);

        // Pass 4b — lifetime (all-time) totals per campaign for the
        // "Lifetime Acos" / "Lifetime Sales" columns. Raw numbers go on hidden
        // `_lt_spend` / `_lt_sales` fields so the page can total the visible rows
        // for its Lifetime badges. Campaigns Meta has no lifetime row for stay blank.
        // ($lifetime was loaded before the projection — the Sbgt rule bands on it too.)
        foreach ($projected as &$row) {
            $lt = $lifetime[(string) ($row['CAMPAIGN ID'] ?? '')] ?? null;
            $row['_lt_spend']       = $lt ? (float) $lt->spend : null;
            $row['_lt_sales']       = $lt ? (float) $lt->sales : null;
            $row['Lifetime Spend']  = $lt ? '$' . number_format((float) $lt->spend, 0) : null;
            $row['Lifetime Sales']  = $lt ? '$' . number_format((float) $lt->sales, 0) : null;
            $row['Lifetime Acos']   = $lt ? $this->acosPct($lt->spend, $lt->sales, 0) : null;
            // Lifetime CTR = lifetime clicks ÷ lifetime impressions (1 dp, like the CTR column).
            $row['_lt_impr']        = $lt ? (int) $lt->impr : null;
            $row['_lt_clk']         = $lt ? (int) $lt->clk : null;
            $row['Lifetime CTR']    = $lt ? ($this->divPct($lt->clk, $lt->impr, 1) ?? '0.0%') : null;
            // LT Sold = lifetime Meta purchases (orders attributed to the ads);
            // LT CVR = lifetime purchases ÷ lifetime clicks (1 dp, same as the CVR column).
            $row['_lt_sold']        = $lt ? (int) $lt->sold : null;
            $row['LT Sold']         = $lt ? number_format((int) $lt->sold) : null;
            $row['LT CVR']          = $lt ? ($this->divPct($lt->sold, $lt->clk, 1) ?? '0.0%') : null;
            // LT CPS = lifetime spend ÷ lifetime purchases (whole dollars, like the CPS column);
            // blank when there are no lifetime purchases to divide by.
            $row['LT CPS']          = $lt ? $this->cpsValue($lt->spend, $lt->sold, 0) : null;

            // Sbgt (rule) vs the budget really set on Meta. Only ACTIVE campaigns count: a
            // paused / archived campaign spends nothing, and its parked $1 budget is on
            // purpose (Auto Push must never "fix" it, or re-enabling it in Ads Manager
            // would suddenly spend the full Sbgt). Pause rows are excluded too — for them
            // the status is what matters, not the budget.
            $sbgtNow = isset($row['Sbgt']) ? (float) $row['Sbgt'] : null;
            $metaNow = $this->parseNumeric($row['Meta Bgt'] ?? null);
            $row['_bgt_diff'] = empty($row['_unattributed'])
                && strtolower(trim((string) ($row['Status'] ?? ''))) === 'active'
                && empty($row['_pause'])
                && $sbgtNow !== null && $sbgtNow > 0
                && $metaNow !== null
                && abs($metaNow - $sbgtNow) >= 0.01;
        }
        unset($row);

        // Pass 4c — GPFT$ / GPFT% / LMP from the Shopify B2C analytics page
        // (/shopify-b2c-pricing), matched by the Shopify parent the campaign name
        // starts with. Campaigns whose name doesn't start with a parent stay blank.
        $shopifyParents = $this->shopifyParentMetrics();
        foreach ($projected as &$row) {
            $m = $shopifyParents === [] ? null
                : $this->matchShopifyParent((string) ($row['Campaign name'] ?? ''), $shopifyParents);
            $row['_shopify_parent'] = $m['parent'] ?? null;
            $row['Price'] = $m && $m['price'] !== null ? '$' . number_format($m['price'], 2) : null;
            $row['GPFT$'] = $m && $m['gpft_usd'] !== null ? '$' . number_format($m['gpft_usd'], 2) : null;
            $row['GPFT%'] = $m && $m['gpft_pct'] !== null ? number_format($m['gpft_pct'], 1) . '%' : null;
            $row['LMP']   = $m && $m['lmp'] !== null ? '$' . number_format($m['lmp'], 2) : null;
        }
        unset($row);

        // Pass 5 — write today's per-campaign metric snapshot so the
        // badge trend chart has a real history to query later. Same
        // pass runs every time the merged view is computed (every
        // page load, every upload), with `updateOrInsert` keyed on
        // (campaign_id, snapshot_date) so we always store the most
        // recent value of the day. Cheap because $projected is a
        // small in-memory array and the unique key catches dupes.
        try {
            $this->snapshotMergedView($projected);
        } catch (\Throwable $e) {
            // Snapshot writes must never break the page render —
            // log and continue.
            \Log::warning('FAAS snapshot failed: ' . $e->getMessage());
        }

        // Channel lens — keep only campaigns tagged with the requested CH
        // (FB / Insta). Applied after the snapshot pass so the daily
        // history still records every campaign regardless of the lens.
        if ($chFilter) {
            $projected = array_values(array_filter(
                $projected,
                fn($r) => ($r['ch'] ?? null) === $chFilter
            ));
        }
        if ($b2bFilter) {
            $projected = array_values(array_filter(
                $projected,
                fn ($r) => ($r['b2b_b2c'] ?? null) === $b2bFilter
            ));
        }

        // Shopify's Meta sales that no sheet campaign owns (no / unknown campaign tag),
        // as one pink row so the sheet's Shopify totals reconcile with Shopify. Only on
        // the full, unfiltered sheet — a type / CH / B2B lens shows a subset of campaigns,
        // so "not on the sheet" would be wrong there. Added after the snapshot pass so
        // it never becomes a campaign snapshot.
        if ($withUnattributed && ! $typeList && ! $chFilter && ! $b2bFilter && $liveShopify !== null) {
            $sheetIds = [];
            foreach ($projected as $pr) {
                $sheetIds[(string) ($pr['_campaign_id'] ?? '')] = true;
            }
            $unattributedRow = $this->unattributedShopifyRow($sheetIds);
            if ($unattributedRow !== null) {
                $projected[] = $unattributedRow;
            }
        }

        $columnList = array_map(
            fn($c) => ['title' => $c['title'], 'field' => $c['title']],
            self::MERGED_COLUMNS
        );

        $joinLabel = $baseType
            ? ucfirst($baseType) . ' (base) ← ' . implode(' + ', array_map(
                'ucfirst',
                array_values(array_diff($availableTypes, [$baseType]))
            ))
            : implode(' + ', array_map('ucfirst', $availableTypes));
        $projected = $this->attachSheetTags($projected);

        return array_merge([
            'success' => true,
            'budget_push_on' => self::budgetPushIsOn(),
            'columns' => $columnList,
            'data'    => $projected,
            'batch'   => [
                'id'              => '__merged__',
                'source_filename' => "Merged · {$joinLabel}",
                'upload_type'     => 'merged',
                'uploaded_at'     => null,
                'row_count'       => count($projected),
                'unmatched'       => $unmatched, // cids in spend/sales NOT in the base
                'rows_without_id' => $rowsWithoutCid,
                'sources'         => $latestByType,
                'base_type'       => $baseType,
            ],
        ], $this->tcosPayloadMatchingMaster());
    }

    /**
     * Live Shopify numbers per Meta campaign id, summed over every Meta
     * channel / traffic type (ShopifyQL labels both Meta Ads and Facebook
     * as "facebook"/"instagram", so the per-channel split isn't available).
     *
     * @return array<string, array{sales: float, orders: int, sessions: int}>|null
     *         null when Shopify can't be reached (caller leaves cells blank).
     */
    public function liveShopifyCampaignStats(int $days = 30): ?array
    {
        try {
            $res = app(ShopifyMarketingReportService::class)->campaignPerformance($days, 'meta');
        } catch (\Throwable $e) {
            Log::warning('FAAS live Shopify stats failed: ' . $e->getMessage());
            return null;
        }
        if (empty($res['success'])) {
            return null;
        }

        $out = [];
        foreach ($res['rows'] as $r) {
            $cid = trim((string) ($r['marketing_campaign'] ?? ''));
            if (! preg_match('/^\d{6,}$/', $cid)) {
                continue;
            }
            $out[$cid] ??= ['sales' => 0.0, 'orders' => 0, 'sessions' => 0];
            $out[$cid]['sales']    += (float) ($r['total_sales'] ?? 0);
            $out[$cid]['orders']   += (int) ($r['orders'] ?? 0);
            $out[$cid]['sessions'] += (int) ($r['sessions'] ?? 0);
        }

        return $out;
    }

    /**
     * One synthetic row with the Shopify Meta sales / orders / sessions that belong to
     * no campaign on the sheet: orders with a blank campaign tag, a non-id tag, or an
     * id the sheet doesn't list. Only the Shopify columns + Sessions are filled — never
     * SALES / SOLD / SPEND, so the toolbar totals and every ratio are untouched.
     * The page paints it light pink (`_unattributed`).
     *
     * @param  array<string, true>  $sheetIds  campaign ids on the sheet
     */
    private function unattributedShopifyRow(array $sheetIds): ?array
    {
        try {
            $res = app(ShopifyMarketingReportService::class)->campaignPerformance(30, 'meta');
        } catch (\Throwable $e) {
            Log::warning('FAAS unattributed Shopify row failed: ' . $e->getMessage());
            return null;
        }
        if (empty($res['success'])) {
            return null;
        }

        $sales = 0.0;
        $orders = 0;
        $sessions = 0;
        foreach ($res['rows'] as $r) {
            $cid = trim((string) ($r['marketing_campaign'] ?? ''));
            if ($cid !== '' && isset($sheetIds[$cid]) && preg_match('/^\d{6,}$/', $cid)) {
                continue; // already shown on its own campaign row
            }
            $sales    += (float) ($r['total_sales'] ?? 0);
            $orders   += (int) ($r['orders'] ?? 0);
            $sessions += (int) ($r['sessions'] ?? 0);
        }
        if ($orders === 0 && $sales <= 0 && $sessions === 0) {
            return null;
        }

        $row = [
            '_id'          => null,
            '_row_index'   => null,
            '_upload_type' => 'unattributed',
            '_campaign_id' => '',
            '_unattributed' => true,
            'ad_type'      => null,
            'ch'           => null,
            'b2b_b2c'      => null,
            'creator'      => null,
            'tags'         => [],
        ];
        foreach (self::MERGED_COLUMNS as $col) {
            $row[$col['title']] = null;
        }
        $row['Campaign name'] = 'Unattributed Meta orders (no campaign tag)';
        $row['Sessions']      = (string) $sessions;
        $row['Shopify Sales'] = '$' . number_format($sales, 2);
        $row['Shopify Sold']  = (string) $orders;

        return $row;
    }

    /**
     * Internal meta_ad_accounts.id of the single ad account this sheet reads
     * from (config services.meta.sheet_ad_account_id, default "5 CORE USA").
     *
     * Returns null when filtering is disabled (empty config) so every account is
     * used; returns [] when the account is configured but not synced yet, which
     * matches nothing (the sheet then keeps its uploaded values).
     *
     * @return list<int>|null
     */
    private function sheetAdAccountIds(): ?array
    {
        $acct = trim((string) config('services.meta.sheet_ad_account_id'));
        if ($acct === '') {
            return null;
        }
        if (! str_starts_with($acct, 'act_')) {
            $acct = 'act_' . $acct;
        }
        if (! Schema::hasTable('meta_ad_accounts')) {
            return [];
        }

        return DB::table('meta_ad_accounts')->where('meta_id', $acct)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * Per-campaign spend / impressions / clicks / delivery status from the
     * synced Meta API tables, for the latest 30 synced days.
     *
     * Returns null (caller keeps the uploaded values) when the tables are
     * missing, there is no insight data, or the newest synced day is more
     * than 3 days old. Only the sheet's ad account is read (see
     * {@see sheetAdAccountIds()}); non-USD accounts are left out because
     * the sheet's SPEND column is USD.
     *
     * @param  list<string>  $cids  Meta campaign ids on the sheet
     * @return array<string, array{spend: float, impr: int, clk: int, status: ?string}>|null
     */
    public function liveMetaCampaignStats(array $cids, int $days = 30): ?array
    {
        try {
            if (! $cids
                || ! Schema::hasTable('meta_campaigns')
                || ! Schema::hasTable('meta_insights_daily')) {
                return null;
            }

            $latest = DB::table('meta_insights_daily')->where('entity_type', 'campaign')->max('date_start');
            if (! $latest || now()->diffInDays(\Carbon\Carbon::parse($latest), true) > 3) {
                return null;
            }
            $from = \Carbon\Carbon::parse($latest)->subDays($days - 1)->toDateString();

            $accountIds = $this->sheetAdAccountIds();
            $camps = DB::table('meta_campaigns as c')
                ->leftJoin('meta_ad_accounts as a', 'a.id', '=', 'c.ad_account_id')
                ->whereIn('c.meta_id', $cids)
                ->when($accountIds !== null, fn ($q) => $q->whereIn('c.ad_account_id', $accountIds ?: [0]))
                ->get(['c.id', 'c.meta_id', 'c.effective_status', 'c.status', 'c.synced_at', 'a.currency']);

            $internal = [];
            foreach ($camps as $c) {
                if ($c->currency !== null && strtoupper((string) $c->currency) !== 'USD') {
                    continue;
                }
                $internal[(int) $c->id] = $c;
            }
            if (! $internal) {
                return null;
            }

            $ins = [];
            foreach (array_chunk(array_keys($internal), 1000) as $chunk) {
                foreach (DB::table('meta_insights_daily')
                    ->where('entity_type', 'campaign')
                    ->whereIn('entity_id', $chunk)
                    ->whereBetween('date_start', [$from, $latest])
                    ->groupBy('entity_id')
                    ->selectRaw('entity_id, SUM(spend) AS s, SUM(impressions) AS i, SUM(clicks) AS k')
                    ->get() as $row) {
                    $ins[(int) $row->entity_id] = $row;
                }
            }

            // The same Meta campaign id can appear more than once in
            // meta_campaigns (22 of the sheet's campaigns do). Never sum the
            // copies — take the largest metrics and the newest copy's status.
            $out = [];
            $newest = [];
            foreach ($internal as $id => $c) {
                $row = $ins[$id] ?? null;
                $key = (string) $c->meta_id;
                $raw = strtoupper(trim((string) ($c->effective_status ?: $c->status)));
                $cur = [
                    'spend'  => $row ? (float) $row->s : 0.0,
                    'impr'   => $row ? (int) $row->i : 0,
                    'clk'    => $row ? (int) $row->k : 0,
                    'status' => $this->sheetStatusFromMeta($raw),
                ];
                if (! isset($out[$key])) {
                    $out[$key] = $cur;
                    $newest[$key] = (string) ($c->synced_at ?? '');
                    continue;
                }
                $out[$key]['spend'] = max($out[$key]['spend'], $cur['spend']);
                $out[$key]['impr']  = max($out[$key]['impr'], $cur['impr']);
                $out[$key]['clk']   = max($out[$key]['clk'], $cur['clk']);
                if ((string) ($c->synced_at ?? '') > $newest[$key]) {
                    $newest[$key]       = (string) $c->synced_at;
                    $out[$key]['status'] = $cur['status'];
                }
            }

            return $out;
        } catch (\Throwable $e) {
            Log::warning('FAAS live Meta stats failed: ' . $e->getMessage());
            return null;
        }
    }

    private const META_BUDGET_CACHE_KEY = 'faas_meta_daily_budgets';

    private const BUDGET_PUSH_SWITCH_KEY = 'facebook_all_budget_push';

    /**
     * "Auto Push" switch (like Amazon / eBay ads): while ON, any ACTIVE campaign whose
     * Meta daily budget differs from Sbgt is forced to Sbgt — on page load and by the
     * scheduled facebook:push-sbgt-budgets. While OFF the sheet only flags the
     * difference with a red triangle on the Meta Bgt cell.
     */
    public static function budgetPushIsOn(): bool
    {
        try {
            $row = DB::table('facebook_sbgt_rules')->where('key', self::BUDGET_PUSH_SWITCH_KEY)->first();
            $decoded = $row ? json_decode((string) $row->rule, true) : null;

            return (bool) (is_array($decoded) ? ($decoded['enabled'] ?? false) : false);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function saveBudgetPushSwitch(Request $request)
    {
        $on = $request->boolean('enabled');
        DB::table('facebook_sbgt_rules')->updateOrInsert(
            ['key' => self::BUDGET_PUSH_SWITCH_KEY],
            ['rule' => json_encode(['enabled' => $on]), 'updated_at' => now(), 'created_at' => now()]
        );

        return response()->json(['success' => true, 'enabled' => $on]);
    }

    /**
     * Daily budget (USD) that is set on each campaign in Meta right now.
     *
     * The sheet's account is read live from the Marketing API (one paged call, cached
     * for 5 minutes) so a budget changed in Ads Manager shows up here without waiting
     * for the nightly sync. If the API can't be reached the last synced
     * meta_campaigns.daily_budget is used instead.
     *
     * A campaign whose budget lives on its ad sets has no campaign-level daily budget:
     * its value is null (key present). A campaign Meta doesn't list is absent.
     *
     * @param  list<string>  $cids  limit the result to these campaign ids (empty = all)
     * @return array<string, float|null>  campaign id => dollars
     */
    public function liveMetaDailyBudgets(array $cids = []): array
    {
        $map = Cache::get(self::META_BUDGET_CACHE_KEY);
        if (! is_array($map)) {
            $map = $this->fetchMetaDailyBudgetsFromApi();
            if ($map !== null) {
                Cache::put(self::META_BUDGET_CACHE_KEY, $map, 300);
            } else {
                $map = $this->metaDailyBudgetsFromDb();
            }
        }

        return $cids ? array_intersect_key($map, array_flip(array_map('strval', $cids))) : $map;
    }

    /** Forget the cached live budgets (after a push, or before a verification run). */
    public static function forgetLiveMetaDailyBudgets(): void
    {
        Cache::forget(self::META_BUDGET_CACHE_KEY);
    }

    /** @return array<string, float|null>|null  null when the API can't be used */
    private function fetchMetaDailyBudgetsFromApi(): ?array
    {
        $acct  = trim((string) config('services.meta.sheet_ad_account_id'));
        $token = config('services.meta.access_token');
        if ($acct === '' || ! $token) {
            return null;
        }
        if (! str_starts_with($acct, 'act_')) {
            $acct = 'act_' . $acct;
        }
        $baseUrl = config('services.meta.base_url', 'https://graph.facebook.com/v21.0');

        try {
            $out   = [];
            $after = null;
            $pages = 0;
            do {
                $params = ['access_token' => $token, 'fields' => 'id,daily_budget', 'limit' => 500];
                if ($after) {
                    $params['after'] = $after;
                }
                $r = \Illuminate\Support\Facades\Http::timeout(15)->get("{$baseUrl}/{$acct}/campaigns", $params);
                if (! $r->successful()) {
                    Log::warning('FAAS live Meta budgets failed: ' . ($r->json('error.message') ?? $r->status()));

                    return null;
                }
                foreach ($r->json('data') ?? [] as $c) {
                    // Meta returns minor units (cents) as a string; absent = no campaign-level budget.
                    $out[(string) $c['id']] = isset($c['daily_budget']) && $c['daily_budget'] !== ''
                        ? round((float) $c['daily_budget'] / 100, 2)
                        : null;
                }
                $after = $r->json('paging.next') ? $r->json('paging.cursors.after') : null;
            } while ($after && ++$pages < 50);

            return $out;
        } catch (\Throwable $e) {
            Log::warning('FAAS live Meta budgets failed: ' . $e->getMessage());

            return null;
        }
    }

    /** @return array<string, float|null> */
    private function metaDailyBudgetsFromDb(): array
    {
        try {
            if (! Schema::hasTable('meta_campaigns')) {
                return [];
            }
            $out = [];
            // Oldest first so the newest synced copy of a campaign id wins.
            foreach (DB::table('meta_campaigns')->orderBy('synced_at')->get(['meta_id', 'daily_budget']) as $c) {
                $out[(string) $c->meta_id] = $c->daily_budget !== null ? (float) $c->daily_budget : null;
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Map Meta's API effective_status onto the words the sheet already uses
     * for "Campaign delivery" in Meta's Ads Manager export (and colours the
     * Status dot / filter by): active, inactive (= paused / off), archived.
     * Anything else (WITH_ISSUES, IN_PROCESS, DISAPPROVED…) is kept as a
     * lowercase word. Note the API has no "not_delivering" state — that is a
     * delivery flag Ads Manager derives, so such campaigns read "active".
     */
    private function sheetStatusFromMeta(string $raw): ?string
    {
        $raw = strtoupper(trim($raw));
        if ($raw === '') {
            return null;
        }
        if ($raw === 'ACTIVE') {
            return 'active';
        }
        if (in_array($raw, ['PAUSED', 'CAMPAIGN_PAUSED', 'ADSET_PAUSED'], true)) {
            return 'inactive';
        }
        if (in_array($raw, ['ARCHIVED', 'DELETED'], true)) {
            return 'archived';
        }

        return strtolower($raw);
    }

    /**
     * Build a `Campaign ID → ad_type` map for new uploads to inherit from.
     *
     * We treat Ad Type as a **campaign-level** attribute (see
     * {@see updateAdType()}, which propagates every change to all rows with
     * the same Campaign ID). That means we can safely walk only the rows
     * that have a non-null `ad_type` here: if the user cleared a tag, every
     * row with that Campaign ID had its `ad_type` set to NULL, so nothing
     * resurrects from older batches.
     *
     * @return array<string, string>
     */
    private function buildAdTypeCarryMap(): array
    {
        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('ad_type')
            ->where('ad_type', '!=', '')
            ->orderByDesc('id')   // newest tag wins if any cid still has multiple
            ->get(['ad_type', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd  = $r->row_data ?? [];
            $cid = $this->findCampaignId(array_filter(
                $rd,
                fn($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            ));
            if ($cid !== null && $cid !== '' && ! isset($map[$cid])) {
                $map[$cid] = $r->ad_type;
            }
        }
        return $map;
    }

    /**
     * Build a `Campaign ID → ch` map so new uploads inherit the channel
     * (FB / Insta) a campaign was previously tagged with. Mirrors
     * {@see buildAdTypeCarryMap()} — CH is a campaign-level attribute too.
     *
     * @return array<string, string>
     */
    private function buildChCarryMap(): array
    {
        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('ch')
            ->where('ch', '!=', '')
            ->orderByDesc('id')
            ->get(['ch', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd  = $r->row_data ?? [];
            $cid = $this->findCampaignId(array_filter(
                $rd,
                fn($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            ));
            if ($cid !== null && $cid !== '' && ! isset($map[$cid])) {
                $map[$cid] = $r->ch;
            }
        }
        return $map;
    }

    /**
     * Campaign ID → Creator (Mariya / Rahul) so a new upload / API sync
     * keeps the creator a campaign was tagged with.
     *
     * @return array<string, string>
     */
    private function buildCreatorCarryMap(): array
    {
        if (! Schema::hasColumn('facebook_all_ads_sheet', 'creator')) {
            return [];
        }

        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('creator')
            ->where('creator', '!=', '')
            ->orderByDesc('id')
            ->get(['creator', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $cid = $this->findCampaignId(array_filter(
                $r->row_data ?? [],
                fn ($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            ));
            if ($cid !== null && $cid !== '' && ! isset($map[$cid])) {
                $map[$cid] = $r->creator;
            }
        }

        return $map;
    }

    /**
     * Campaign ID → B2B / B2C so a new upload keeps the tag.
     *
     * @return array<string, string>
     */
    private function buildB2bB2cCarryMap(): array
    {
        if (! Schema::hasColumn('facebook_all_ads_sheet', 'b2b_b2c')) {
            return [];
        }

        $rows = FacebookAllAdsSheet::query()
            ->whereNotNull('b2b_b2c')
            ->where('b2b_b2c', '!=', '')
            ->orderByDesc('id')
            ->get(['b2b_b2c', 'row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd  = $r->row_data ?? [];
            $cid = $this->findCampaignId(array_filter(
                $rd,
                fn ($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            ));
            if ($cid !== null && $cid !== '' && ! isset($map[$cid])) {
                $map[$cid] = $r->b2b_b2c;
            }
        }

        return $map;
    }

    /**
     * (numerator / denominator) * 100, formatted as "X.YY%" with `$decimals`
     * fractional digits. Returns null when either side is null/empty/non-
     * numeric, or when the denominator parses to zero.
     */
    private function divPct($num, $den, int $decimals = 2): ?string
    {
        $n = $this->parseNumeric($num);
        $d = $this->parseNumeric($den);
        if ($n === null || $d === null || $d == 0.0) return null;
        return number_format(($n / $d) * 100, $decimals) . '%';
    }

    /**
     * ACOS-specific percentage with the user-defined edge-cases that
     * `divPct()` deliberately doesn't apply (CTR / CVR want plain
     * "blank when denominator is zero" semantics):
     *
     *   • Both blank/null     → null  (no source data — leave blank)
     *   • spend == 0          → "0%"  (campaign hasn't spent — best-case)
     *   • spend > 0, sales==0 → "100%"(spent without selling — worst-case)
     *   • otherwise           → (spend / sales) * 100, formatted
     */
    private function acosPct($spend, $sales, int $decimals = 0): ?string
    {
        $s = $this->parseNumeric($spend);
        $r = $this->parseNumeric($sales);
        // No source data on either side → leave the cell blank.
        if ($s === null && $r === null) return null;
        // Spend = 0 (or missing & sales present) → 0 %.
        if ($s === null || $s == 0.0) {
            return number_format(0, $decimals) . '%';
        }
        // Spend > 0 and sales is 0/blank → 100 %.
        if ($r === null || $r == 0.0) {
            return number_format(100, $decimals) . '%';
        }
        return number_format(($s / $r) * 100, $decimals) . '%';
    }

    /**
     * Cost per sold = spend / units sold, rendered with a "$" prefix.
     * Unlike `divPct()` this does NOT multiply by 100 and does NOT
     * append "%" — the result is a dollar amount.
     *
     * Edge cases:
     *   • Both blank/null            → null  (no source data)
     *   • Spend = 0                  → "$0.0" (free clicks/impressions)
     *   • Spend > 0 but sold = 0     → null  (cannot compute "per sale")
     *   • Otherwise                  → "$X.Y" with `$decimals` fraction digits
     */
    private function cpsValue($spend, $sold, int $decimals = 1): ?string
    {
        $s = $this->parseNumeric($spend);
        $u = $this->parseNumeric($sold);
        if ($s === null && $u === null) return null;
        if ($s === null || $s == 0.0) {
            return '$' . number_format(0, $decimals);
        }
        if ($u === null || $u == 0.0) {
            // Spend with no sales — leave blank rather than rendering
            // a misleading huge / infinite figure.
            return null;
        }
        return '$' . number_format($s / $u, $decimals);
    }

    /**
     * Suggested-budget rule keyed off the ACOS bracket. Bands are loaded
     * from the `facebook_sbgt_rules` table (key = "facebook_all") so
     * users can edit them at runtime via the "Sbgt Rule" modal — same
     * pattern as /ebay/campaign-ads → ebay_sbid_rules.
     *
     * Each band carries its own comparison on ACOS From, ACOS To, and
     * Spend (>, >=, <, <=, =). Bands are evaluated top to bottom in the
     * order they were saved; the first band whose three comparisons all
     * match wins.
     *
     * ACOS used here is the same figure the Acos column shows:
     *   • Both spend and sales blank → no Sbgt.
     *   • Spend is 0                 → 0%.
     *   • Spend > 0 but sales is 0   → 100%.
     * A row gets an Sbgt only when a band's three comparisons all match.
     * Unmatched rows stay blank so a spend limit is not skipped.
     */
    private function acosBudgetRule($spend, $sales): ?int
    {
        return $this->acosBudgetMatch($spend, $sales)['sbgt'];
    }

    /** Lower-case alphanumeric tokens, with a trailing "s" dropped ("MICS" ≈ "Mic"). */
    private function shopifyParentTokens(string $s): array
    {
        $out = [];
        foreach (preg_split('/[^a-z0-9]+/', strtolower($s), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $t) {
            $out[] = (strlen($t) > 3 && str_ends_with($t, 's')) ? substr($t, 0, -1) : $t;
        }

        return $out;
    }

    /**
     * Per Shopify parent (product_master.parent), the figures the Shopify B2C
     * analytics page shows, keyed by normalised parent name:
     *   price    — the page's PARENT row Price (average of the children's Shopify prices)
     *   gpft_pct — the page's PARENT row GPFT% (average of the children)
     *   gpft_usd — gross profit per unit in $ ((price × 0.95 − LP − ship), averaged
     *              over the same children as GPFT%; price 0 counts as $0)
     *   lmp      — average of the children's Google lowest market price (> 0 only)
     * Cached 5 minutes; empty when the analytics build fails.
     *
     * @return array<string, array{parent:string, price:?float, gpft_pct:?float, gpft_usd:?float, lmp:?float}>
     */
    private function shopifyParentMetrics(): array
    {
        try {
            return Cache::remember('faas_shopify_parent_metrics_v2', 300, function () {
                $rows = app(\App\Http\Controllers\MarketPlace\Shopifyb2cController::class)
                    ->getViewShopifyB2cTabularData();
                $acc = [];
                foreach ($rows as $r) {
                    $parent = trim((string) ($r['Parent'] ?? ''));
                    if ($parent === '') {
                        continue;
                    }
                    $a = &$acc[$parent];
                    $a ??= ['pct' => null, 'price' => null, 'usd' => [], 'lmp' => []];
                    if (! empty($r['is_parent_summary'])) {
                        $a['pct']   = is_numeric($r['GPFT%'] ?? null) ? (float) $r['GPFT%'] : null;
                        $a['price'] = is_numeric($r['Price'] ?? null) && (float) $r['Price'] > 0 ? (float) $r['Price'] : null;
                    } else {
                        $price = (float) ($r['Price'] ?? 0);
                        $pct   = (float) ($r['percentage'] ?? 0.95);
                        $a['usd'][] = $price > 0
                            ? ($price * $pct) - (float) ($r['LP_productmaster'] ?? 0) - (float) ($r['Ship_productmaster'] ?? 0)
                            : 0.0;
                        if (is_numeric($r['lmp_price'] ?? null) && (float) $r['lmp_price'] > 0) {
                            $a['lmp'][] = (float) $r['lmp_price'];
                        }
                    }
                    unset($a);
                }
                $out = [];
                foreach ($acc as $parent => $a) {
                    $tokens = $this->shopifyParentTokens((string) $parent);
                    if (! $tokens || (count($tokens) === 1 && strlen($tokens[0]) < 3)) {
                        continue;
                    }
                    $key = implode(' ', $tokens);
                    if (isset($out[$key])) {
                        continue;
                    }
                    $out[$key] = [
                        'parent'   => (string) $parent,
                        'price'    => $a['price'],
                        'gpft_pct' => $a['pct'],
                        'gpft_usd' => $a['usd'] ? array_sum($a['usd']) / count($a['usd']) : null,
                        'lmp'      => $a['lmp'] ? array_sum($a['lmp']) / count($a['lmp']) : null,
                    ];
                }

                return $out;
            });
        } catch (\Throwable $e) {
            Log::warning('FAAS Shopify parent metrics failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Longest run of leading words in the campaign name that equals a Shopify
     * parent name (a leading "PARENT" word is ignored on a second try).
     */
    private function matchShopifyParent(string $campaignName, array $parents): ?array
    {
        $tokens = $this->shopifyParentTokens($campaignName);
        if (! $tokens) {
            return null;
        }
        $starts = [$tokens];
        if ($tokens[0] === 'parent' && count($tokens) > 1) {
            $starts[] = array_slice($tokens, 1);
        }
        foreach ($starts as $t) {
            for ($n = min(count($t), 8); $n >= 1; $n--) {
                $key = implode(' ', array_slice($t, 0, $n));
                if (isset($parents[$key])) {
                    return $parents[$key];
                }
            }
        }

        return null;
    }

    /**
     * Resolve an ACOS bracket → both the suggested budget AND the
     * band's colour, so callers can paint cells / chips with the
     * matched band's colour.
     *
     * @return array{sbgt: ?int, color: ?string, pause: bool}
     */
    private function acosBudgetMatch($spend, $sales, $ltSpend = null, $ltSales = null): array
    {
        $s = $this->parseNumeric($spend);
        $r = $this->parseNumeric($sales);
        // No L30 data for this campaign in the current export → no Sbgt
        // (unchanged: lifetime data must not widen the set of rows the rule acts on).
        if ($s === null && $r === null) {
            return ['sbgt' => null, 'color' => null, 'pause' => false];
        }
        // ACOS the bands compare against: LIFETIME ACOS when we have a lifetime row,
        // otherwise the L30 ACOS. Same edge cases as the Acos column — a campaign
        // that spent with no sales is 100%, not an out-of-range sentinel, so a
        // catch-all band whose ACOS To is 9999 can still match it.
        $useLifetime = $ltSpend !== null || $ltSales !== null;
        $as = $useLifetime ? $this->parseNumeric($ltSpend) : $s;
        $ar = $useLifetime ? $this->parseNumeric($ltSales) : $r;
        if ($as === null || $as == 0.0) {
            $acos = 0.0;
        } elseif ($ar === null || $ar == 0.0) {
            $acos = 100.0;
        } else {
            $acos = ($as / $ar) * 100;
        }
        // Spend the bands compare against: LIFETIME spend (LT Spend column) when we
        // have a lifetime row, otherwise the L30 spend — same basis as the ACOS above.
        $spendBasis = $useLifetime ? $as : $s;
        $spendAmt   = $spendBasis === null ? 0.0 : (float) $spendBasis;

        $bands = $this->loadSbgtBands();
        foreach ($bands as $band) {
            $from      = (float) ($band['acos_from'] ?? 0);
            $to        = (float) ($band['acos_to'] ?? 9999);
            $spendFrom = (float) ($band['spend_from'] ?? 0);
            $fromOp    = $this->sbgtOp($band['acos_from_op'] ?? null, '>=');
            $toOp      = $this->sbgtOp($band['acos_to_op'] ?? null, '<=');
            $spendOp   = $this->sbgtOp($band['spend_op'] ?? null, '>=');
            if ($this->sbgtCompare($acos, $fromOp, $from)
                && $this->sbgtCompare($acos, $toOp, $to)
                && $this->sbgtCompare($spendAmt, $spendOp, $spendFrom)) {
                $sbgt = (int) ($band['sbgt'] ?? 0);

                return [
                    'sbgt'  => $sbgt,
                    'color' => $this->acosSchemaColor($acos),
                    'pause' => $sbgt <= 0,
                ];
            }
        }

        return ['sbgt' => null, 'color' => null, 'pause' => false];
    }

    /**
     * Same palette as the Acos column UI:
     * 0–10 magenta, 10–20 green, 20–30 light blue, 30–40 yellow, >40 red.
     */
    private function acosSchemaColor(float $pct): string
    {
        if ($pct <= 10) {
            return '#ec4899';
        }
        if ($pct <= 20) {
            return '#22c55e';
        }
        if ($pct <= 30) {
            return '#93c5fd';
        }
        if ($pct <= 40) {
            return '#facc15';
        }

        return '#dc2626';
    }

    /** Band colour from the midpoint of its ACOS From–To range. */
    private function acosSchemaColorForBand(float $from, float $to): string
    {
        $hi = ($to < 9000) ? $to : ($from + 10);

        return $this->acosSchemaColor(($from + $hi) / 2);
    }

    /** Allowed comparisons on a band bound. */
    private const SBGT_OPS = ['>', '>=', '<', '<=', '='];

    private function sbgtOp(mixed $op, string $default): string
    {
        if (! is_string($op)) {
            return $default;
        }
        $op = trim($op);

        return in_array($op, self::SBGT_OPS, true) ? $op : $default;
    }

    private function sbgtCompare(float $value, string $op, float $bound): bool
    {
        return match ($op) {
            '>'  => $value > $bound,
            '>=' => $value >= $bound,
            '<'  => $value < $bound,
            '<=' => $value <= $bound,
            '='  => abs($value - $bound) < 0.0001,
            default => false,
        };
    }

    /**
     * Load the stored Sbgt bands in saved order (top to bottom is the
     * match order). Each bound keeps the operator the user picked.
     *
     * @return array<int, array{acos_from:float, acos_from_op:string, acos_to:float, acos_to_op:string, spend_from:float, spend_op:string, spend_to:float, sbgt:int, label?:string, color?:string}>
     */
    private function loadSbgtBands(): array
    {
        $row = DB::table('facebook_sbgt_rules')->where('key', 'facebook_all')->first();
        $rule = $row
            ? (json_decode($row->rule, true) ?: [])
            : $this->defaultSbgtRule();
        $bands = $rule['bands'] ?? $this->defaultSbgtRule()['bands'];

        return $this->normalizeSbgtBands($bands);
    }

    /**
     * Convert stored bands to From–To ranges with a comparison on each
     * bound. Legacy rows that only have `acos_max` (cumulative upper
     * bound) are upgraded on read. Missing operators keep the old
     * inclusive ACOS range and spend >= minimum.
     *
     * @param  array<int, array<string, mixed>>  $bands
     * @return array<int, array{acos_from:float, acos_from_op:string, acos_to:float, acos_to_op:string, spend_from:float, spend_op:string, spend_to:float, sbgt:int, label:string, color:string}>
     */
    private function normalizeSbgtBands(array $bands): array
    {
        if ($bands === []) {
            return [];
        }

        $hasFromTo = false;
        foreach ($bands as $band) {
            if (array_key_exists('acos_from', $band) || array_key_exists('acos_to', $band)) {
                $hasFromTo = true;
                break;
            }
        }

        if (! $hasFromTo) {
            usort($bands, fn ($a, $b) => ((float) ($a['acos_max'] ?? 0)) <=> ((float) ($b['acos_max'] ?? 0)));
            $prevTo = 0.0;
            $converted = [];
            foreach ($bands as $band) {
                $to = (float) ($band['acos_max'] ?? 9999);
                $converted[] = [
                    'acos_from'     => $prevTo,
                    'acos_from_op'  => $this->sbgtOp($band['acos_from_op'] ?? null, '>='),
                    'acos_to'       => $to,
                    'acos_to_op'    => $this->sbgtOp($band['acos_to_op'] ?? null, '<='),
                    'spend_from'    => (float) ($band['spend_from'] ?? 0),
                    'spend_op'      => $this->sbgtOp($band['spend_op'] ?? null, '>='),
                    'spend_to'      => (float) ($band['spend_to'] ?? 9999),
                    'sbgt'          => (int) ($band['sbgt'] ?? 0),
                    'label'         => (string) ($band['label'] ?? ''),
                    'color'         => (string) ($band['color'] ?? '#6c757d'),
                ];
                $prevTo = $to;
            }
            $bands = $converted;
        }

        $out = [];
        foreach ($bands as $band) {
            $out[] = [
                'acos_from'     => (float) ($band['acos_from'] ?? 0),
                'acos_from_op'  => $this->sbgtOp($band['acos_from_op'] ?? null, '>='),
                'acos_to'       => (float) ($band['acos_to'] ?? 9999),
                'acos_to_op'    => $this->sbgtOp($band['acos_to_op'] ?? null, '<='),
                'spend_from'    => (float) ($band['spend_from'] ?? 0),
                'spend_op'      => $this->sbgtOp($band['spend_op'] ?? null, '>='),
                'spend_to'      => (float) ($band['spend_to'] ?? 9999),
                'sbgt'          => (int) ($band['sbgt'] ?? 0),
                'label'         => (string) ($band['label'] ?? ''),
                'color'         => (string) ($band['color'] ?? '#6c757d'),
            ];
        }

        $last = count($out) - 1;
        if ($last >= 0 && strcasecmp(trim($out[$last]['label']), 'Critical') === 0) {
            $out[$last]['label'] = 'Pause';
        }

        return $out;
    }

    /**
     * Hard-coded fallback rule = the brackets the user originally
     * requested. Also used by the migration to seed the default row.
     * Spend ranges default to 0–9999 (any spend).
     */
    private function defaultSbgtRule(): array
    {
        return [
            'bands' => [
                ['acos_from' => 0,  'acos_from_op' => '>=', 'acos_to' => 10,   'acos_to_op' => '<=', 'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 20, 'label' => 'Excellent', 'color' => '#ec4899'],
                ['acos_from' => 10, 'acos_from_op' => '>=', 'acos_to' => 20,   'acos_to_op' => '<=', 'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 15, 'label' => 'Good',      'color' => '#22c55e'],
                ['acos_from' => 20, 'acos_from_op' => '>=', 'acos_to' => 30,   'acos_to_op' => '<=', 'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 10, 'label' => 'Fair',      'color' => '#93c5fd'],
                ['acos_from' => 30, 'acos_from_op' => '>=', 'acos_to' => 40,   'acos_to_op' => '<=', 'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 5,  'label' => 'Poor',      'color' => '#facc15'],
                ['acos_from' => 40, 'acos_from_op' => '>=', 'acos_to' => 50,   'acos_to_op' => '<=', 'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 2,  'label' => 'Bad',       'color' => '#dc2626'],
                // Pause: LT ACOS >= 80% AND LT Spend >= $30 (Sbgt 0 pauses the campaign on Meta).
                ['acos_from' => 80, 'acos_from_op' => '>=', 'acos_to' => 9999, 'acos_to_op' => '<=', 'spend_from' => 30, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 0,  'label' => 'Pause',     'color' => '#dc2626'],
                // Everything else at 50%+ keeps the minimum budget.
                ['acos_from' => 50, 'acos_from_op' => '>=', 'acos_to' => 9999, 'acos_to_op' => '<=', 'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 1,  'label' => 'Very Bad', 'color' => '#b91c1c'],
            ],
        ];
    }

    /** True once the badge-history columns exist on the snapshot table (memoised per request). */
    private function snapshotHasBadgeColumns(): bool
    {
        static $has = null;
        if ($has === null) {
            try {
                $has = Schema::hasColumn('facebook_campaign_metric_snapshots', 'is_active')
                    && Schema::hasColumn('facebook_campaign_metric_snapshots', 'lt_spend');
            } catch (\Throwable $e) {
                $has = false;
            }
        }

        return $has;
    }

    /**
     * Upsert today's per-campaign metric snapshot for every row in
     * the projected merged view. One row per (campaign_id, today)
     * — re-running the same day overwrites the previous snapshot,
     * so the value reflects the latest uploads / Audit / Sbgt rule.
     *
     * @param array<int, array<string, mixed>> $rows  projected merged-view rows
     */
    private function snapshotMergedView(array $rows): void
    {
        if (empty($rows)) return;

        $today = now()->toDateString();
        // Badge history columns (enabled flag + lifetime totals). Written only once the
        // migration has run, so deploying the code first can never break the page.
        $withBadgeCols = $this->snapshotHasBadgeColumns();
        $payloads = [];
        foreach ($rows as $r) {
            $cid = (string) ($r['CAMPAIGN ID'] ?? '');
            // Sanity: Meta campaign ids are long numeric strings; skip
            // anything else so we don't pollute the snapshot table.
            if ($cid === '' || ! preg_match('/^\d{6,}$/', $cid)) continue;
            $p = [
                'campaign_id'   => $cid,
                'snapshot_date' => $today,
                'impr'  => $this->parseNumeric($r['IMPR']  ?? null) ?? 0,
                'clk'   => $this->parseNumeric($r['CLK']   ?? null) ?? 0,
                'spend' => $this->parseNumeric($r['SPEND'] ?? null) ?? 0,
                'sales' => $this->parseNumeric($r['SALES'] ?? null) ?? 0,
                'sold'  => $this->parseNumeric($r['SOLD']  ?? null) ?? 0,
                'sbgt'  => $this->parseNumeric($r['Sbgt']  ?? null) ?? 0,
            ];
            if ($withBadgeCols) {
                $p['is_active'] = strtolower(trim((string) ($r['Status'] ?? ''))) === 'active' ? 1 : 0;
                $p['lt_spend']  = (float) ($r['_lt_spend'] ?? 0);
                $p['lt_sales']  = (float) ($r['_lt_sales'] ?? 0);
                $p['lt_impr']   = (float) ($r['_lt_impr'] ?? 0);
                $p['lt_clk']    = (float) ($r['_lt_clk'] ?? 0);
                $p['lt_sold']   = (float) ($r['_lt_sold'] ?? 0);
            }
            $payloads[] = $p;
        }
        if (empty($payloads)) return;

        $now = now();
        foreach ($payloads as $p) {
            DB::table('facebook_campaign_metric_snapshots')->updateOrInsert(
                ['campaign_id' => $p['campaign_id'], 'snapshot_date' => $p['snapshot_date']],
                array_merge($p, ['updated_at' => $now, 'created_at' => $now])
            );
        }
    }

    /**
     * Bulk-fetch the latest audit for a list of Meta campaign ids.
     * One window-function query keeps the projection cost flat even
     * with thousands of campaigns.
     *
     * @param array<int, string> $cids
     * @return array<string, array{score_pct:int, audited_at:string, audited_by_name:?string, comments:?string}>
     */
    private function latestAuditsFor(array $cids): array
    {
        if (empty($cids)) return [];
        // Subquery picks the row with the largest id per campaign_id.
        // Using id (auto-increment) is monotonic with audited_at and
        // dodges any tie-breaker ambiguity if two audits land in the
        // same second.
        $sub = DB::table('facebook_campaign_audits')
            ->select('campaign_id', DB::raw('MAX(id) AS max_id'))
            ->whereIn('campaign_id', $cids)
            ->groupBy('campaign_id');

        $rows = DB::table('facebook_campaign_audits AS a')
            ->joinSub($sub, 'l', function ($j) {
                $j->on('a.id', '=', 'l.max_id');
            })
            ->select('a.campaign_id', 'a.score_pct', 'a.audited_at', 'a.audited_by_name', 'a.comments')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $map[$r->campaign_id] = [
                'score_pct'        => (int) $r->score_pct,
                'audited_at'       => (string) $r->audited_at,
                'audited_by_name'  => $r->audited_by_name,
                'comments'         => $r->comments,
            ];
        }
        return $map;
    }

    /**
     * GET endpoint — returns the audit checklist + the latest audit
     * + history for one campaign. The blade calls this when the user
     * clicks the Audit cell.
     *
     *   GET /facebook-all-ads-sheet/audit?campaign_id=120247…
     */
    public function getAudit(Request $request)
    {
        $cid = trim((string) $request->input('campaign_id', ''));
        if ($cid === '' || !preg_match('/^\d{6,}$/', $cid)) {
            return response()->json([
                'success' => false,
                'error'   => 'Invalid or missing campaign_id.',
            ], 422);
        }

        $latest = DB::table('facebook_campaign_audits')
            ->where('campaign_id', $cid)
            ->orderByDesc('id')
            ->first();

        $history = DB::table('facebook_campaign_audits')
            ->where('campaign_id', $cid)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'score_pct', 'audited_at', 'audited_by_name', 'comments']);

        return response()->json([
            'success'   => true,
            'checklist' => self::AUDIT_CHECKLIST,
            'latest'    => $latest ? [
                'score_pct'       => (int) $latest->score_pct,
                'checks'          => json_decode($latest->checks, true) ?: new \stdClass(),
                'notes'           => (isset($latest->notes) ? json_decode($latest->notes, true) : null) ?: new \stdClass(),
                'custom_items'    => (isset($latest->custom_items) ? json_decode($latest->custom_items, true) : null) ?: [],
                'comments'        => $latest->comments,
                'audited_at'      => $latest->audited_at,
                'audited_by_name' => $latest->audited_by_name,
            ] : null,
            'history'   => $history,
        ]);
    }

    /**
     * POST endpoint — saves a new audit for a campaign. Each save
     * appends a row (full history is preserved); the merged-view
     * projection just shows the most recent.
     */
    public function saveAudit(Request $request)
    {
        $cid          = trim((string) $request->input('campaign_id', ''));
        $campaignName = (string) $request->input('campaign_name', '');
        $checks       = $request->input('checks', []);
        $notes        = $request->input('notes', []);
        $customItems  = $request->input('custom_items', []);
        $comments     = (string) $request->input('comments', '');

        if ($cid === '' || !preg_match('/^\d{6,}$/', $cid)) {
            return response()->json(['success' => false, 'error' => 'Invalid campaign_id.'], 422);
        }
        if (!is_array($checks)) {
            return response()->json(['success' => false, 'error' => 'checks must be an object.'], 422);
        }
        if (!is_array($notes)) {
            $notes = [];
        }
        if (!is_array($customItems)) {
            $customItems = [];
        }

        // Sanitise the manually-added checks: each needs a label and a
        // non-negative integer weight; a stable key is generated when the
        // client didn't supply one so notes/checks can map back to it.
        $cleanCustom = [];
        foreach ($customItems as $i => $ci) {
            if (!is_array($ci)) {
                continue;
            }
            $label = trim((string) ($ci['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = trim((string) ($ci['key'] ?? ''));
            if ($key === '') {
                $key = 'custom_' . ($i + 1);
            }
            $cleanCustom[] = [
                'key'     => $key,
                'label'   => mb_substr($label, 0, 255),
                'weight'  => max(0, (int) ($ci['weight'] ?? 0)),
                'checked' => ! empty($ci['checked']),
                'note'    => mb_substr(trim((string) ($ci['note'] ?? '')), 0, 1000),
            ];
        }

        // Score = sum(weights of items with key set to true) / sum(all weights) × 100.
        // Both the built-in checklist and any manually-added custom checks count.
        $totalWeight = 0;
        $earned      = 0;
        foreach (self::AUDIT_CHECKLIST as $item) {
            $totalWeight += (int) $item['weight'];
            if (! empty($checks[$item['key']])) {
                $earned += (int) $item['weight'];
            }
        }
        foreach ($cleanCustom as $item) {
            $totalWeight += (int) $item['weight'];
            if ($item['checked']) {
                $earned += (int) $item['weight'];
            }
        }
        $score = ($totalWeight > 0)
            ? (int) round(($earned / $totalWeight) * 100)
            : 0;

        $user = $request->user();
        $id   = DB::table('facebook_campaign_audits')->insertGetId([
            'campaign_id'      => $cid,
            'campaign_name'    => $campaignName !== '' ? $campaignName : null,
            'checks'           => json_encode($checks),
            'notes'            => json_encode((object) $notes),
            'custom_items'     => json_encode($cleanCustom),
            'score_pct'        => $score,
            'comments'         => $comments !== '' ? $comments : null,
            'audited_by'       => $user->id ?? null,
            'audited_by_name'  => $user->name ?? null,
            'audited_at'       => now(),
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);

        return response()->json([
            'success'   => true,
            'id'        => $id,
            'score_pct' => $score,
            'audited_at' => now()->toDateTimeString(),
            'audited_by_name' => $user->name ?? null,
        ]);
    }

    /** GET endpoint — returns the current rule (with defaults if absent). */
    public function getRule()
    {
        $row = DB::table('facebook_sbgt_rules')->where('key', 'facebook_all')->first();
        $rule = $row
            ? (json_decode($row->rule, true) ?: $this->defaultSbgtRule())
            : $this->defaultSbgtRule();
        $bands = $this->normalizeSbgtBands($rule['bands'] ?? []);

        return response()->json(['bands' => $bands]);
    }

    /**
     * POST endpoint — replaces the rule with the supplied bands.
     * Bands are normalised (numeric coercion + operator whitelist) and
     * stored in the order sent, which is the top-to-bottom match order.
     */
    public function saveRule(Request $request)
    {
        $bands = $request->input('bands', []);
        if (! is_array($bands) || count($bands) === 0) {
            return response()->json(['success' => false, 'error' => 'At least one band is required.'], 422);
        }

        $clean = [];
        foreach ($bands as $b) {
            $from      = (float) ($b['acos_from'] ?? 0);
            $to        = (float) ($b['acos_to'] ?? 9999);
            $spendFrom = (float) ($b['spend_from'] ?? 0);
            $fromOp    = $this->sbgtOp($b['acos_from_op'] ?? null, '>=');
            $toOp      = $this->sbgtOp($b['acos_to_op'] ?? null, '<=');
            $spendOp   = $this->sbgtOp($b['spend_op'] ?? null, '>=');
            $lowerOps  = ['>', '>='];
            $upperOps  = ['<', '<='];
            if (in_array($fromOp, $lowerOps, true) && in_array($toOp, $upperOps, true) && $from > $to) {
                return response()->json([
                    'success' => false,
                    'error'   => 'Each band needs ACOS From ≤ ACOS To when From is > or >= and To is < or <=.',
                ], 422);
            }
            $clean[] = [
                'acos_from'    => $from,
                'acos_from_op' => $fromOp,
                'acos_to'      => $to,
                'acos_to_op'   => $toOp,
                'spend_from'   => $spendFrom,
                'spend_op'     => $spendOp,
                'spend_to'     => 9999.0,
                'sbgt'         => (int) ($b['sbgt'] ?? 0),
                'label'        => (string) ($b['label'] ?? ''),
                'color'        => $this->acosSchemaColorForBand($from, $to),
            ];
        }

        DB::table('facebook_sbgt_rules')->updateOrInsert(
            ['key' => 'facebook_all'],
            ['rule' => json_encode(['bands' => $clean]), 'updated_at' => now(), 'created_at' => now()]
        );

        // Apply the new rule to Meta right away (queued so the save returns at once):
        // campaigns that now hit a pause band are paused, and campaigns this sheet
        // paused earlier that now get a budget are turned back on.
        $applyQueued = false;
        try {
            \App\Jobs\ApplyFacebookSbgtRuleJob::dispatch(optional($request->user())->id);
            $applyQueued = true;
        } catch (\Throwable $e) {
            Log::warning('FAAS apply-rule dispatch failed: ' . $e->getMessage());
        }

        return response()->json([
            'success'       => true,
            'rule'          => ['bands' => $clean],
            'apply_queued'  => $applyQueued,
        ]);
    }

    /**
     * Push per-campaign Sbgt values as the new `daily_budget` on Meta.
     *
     * Frontend sends `{ campaigns: [{ campaign_id, sbgt }, ...] }`.
     * For each entry we POST to:
     *
     *     https://graph.facebook.com/{v}/{campaign_id}
     *     ?access_token=…
     *     &daily_budget=<sbgt-in-account-currency-minor-units>
     *
     * Meta expects the budget in the account currency's minor unit
     * (cents for USD), so we multiply by 100. Each call is logged to
     * `meta_action_logs` for an audit trail. Campaigns whose budget
     * lives at the ad-set level will be reported as "failed" with the
     * Meta error message — the user can then either move CBO to the
     * campaign level or push to ad sets directly.
     *
     * Same intent as EbayCampaignAdsController::pushSbid() but inline
     * (no artisan command), because the source-of-truth Sbgt comes
     * from the user's uploaded sheets, not a stored value.
     */
    public function pushSbgt(Request $request)
    {
        $campaigns = $request->input('campaigns', []);
        if (! is_array($campaigns) || count($campaigns) === 0) {
            return response()->json([
                'success' => false,
                'error'   => 'Nothing to push — supply campaigns: [{campaign_id, sbgt}].',
            ], 422);
        }

        // Each campaign is one Meta API call plus a short backoff — a batch
        // of ~95 GROUP VIDEO rows can exceed the default 30–60 s PHP limit.
        $count = count($campaigns);
        set_time_limit(max(120, $count * 4));
        ignore_user_abort(true);

        $accessToken = config('services.meta.access_token');
        $apiVersion  = config('services.meta.api_version', 'v21.0');
        if (! $accessToken) {
            return response()->json([
                'success' => false,
                'error'   => 'META_ACCESS_TOKEN not configured.',
            ], 500);
        }

        $userId  = optional($request->user())->id;
        $base    = "https://graph.facebook.com/{$apiVersion}";
        $pushed  = 0;
        $paused  = 0;
        $activated = 0;
        $failed  = 0;
        $skipped = 0;
        $results = [];

        foreach ($campaigns as $row) {
            $cid  = isset($row['campaign_id']) ? trim((string) $row['campaign_id']) : '';
            $sbgt = isset($row['sbgt']) ? $row['sbgt'] : null;
            $sbgtNum = $this->parseNumeric($sbgt);
            $pause = filter_var($row['pause'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $auto = filter_var($row['auto'] ?? false, FILTER_VALIDATE_BOOLEAN);
            // Auto Push (budget match): write the budget only — never switch a campaign on.
            $budgetOnly = filter_var($row['budget_only'] ?? false, FILTER_VALIDATE_BOOLEAN);
            // A displayed Sbgt of 0 is a pause, even if the client omitted
            // the pause flag. Blank Sbgt is not zero and must not pause.
            $explicitZero = $sbgtNum !== null && $sbgtNum <= 0
                && array_key_exists('sbgt', $row)
                && $row['sbgt'] !== null
                && $row['sbgt'] !== '';
            if ($explicitZero) {
                $pause = true;
            }

            // Skip rows with no campaign id or no recommendation — these
            // are the "blank Sbgt" rows the user could see in the table.
            if ($cid === '' || ! preg_match('/^\d{6,}$/', $cid)) {
                $skipped++;
                $results[] = [
                    'campaign_id' => $cid,
                    'status'      => 'skipped',
                    'reason'      => 'Missing or invalid campaign id',
                ];
                continue;
            }
            // Archived / deleted campaigns can be neither paused nor given a budget — Meta
            // answers "This campaign has been deleted". Retrying them on every page load
            // burned thousands of API calls and tripped Meta's rate limit, which then
            // blocked the real budget pushes. Don't call Meta for them at all.
            if ($this->facebookCampaignIsGone($cid)) {
                $skipped++;
                $results[] = [
                    'campaign_id' => $cid,
                    'status'      => 'skipped',
                    'reason'      => 'Campaign is archived/deleted on Meta',
                ];
                continue;
            }
            if ($pause) {
                if ($auto && $this->facebookCampaignAlreadyPaused($cid)) {
                    $skipped++;
                    $results[] = [
                        'campaign_id' => $cid,
                        'status'      => 'skipped',
                        'sbgt'        => 0,
                        'reason'      => 'Already paused',
                    ];
                    continue;
                }
                $outcome = $this->pauseMetaCampaign($base, $accessToken, $cid, $userId);
                if ($outcome['ok']) {
                    $paused++;
                    $results[] = [
                        'campaign_id' => $cid,
                        'status'      => 'paused',
                        'sbgt'        => 0,
                    ];
                } else {
                    $failed++;
                    $results[] = [
                        'campaign_id' => $cid,
                        'status'      => 'failed',
                        'reason'      => $outcome['reason'],
                    ];
                }
                usleep(150000);
                continue;
            }
            if ($sbgtNum === null || $sbgtNum <= 0) {
                $skipped++;
                $results[] = [
                    'campaign_id' => $cid,
                    'status'      => 'skipped',
                    'reason'      => 'No Sbgt value to push',
                ];
                continue;
            }

            // Meta expects minor-unit integers (cents for USD).
            $minorUnits = (int) round($sbgtNum * 100);

            // A campaign that gets a budget from the rule should also be RUNNING: turn it
            // on in the same call (a no-op when it is already active). Archived / deleted
            // campaigns can't be switched on, so leave their status alone.
            $localStatus = strtoupper((string) DB::table('meta_campaigns')
                ->where('meta_id', $cid)->orderByDesc('synced_at')->value('status'));
            $turnOn      = ! $budgetOnly && ! in_array($localStatus, ['ARCHIVED', 'DELETED'], true);
            $wasPaused   = $localStatus === 'PAUSED';
            $payload     = ['access_token' => $accessToken, 'daily_budget' => $minorUnits];
            if ($turnOn) {
                $payload['status'] = 'ACTIVE';
            }

            try {
                $resp = \Illuminate\Support\Facades\Http::asForm()
                    ->timeout(20)
                    ->post("{$base}/{$cid}", $payload);

                $body = $resp->json() ?? [];
                $ok   = $resp->successful() && (($body['success'] ?? false) === true || isset($body['id']));

                DB::table('meta_action_logs')->insert([
                    'user_id'            => $userId ?? 0,
                    'action_type'        => 'update_budget',
                    'entity_type'        => 'campaign',
                    'entity_meta_id'     => $cid,
                    'status'             => $ok ? 'success' : 'failed',
                    'request_payload'    => json_encode(['daily_budget' => $minorUnits, 'sbgt' => $sbgtNum]
                        + ($turnOn ? ['status' => 'ACTIVE'] : [])
                        + ($budgetOnly ? ['source' => 'sbgt_auto_push'] : [])),
                    'response_payload'   => json_encode($body),
                    'error_message'      => $ok ? null : ($body['error']['message'] ?? null),
                    'meta_error_code'    => $ok ? null : (string) ($body['error']['code'] ?? ''),
                    'meta_error_message' => $ok ? null : ($body['error']['error_user_msg'] ?? $body['error']['message'] ?? null),
                    'created_at'         => now(),
                    'updated_at'         => now(),
                ]);

                if ($ok) {
                    $pushed++;
                    $results[] = [
                        'campaign_id' => $cid,
                        'status'      => 'pushed',
                        'sbgt'        => $sbgtNum,
                        'activated'   => $turnOn && $wasPaused,
                    ];
                    if ($turnOn && $wasPaused) {
                        $activated++;
                    }
                    if ($turnOn) {
                        Cache::forget('faas_sbgt_paused:' . $cid);
                    }
                    // The "Meta Bgt" column reads a 5-minute cache of live budgets.
                    Cache::forget(self::META_BUDGET_CACHE_KEY);
                    // Mirror the new budget (and status) locally so subsequent reads
                    // of meta_campaigns reflect what we just wrote.
                    DB::table('meta_campaigns')
                        ->where('meta_id', $cid)
                        ->update(['daily_budget' => $sbgtNum, 'updated_at' => now()]
                            + ($turnOn ? ['status' => 'ACTIVE', 'effective_status' => 'ACTIVE'] : []));
                } else {
                    $failed++;
                    $results[] = [
                        'campaign_id' => $cid,
                        'status'      => 'failed',
                        'reason'      => $body['error']['message'] ?? ('HTTP ' . $resp->status()),
                    ];
                }
            } catch (\Throwable $e) {
                $failed++;
                $results[] = [
                    'campaign_id' => $cid,
                    'status'      => 'failed',
                    'reason'      => $e->getMessage(),
                ];
                DB::table('meta_action_logs')->insert([
                    'user_id'        => $userId ?? 0,
                    'action_type'    => 'update_budget',
                    'entity_type'    => 'campaign',
                    'entity_meta_id' => $cid,
                    'status'         => 'failed',
                    'request_payload' => json_encode(['daily_budget' => $minorUnits, 'sbgt' => $sbgtNum]),
                    'error_message'  => $e->getMessage(),
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }

            // Small breather between calls so a long batch doesn't trip
            // Meta's rate limiter.
            usleep(150000); // 0.15 s
        }

        return response()->json([
            'success' => true,
            'pushed'  => $pushed,
            'paused'  => $paused,
            'activated' => $activated,
            'failed'  => $failed,
            'skipped' => $skipped,
            'results' => $results,
        ]);
    }

    /**
     * Pause one Meta campaign. Sbgt 0 on a matched rule band means pause,
     * not a $0 daily budget.
     *
     * @return array{ok: bool, reason: string}
     */
    private function pauseMetaCampaign(string $base, string $accessToken, string $cid, mixed $userId): array
    {
        try {
            $resp = \Illuminate\Support\Facades\Http::asForm()
                ->timeout(20)
                ->post("{$base}/{$cid}", [
                    'access_token' => $accessToken,
                    'status'       => 'PAUSED',
                ]);

            $body = $resp->json() ?? [];
            $ok   = $resp->successful() && (($body['success'] ?? false) === true || isset($body['id']));
            $reason = $ok ? '' : ($body['error']['message'] ?? ('HTTP '.$resp->status()));

            DB::table('meta_action_logs')->insert([
                'user_id'            => $userId ?? 0,
                'action_type'        => 'pause_campaign',
                'entity_type'        => 'campaign',
                'entity_meta_id'     => $cid,
                'status'             => $ok ? 'success' : 'failed',
                'request_payload'    => json_encode(['status' => 'PAUSED']),
                'response_payload'   => json_encode($body),
                'error_message'      => $ok ? null : ($body['error']['message'] ?? null),
                'meta_error_code'    => $ok ? null : (string) ($body['error']['code'] ?? ''),
                'meta_error_message' => $ok ? null : ($body['error']['error_user_msg'] ?? $body['error']['message'] ?? null),
                'created_at'         => now(),
                'updated_at'         => now(),
            ]);

            if ($ok && Schema::hasTable('meta_campaigns')) {
                DB::table('meta_campaigns')
                    ->where('meta_id', $cid)
                    ->update([
                        'status'           => 'PAUSED',
                        'effective_status' => 'PAUSED',
                        'updated_at'       => now(),
                    ]);
            }
            if ($ok) {
                Cache::put('faas_sbgt_paused:'.$cid, 1, now()->addHours(12));
            }

            return ['ok' => $ok, 'reason' => $reason];
        } catch (\Throwable $e) {
            DB::table('meta_action_logs')->insert([
                'user_id'         => $userId ?? 0,
                'action_type'     => 'pause_campaign',
                'entity_type'     => 'campaign',
                'entity_meta_id'  => $cid,
                'status'          => 'failed',
                'request_payload' => json_encode(['status' => 'PAUSED']),
                'error_message'   => $e->getMessage(),
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);

            return ['ok' => false, 'reason' => $e->getMessage()];
        }
    }

    /**
     * Skip a repeat auto-pause when Meta already has the campaign paused,
     * or when this sheet paused it in the last 12 hours and we have no
     * newer "active" status locally.
     */
    private function facebookCampaignIsGone(string $cid): bool
    {
        if (! Schema::hasTable('meta_campaigns')) {
            return false;
        }
        $status = strtoupper((string) DB::table('meta_campaigns')
            ->where('meta_id', $cid)->orderByDesc('synced_at')->value('status'));

        return in_array($status, ['ARCHIVED', 'DELETED'], true);
    }

    private function facebookCampaignAlreadyPaused(string $cid): bool
    {
        if (Schema::hasTable('meta_campaigns')) {
            $status = DB::table('meta_campaigns')->where('meta_id', $cid)->value('status');
            if (is_string($status) && $status !== '') {
                return stripos($status, 'PAUS') !== false;
            }
        }

        return Cache::has('faas_sbgt_paused:'.$cid);
    }

    /** Raw badge sums as stored per day: SUMs over the snapshot rows of one (scope, date). */
    private const BADGE_SUM_SQL = 'COUNT(*) AS n, SUM(is_active) AS active, SUM(impr) AS impr, SUM(clk) AS clk,
        SUM(spend) AS spend, SUM(sales) AS sales, SUM(sold) AS sold, SUM(sbgt) AS sbgt,
        SUM(lt_spend) AS lt_spend, SUM(lt_sales) AS lt_sales, SUM(lt_impr) AS lt_impr,
        SUM(lt_clk) AS lt_clk, SUM(lt_sold) AS lt_sold';

    /**
     * Latest snapshot day before $today, summed over the (optionally filtered) campaigns.
     * $enabled = only the campaigns that were ACTIVE that day (the "L30 Enabled" card).
     *
     * @param  list<string>  $cids
     * @return array<string, mixed>|null
     */
    private function badgePrevTotals(array $cids, string $today, bool $enabled): ?array
    {
        $q = DB::table('facebook_campaign_metric_snapshots')
            ->where('snapshot_date', '<', $today)
            ->whereNotNull('is_active');
        if ($cids) {
            $q->whereIn('campaign_id', $cids);
        }
        if ($enabled) {
            $q->where('is_active', 1);
        }
        $date = (clone $q)->max('snapshot_date');
        if (! $date) {
            return null;
        }
        $r = (clone $q)->where('snapshot_date', $date)->selectRaw(self::BADGE_SUM_SQL)->first();
        if (! $r) {
            return null;
        }
        $out = ['date' => substr((string) $date, 0, 10)];
        foreach (['n', 'active', 'impr', 'clk', 'spend', 'sales', 'sold', 'sbgt', 'lt_spend', 'lt_sales', 'lt_impr', 'lt_clk', 'lt_sold'] as $k) {
            $out[$k] = (float) ($r->{$k} ?? 0);
        }

        return $out;
    }

    /**
     * One badge value from the raw sums of a day. Same formulas (and edge rules) the
     * page uses for the live badges, so a history point equals what the badge showed.
     *
     * @param  array<string, float>  $s
     */
    private function badgeValueFromSums(string $metric, array $s): ?float
    {
        $impr = $s['impr']; $clk = $s['clk']; $spend = $s['spend']; $sales = $s['sales']; $sold = $s['sold'];
        $ltS = $s['lt_spend']; $ltR = $s['lt_sales']; $ltI = $s['lt_impr']; $ltC = $s['lt_clk']; $ltO = $s['lt_sold'];

        return match ($metric) {
            'n'       => $s['n'],
            'active'  => $s['active'],
            'impr'    => $impr,
            'clk'     => $clk,
            'spend'   => round($spend, 2),
            'sales'   => round($sales, 2),
            'sold'    => $sold,
            'sbgt'    => round($s['sbgt'], 2),
            'bid'     => $clk > 0 ? round($spend / $clk, 2) : 0.0,
            'acos'    => $spend == 0.0 ? 0.0 : ($sales == 0.0 ? 100.0 : round(($spend / $sales) * 100, 1)),
            'ctr'     => $impr > 0 ? round(($clk / $impr) * 100, 1) : 0.0,
            'cvr'     => $clk > 0 ? round(($sold / $clk) * 100, 1) : 0.0,
            'cps'     => $spend <= 0 ? 0.0 : ($sold > 0 ? round($spend / $sold, 2) : null),
            'ltspend' => round($ltS, 2),
            'ltsales' => round($ltR, 2),
            'ltacos'  => $ltS <= 0 ? 0.0 : ($ltR > 0 ? round(($ltS / $ltR) * 100, 1) : 100.0),
            'ltctr'   => $ltI > 0 ? round(($ltC / $ltI) * 100, 1) : 0.0,
            'ltsold'  => $ltO,
            'ltcvr'   => $ltC > 0 ? round(($ltO / $ltC) * 100, 1) : 0.0,
            'ltcps'   => $ltS <= 0 ? 0.0 : ($ltO > 0 ? round($ltS / $ltO, 2) : null),
            default   => null,
        };
    }

    /**
     * Returns a daily history series for one of the toolbar badges,
     * sourced from `meta_insights_daily` (which already accumulates a
     * row-per-campaign-per-day from Meta's API).
     *
     * Query params:
     *   • metric        — one of impr|clk|spend|sales|sold|acos|ctr|cvr
     *   • days          — rolling window length, default 32
     *   • campaign_ids  — optional comma-separated Meta IDs; when
     *                     supplied, only those campaigns contribute to
     *                     each day's sum (lets the chart match the
     *                     subset of rows the user is currently looking
     *                     at on the page).
     *
     * Response shape (matches the chart code on /all-marketplace-master):
     *   { metric, days, data: [{ date: 'May 19', value: 12345 }, ...] }
     */
    public function badgeHistory(Request $request)
    {
        $metric = strtolower((string) $request->input('metric', ''));
        // days=0 → "Lifetime" in the range dropdown (everything we have, capped at 3 years).
        $reqDays = (int) $request->input('days', 30);
        $days    = $reqDays === 0 ? 1095 : max(1, min(1095, $reqDays));
        $cidsCsv = (string) $request->input('campaign_ids', '');
        $cids = array_values(array_filter(array_map('trim', explode(',', $cidsCsv)), fn($v) => $v !== ''));

        // metric=tones → previous-day totals for the badge trend dots (green up /
        // red down / grey same). The L30 badges are rolling-L30 values, and each
        // snapshot row is the rolling-L30 as of the day the sheet was saved, so the
        // right comparison is the latest snapshot BEFORE today (PDT) vs the live badge.
        if ($metric === 'tones') {
            $today = now('America/Los_Angeles')->toDateString();
            $q = DB::table('facebook_campaign_metric_snapshots')->where('snapshot_date', '<', $today);
            if (! empty($cids)) {
                $q->whereIn('campaign_id', $cids);
            }
            $prevDate = (clone $q)->max('snapshot_date');
            $prev = null;
            if ($prevDate) {
                $r = (clone $q)->where('snapshot_date', $prevDate)
                    ->selectRaw('SUM(impr) AS impr, SUM(clk) AS clk, SUM(spend) AS spend,
                        SUM(sales) AS sales, SUM(sold) AS sold')
                    ->first();
                $prev = [
                    'date'  => substr((string) $prevDate, 0, 10),
                    'impr'  => (float) ($r->impr ?? 0),
                    'clk'   => (float) ($r->clk ?? 0),
                    'spend' => (float) ($r->spend ?? 0),
                    'sales' => (float) ($r->sales ?? 0),
                    'sold'  => (float) ($r->sold ?? 0),
                ];
            }
            // Previous-day totals for the badges that need the newer snapshot columns
            // (Count / Active / BGT / Lifetime …), for all campaigns and for the enabled
            // ones only. Null until the first snapshot after the migration exists.
            $prevAll = null;
            $prevEnabled = null;
            if ($this->snapshotHasBadgeColumns()) {
                $prevAll     = $this->badgePrevTotals($cids, $today, false);
                $prevEnabled = $this->badgePrevTotals($cids, $today, true);
            }
            return response()->json([
                'success' => true, 'today' => $today, 'prev' => $prev,
                'prev_all' => $prevAll, 'prev_enabled' => $prevEnabled,
            ]);
        }

        // source=daily → one value PER DAY (what the Yesterday tiles are made of),
        // from Meta's real daily insights, for the 'days' days ending yesterday (PDT).
        // The default source (below) is the rolling-L30 snapshot history that the
        // L30 badges use — a different series, so the two charts never mix.
        if ($request->input('source') === 'daily') {
            $dailyMetrics = ['impr', 'clk', 'spend', 'sales', 'sold', 'sbgt', 'acos', 'ctr', 'cvr', 'bid', 'cps'];
            if (! in_array($metric, $dailyMetrics, true)) {
                return response()->json([
                    'success' => false,
                    'error'   => "Unknown metric '$metric'. Valid: " . implode(',', $dailyMetrics),
                ], 422);
            }
            $tz   = 'America/Los_Angeles';
            $to   = now($tz)->subDay()->toDateString();
            $from = now($tz)->subDays($days)->toDateString();
            $series = [];   // date => value

            if ($metric === 'sbgt') {
                // Budget isn't in insights — it is a per-day level kept in the snapshots.
                $sq = DB::table('facebook_campaign_metric_snapshots')->whereBetween('snapshot_date', [$from, $to]);
                if (! empty($cids)) {
                    $sq->whereIn('campaign_id', $cids);
                }
                foreach ($sq->groupBy('snapshot_date')->orderBy('snapshot_date')
                    ->selectRaw('snapshot_date AS d, SUM(sbgt) AS v')->get() as $r) {
                    $series[substr((string) $r->d, 0, 10)] = round((float) $r->v, 2);
                }
            } elseif (Schema::hasTable('meta_insights_daily') && Schema::hasTable('meta_campaigns')) {
                $q = DB::table('meta_insights_daily as mid')
                    ->join('meta_campaigns as mc', function ($j) {
                        $j->on('mc.id', '=', 'mid.entity_id')->where('mid.entity_type', 'campaign');
                    })
                    ->whereBetween('mid.date_start', [$from, $to])
                    ->where('mid.breakdown_hash', md5(json_encode([])));
                if (($acctIds = $this->sheetAdAccountIds()) !== null) {
                    $q->whereIn('mc.ad_account_id', $acctIds ?: [0]);
                }
                if (! empty($cids)) {
                    $q->whereIn('mc.meta_id', $cids);
                }
                $rowsD = $q->groupBy('mid.date_start')->orderBy('mid.date_start')
                    ->selectRaw('mid.date_start AS d, SUM(mid.impressions) AS impr, SUM(mid.clicks) AS clk,
                        SUM(mid.spend) AS spend, SUM(mid.action_values) AS sales, SUM(mid.purchases) AS sold')
                    ->get();
                foreach ($rowsD as $r) {
                    $impr = (float) $r->impr; $clk = (float) $r->clk; $spend = (float) $r->spend;
                    $sales = (float) $r->sales; $sold = (float) $r->sold;
                    switch ($metric) {
                        case 'impr':  $v = $impr; break;
                        case 'clk':   $v = $clk; break;
                        case 'spend': $v = round($spend, 2); break;
                        case 'sales': $v = round($sales, 2); break;
                        case 'sold':  $v = $sold; break;
                        case 'acos':  $v = $spend == 0.0 ? 0 : ($sales == 0.0 ? 100 : round(($spend / $sales) * 100, 1)); break;
                        case 'ctr':   $v = $impr > 0 ? round(($clk / $impr) * 100, 1) : 0; break;
                        case 'cvr':   $v = $clk > 0 ? round(($sold / $clk) * 100, 1) : 0; break;
                        case 'bid':   $v = $clk > 0 ? round($spend / $clk, 2) : 0; break;
                        case 'cps':   $v = $sold > 0 ? round($spend / $sold, 2) : 0; break;
                        default:      $v = 0;
                    }
                    $series[substr((string) $r->d, 0, 10)] = $v;
                }
            }

            $out = [];
            foreach ($series as $d => $v) {
                $out[] = ['date' => date('M d', strtotime($d)), 'full_date' => $d, 'value' => $v];
            }
            return response()->json(['success' => true, 'metric' => $metric, 'source' => 'daily',
                                     'days' => $days, 'data' => $out]);
        }

        // Rolling history of the L30 Enabled / L30 All badges that the original series
        // can't express: the enabled-only scope and Count / Active / Avg bid / CPS /
        // Lifetime badges. Built from the same per-campaign daily snapshots (rows saved
        // from the migration on carry is_active + lifetime totals).
        $scope = $request->input('scope') === 'enabled' ? 'enabled' : 'all';
        $badgeOnly = ['n', 'active', 'bid', 'cps', 'ltspend', 'ltsales', 'ltacos', 'ltctr', 'ltsold', 'ltcvr', 'ltcps'];
        if ($scope === 'enabled' || in_array($metric, $badgeOnly, true)) {
            $valid = array_merge(['impr', 'clk', 'spend', 'sales', 'sold', 'sbgt', 'acos', 'ctr', 'cvr'], $badgeOnly);
            if (! in_array($metric, $valid, true)) {
                return response()->json([
                    'success' => false,
                    'error'   => "Unknown metric '$metric'. Valid: " . implode(',', $valid),
                ], 422);
            }
            if (! $this->snapshotHasBadgeColumns()) {
                return response()->json(['success' => true, 'metric' => $metric, 'scope' => $scope, 'days' => $days, 'data' => []]);
            }
            $bq = DB::table('facebook_campaign_metric_snapshots')
                ->where('snapshot_date', '>=', now()->subDays($days)->toDateString())
                ->whereNotNull('is_active');
            if (! empty($cids)) {
                $bq->whereIn('campaign_id', $cids);
            }
            if ($scope === 'enabled') {
                $bq->where('is_active', 1);
            }
            $out = [];
            foreach ($bq->groupBy('snapshot_date')->orderBy('snapshot_date')
                ->selectRaw('snapshot_date, ' . self::BADGE_SUM_SQL)->get() as $r) {
                $sums = [];
                foreach (['n', 'active', 'impr', 'clk', 'spend', 'sales', 'sold', 'sbgt', 'lt_spend', 'lt_sales', 'lt_impr', 'lt_clk', 'lt_sold'] as $k) {
                    $sums[$k] = (float) ($r->{$k} ?? 0);
                }
                $v = $this->badgeValueFromSums($metric, $sums);
                if ($v === null) {
                    continue; // e.g. CPS on a day with spend but no sale — no value to plot
                }
                $d = substr((string) $r->snapshot_date, 0, 10);
                $out[] = ['date' => date('M d', strtotime($d)), 'full_date' => $d, 'value' => $v];
            }

            return response()->json(['success' => true, 'metric' => $metric, 'scope' => $scope, 'days' => $days, 'data' => $out]);
        }

        $allowed = ['impr', 'clk', 'spend', 'sales', 'sold', 'sbgt', 'acos', 'ctr', 'cvr'];
        if (! in_array($metric, $allowed, true)) {
            return response()->json([
                'success' => false,
                'error'   => "Unknown metric '$metric'. Valid: " . implode(',', $allowed),
            ], 422);
        }

        // Aggregate the per-campaign daily snapshot table by date so
        // the chart's daily values exactly match the rollup the user
        // sees on the badges.
        $base = DB::table('facebook_campaign_metric_snapshots')
            ->where('snapshot_date', '>=', now()->subDays($days)->toDateString());
        if (! empty($cids)) {
            $base->whereIn('campaign_id', $cids);
        }
        $rows = $base->groupBy('snapshot_date')
            ->orderBy('snapshot_date')
            ->selectRaw('snapshot_date,
                SUM(impr)  AS impr,
                SUM(clk)   AS clk,
                SUM(spend) AS spend,
                SUM(sales) AS sales,
                SUM(sold)  AS sold,
                SUM(sbgt)  AS sbgt')
            ->get();

        $data = [];
        foreach ($rows as $r) {
            $impr  = (float) $r->impr;
            $clk   = (float) $r->clk;
            $spend = (float) $r->spend;
            $sales = (float) $r->sales;
            $sold  = (float) $r->sold;
            $sbgt  = (float) $r->sbgt;

            switch ($metric) {
                case 'impr':  $value = $impr;             break;
                case 'clk':   $value = $clk;              break;
                case 'spend': $value = round($spend, 2);  break;
                case 'sales': $value = round($sales, 2);  break;
                case 'sold':  $value = $sold;             break;
                case 'sbgt':  $value = round($sbgt, 2);   break;
                case 'acos':
                    // Apply the same edge-case rules as the column.
                    if ($spend == 0.0)    { $value = 0; }
                    elseif ($sales == 0.0) { $value = 100; }
                    else                   { $value = round(($spend / $sales) * 100, 1); }
                    break;
                case 'ctr':   $value = $impr  > 0 ? round(($clk  / $impr)  * 100, 1) : 0; break;
                case 'cvr':   $value = $clk   > 0 ? round(($sold / $clk)   * 100, 1) : 0; break;
                default:      $value = 0;
            }

            $data[] = [
                'date'  => date('M d', strtotime($r->snapshot_date)),
                'value' => $value,
            ];
        }

        return response()->json([
            'success' => true,
            'metric'  => $metric,
            'days'    => $days,
            'data'    => $data,
        ]);
    }

    /**
     * Yesterday + last-7-days totals for the Yesterday / Projected summary
     * cards. Built from the daily per-campaign snapshot table (same source
     * as badgeHistory), limited to the campaigns currently visible.
     *
     * l7 is the sum of the 7 days ending yesterday; `l7_days` is how many of
     * those days actually have a snapshot so the client can average correctly
     * while history is still building up.
     */
    public function periodStats(Request $request)
    {
        $cids = $request->input('campaign_ids', []);
        if (is_string($cids)) {
            $cids = explode(',', $cids);
        }
        $cids = array_values(array_filter(array_map(
            fn ($v) => trim((string) $v),
            (array) $cids
        ), fn ($v) => $v !== ''));

        // "Yesterday" is the calendar day before today in PDT/PST. config('app.timezone')
        // is America/Los_Angeles, but pin it here so a config change can't shift the day.
        $tz        = 'America/Los_Angeles';
        $yesterday = now($tz)->subDay()->toDateString();
        $from      = now($tz)->subDays(7)->toDateString();   // 7 days ending yesterday

        // The snapshot table stores the sheet's *rolling L30* values stamped with the
        // date the sheet was opened, so it can NOT be used for a single day's numbers
        // (it made "Yesterday" ≈ the whole L30 total). Real per-day figures live in
        // meta_insights_daily (one row per campaign per day, Meta account day = PDT).
        $perDay = [];   // date => [impr, clk, spend, sales, sold, sbgt]
        $blank  = ['impr' => 0.0, 'clk' => 0.0, 'spend' => 0.0, 'sales' => 0.0, 'sold' => 0.0, 'sbgt' => 0.0];

        // Why the cards can be blank — surfaced to the UI so it never shows a bare "—".
        $diag = ['reason' => null, 'latest_insight_date' => null, 'matched_campaigns' => null];

        try {
        if (! Schema::hasTable('meta_insights_daily') || ! Schema::hasTable('meta_campaigns')) {
            $diag['reason'] = 'Meta insights tables are missing on this server.';
        } else {
            $diag['latest_insight_date'] = DB::table('meta_insights_daily')
                ->where('entity_type', 'campaign')
                ->where('breakdown_hash', md5(json_encode([])))
                ->max('date_start');
            $diag['matched_campaigns'] = empty($cids)
                ? null
                : DB::table('meta_campaigns')->whereIn('meta_id', $cids)
                    ->when(($acctIds = $this->sheetAdAccountIds()) !== null, fn ($q) => $q->whereIn('ad_account_id', $acctIds ?: [0]))
                    ->count();
        }

        if (Schema::hasTable('meta_insights_daily') && Schema::hasTable('meta_campaigns')) {
            $ins = DB::table('meta_insights_daily as mid')
                ->join('meta_campaigns as mc', function ($j) {
                    $j->on('mc.id', '=', 'mid.entity_id')->where('mid.entity_type', 'campaign');
                })
                ->whereBetween('mid.date_start', [$from, $yesterday])
                ->where('mid.breakdown_hash', md5(json_encode([])));
            if (($acctIds = $this->sheetAdAccountIds()) !== null) {
                $ins->whereIn('mc.ad_account_id', $acctIds ?: [0]);
            }
            if (! empty($cids)) {
                $ins->whereIn('mc.meta_id', $cids);
            }
            $insRows = $ins->groupBy('mid.date_start')
                ->selectRaw('mid.date_start AS d,
                    SUM(mid.impressions) AS impr, SUM(mid.clicks) AS clk, SUM(mid.spend) AS spend,
                    SUM(mid.action_values) AS sales, SUM(mid.purchases) AS sold')
                ->get();
            foreach ($insRows as $r) {
                $d = substr((string) $r->d, 0, 10);
                $perDay[$d] = array_merge($blank, [
                    'impr'  => (float) $r->impr,
                    'clk'   => (float) $r->clk,
                    'spend' => (float) $r->spend,
                    'sales' => (float) $r->sales,
                    'sold'  => (float) $r->sold,
                ]);
            }
        }
        } catch (\Throwable $e) {
            Log::error('FAAS periodStats insights query failed: ' . $e->getMessage());
            $perDay = [];
            $diag['reason'] = 'Insights query failed on the server: ' . Str::limit($e->getMessage(), 160);
        }

        // Daily budget (Sbgt) isn't in insights; it is a per-day level, so the
        // snapshot value is the right source for it.
        $sq = DB::table('facebook_campaign_metric_snapshots')
            ->whereBetween('snapshot_date', [$from, $yesterday]);
        if (! empty($cids)) {
            $sq->whereIn('campaign_id', $cids);
        }
        foreach ($sq->groupBy('snapshot_date')->selectRaw('snapshot_date, SUM(sbgt) AS sbgt')->get() as $r) {
            $d = substr((string) $r->snapshot_date, 0, 10);
            if (isset($perDay[$d])) {
                $perDay[$d]['sbgt'] = (float) $r->sbgt;
            }
        }

        $l7 = $blank;
        foreach ($perDay as $vals) {
            foreach ($vals as $k => $v) {
                $l7[$k] += $v;
            }
        }

        if ($diag['reason'] === null && ! isset($perDay[$yesterday])) {
            if ($diag['latest_insight_date'] === null) {
                $diag['reason'] = 'No campaign-level Meta daily insights are synced at all (meta_insights_daily is empty).';
            } elseif ($diag['matched_campaigns'] === 0) {
                $diag['reason'] = 'None of the visible campaign IDs exist in meta_campaigns, so no daily insights can be matched.';
            } elseif ($diag['latest_insight_date'] < $yesterday) {
                $diag['reason'] = 'Meta daily insights are only synced up to ' . $diag['latest_insight_date']
                    . ' (yesterday PDT is ' . $yesterday . '). The sync is not saving data — most often the Meta access token '
                    . 'has expired (check storage/logs for "Error validating access token"); renew it, then run '
                    . 'php artisan meta-ads:sync --insights-only --from=<date> --to=' . $yesterday;
            } else {
                $diag['reason'] = 'Meta has no insight rows for the visible campaigns on ' . $yesterday . '.';
            }
        }

        return response()->json([
            'success'        => true,
            'diag'           => $diag,
            'yesterday_date' => $yesterday,
            'yesterday'      => $perDay[$yesterday] ?? null,   // null when no insights for yesterday
            // Day before yesterday — lets the Yesterday tiles paint their trend dot
            // (yesterday vs previous day) without another request.
            'day_before'     => $perDay[now($tz)->subDays(2)->toDateString()] ?? null,
            'day_before_date' => now($tz)->subDays(2)->toDateString(),
            'l7'             => $perDay ? $l7 : null,
            'l7_days'        => count($perDay),
        ]);
    }

    /**
     * Render a resolved-source value using the column's formatter:
     *   • 'int' — round to integer, preserving "$" prefix and "%" suffix
     *             when the original value carried them. Non-numeric inputs
     *             pass through unchanged.
     */
    private function applyFormatter($value, string $formatter): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        $n = $this->parseNumeric($value);
        if ($n === null) return (string) $value;

        switch ($formatter) {
            case 'int':
                $orig   = is_string($value) ? $value : (string) $value;
                $prefix = (strpos($orig, '$') !== false) ? '$' : '';
                $suffix = (strpos($orig, '%') !== false) ? '%' : '';
                return $prefix . number_format(round($n)) . $suffix;
            case 'usd_int':
                // Always prefixes "$" regardless of whether the source
                // value already contained one — used for Meta exports
                // that ship "Amount spent (USD)" as a bare number.
                return '$' . number_format(round($n));
            case 'usd_2':
                // Same as usd_int but keeps the cents, so SPEND equals Ads Manager.
                return '$' . number_format($n, 2);
            default:
                return (string) $value;
        }
    }

    /**
     * Parse a metric value into a float, tolerating Shopify-style decoration
     * ("$232.19", "1,000.92", "4.49%", em-dashes "—" / "-"). Returns null
     * when the input has no usable digits.
     */
    private function parseNumeric($v): ?float
    {
        if ($v === null) return null;
        if (is_int($v) || is_float($v)) return (float) $v;
        $s = trim((string) $v);
        if ($s === '' || $s === '—' || $s === '-' || $s === 'N/A') return null;
        $s = preg_replace('/[^\d.\-]/', '', $s) ?? '';
        if ($s === '' || $s === '-' || $s === '.') return null;
        return (float) $s;
    }

    /**
     * Build a `lowercase(trim(Campaign name)) → Campaign ID` lookup from
     * the rows of one batch (typically the Campaign batch). Used by the
     * merger as a fallback so sheets that omit Campaign ID can still be
     * joined when their Campaign name matches a known campaign.
     *
     * @return array<string, string>
     */
    private function buildNameToCidLookup(?string $batchId): array
    {
        if (! $batchId) return [];

        $rows = FacebookAllAdsSheet::query()
            ->where('import_batch_id', $batchId)
            ->get(['row_data']);

        $map = [];
        foreach ($rows as $r) {
            $rd = (array) ($r->row_data ?? []);
            $cleaned = array_filter(
                $rd,
                fn($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $cid  = $this->findCampaignId($cleaned);
            $name = $cleaned['Campaign name'] ?? null;
            if ($cid && is_string($name) && trim($name) !== '') {
                $key = mb_strtolower(trim($name));
                if (! isset($map[$key])) {
                    $map[$key] = $cid;
                }
            }
        }
        return $map;
    }

    /**
     * Locate the Campaign ID column inside a row.
     *
     * Recognises three column-name conventions (all case-insensitive):
     *   • "Campaign ID" / "CAMPAIGN ID" / "campaign_id"   — Campaign list,
     *     Meta Spend, Meta Sales-objective exports.
     *   • "Campaign activities"                            — Shopify
     *     Attribution export. The cell value here is the Meta campaign id
     *     (e.g. "120247090510380496"). Falsy values like "(No name)" or
     *     "{{campaign_name}}" are skipped so they don't pollute the merge.
     */
    /**
     * B2B / B2C for a row: the saved tag, otherwise the sheet column of the
     * same name, otherwise a single B2B or B2C token in the campaign name.
     *
     * @param  array<string, mixed>  $rowData
     */
    private function normalizeB2bFilter(?string $raw): ?string
    {
        $key = FacebookAllAdsSheet::normalizeAdTypeName((string) $raw);
        if ($key === '') {
            return null;
        }

        return in_array($key, FacebookB2bB2cOption::options(), true) ? $key : null;
    }

    private function resolvedB2bB2c(?string $stored, array $rowData): ?string
    {
        return FacebookAllAdsSheet::resolveB2bB2c($stored, $rowData);
    }

    private function isB2bB2cHeader(string $key): bool
    {
        return FacebookAllAdsSheet::isB2bB2cHeader($key);
    }

    /**
     * Keep the uploaded sheet cell in step with the dropdown.
     *
     * @param  array<string, mixed>  $rowData
     * @return array<string, mixed>
     */
    private function writeB2bIntoRowData(array $rowData, ?string $value): array
    {
        $key = null;
        foreach (array_keys($rowData) as $k) {
            if ($this->isB2bB2cHeader((string) $k)) {
                $key = (string) $k;
                break;
            }
        }
        $key ??= 'B2B / B2C';

        if ($value === null || $value === '') {
            unset($rowData[$key]);
        } else {
            $rowData[$key] = $value;
        }

        return $rowData;
    }

    private function findCampaignId(array $rowData): ?string
    {
        foreach ($rowData as $key => $value) {
            $k = trim((string) $key);
            if (preg_match('/^campaign[\s_]?id$/i', $k)
                || preg_match('/^campaign\s+activities$/i', $k)
                || preg_match('/^marketing\s+campaign$/i', $k)) {
                $clean = trim((string) $value);
                if ($clean === '') continue;
                // Skip the obvious non-id markers Shopify emits.
                $low = mb_strtolower($clean);
                if ($low === '(no name)' || $low === '{{campaign_name}}') continue;
                // Only treat numeric ids as canonical (15+ digits is the
                // shape of a Meta campaign meta_id). Falls back to the raw
                // value if the user actually used names as ids.
                return $clean;
            }
        }
        return null;
    }

    /**
     * All Campaign IDs in a batch, grouped by digit-length so a rounded
     * ID (see resolveRoundedCid) can be matched back to the real one.
     *
     * @return array<int, array<int, string>>  length => [cid, ...]
     */
    private function buildCampaignIdsByLength(?string $batchId): array
    {
        if (! $batchId) return [];

        $out = [];
        $rows = FacebookAllAdsSheet::query()
            ->where('import_batch_id', $batchId)
            ->get(['row_data']);
        foreach ($rows as $r) {
            $rd = (array) ($r->row_data ?? []);
            $cleaned = array_filter(
                $rd,
                fn($_, $k) => ! str_starts_with($k, '__'),
                ARRAY_FILTER_USE_BOTH
            );
            $cid = $this->findCampaignId($cleaned);
            if ($cid !== null && ctype_digit($cid)) {
                $out[strlen($cid)][$cid] = $cid;
            }
        }
        return array_map('array_values', $out);
    }

    /**
     * Excel / CSV round-trips turn long Meta ids into scientific notation
     * ("1.2025517862028E+17") or zero-padded numbers ("120255178620280000")
     * and drop the trailing digits, so an id in one sheet no longer equals the
     * same campaign's id in another ("120255178620280496"). Map such a value
     * to the single Campaign id with the same length and leading digits.
     * Returns the input unchanged when no unique match exists.
     *
     * @param array<int, array<int, string>> $idsByLength
     */
    private function resolveRoundedCid(string $cid, array $idsByLength, array $nameToCid = [], ?string $name = null): string
    {
        $cid = trim($cid);
        if (preg_match('/^(\d+)(?:\.(\d+))?e\+?(\d+)$/i', $cid, $m)) {
            // Scientific notation: keep the digits Excel kept.
            $length = (int) $m[3] + strlen($m[1]);
            $prefix = rtrim($m[1] . ($m[2] ?? ''), '0');
        } elseif (ctype_digit($cid) && strlen($cid) >= 16) {
            // Plain digits, but possibly one side was rounded by Excel (it keeps
            // 15 significant digits: ...480496 became ...480000). Exact ids win.
            if (isset($idsByLength[strlen($cid)]) && in_array($cid, $idsByLength[strlen($cid)], true)) {
                return $cid;
            }
            $length = strlen($cid);
            $prefix = substr($cid, 0, 15);
        } else {
            return $cid;
        }
        if ($prefix === '' || ! isset($idsByLength[$length])) {
            return $cid;
        }

        $matches = array_values(array_filter(
            $idsByLength[$length],
            fn($id) => str_starts_with($id, $prefix)
        ));
        if (count($matches) === 1) {
            return $matches[0];
        }
        // Several candidates → let the campaign name break the tie.
        if (count($matches) > 1 && $name !== null && trim($name) !== '') {
            $byName = $nameToCid[mb_strtolower(trim($name))] ?? null;
            if ($byName !== null && in_array($byName, $matches, true)) {
                return $byName;
            }
        }
        return $cid;
    }

    /**
     * Build the sheet's Campaign list straight from the Meta API tables
     * (meta_campaigns, filled by the meta-ads sync) instead of an Excel upload.
     *
     * Writes a new "campaign" batch (Campaign name / Campaign ID / Link) and drops
     * the previous campaign batch, exactly like an upload does. Ad Type, CH,
     * B2B/B2C tags and the Link column are carried over by Campaign ID so nothing
     * the user entered is lost. Spend / Impr / Clk / Status / Sales / Lifetime
     * are then filled live from the APIs by getMergedView().
     *
     * Does nothing (and keeps the current list) when meta_campaigns is empty.
     *
     * @return array{success: bool, message: string, imported: int, replaced: int}
     */
    public function syncCampaignBatchFromApi(bool $fresh = false): array
    {
        // $fresh = true: wipe every old row (all batches) and keep ONLY what the API
        // returns; tags are still carried over by Campaign ID, read before the wipe.
        if (! Schema::hasTable('meta_campaigns')) {
            return ['success' => false, 'message' => 'meta_campaigns table is missing.', 'imported' => 0, 'replaced' => 0];
        }

        // One row per Meta campaign id (meta_campaigns can hold copies) — newest sync wins.
        // Only the sheet's ad account (config services.meta.sheet_ad_account_id).
        $accountIds = $this->sheetAdAccountIds();
        $camps = [];
        foreach (DB::table('meta_campaigns')
            ->whereNotNull('meta_id')
            ->when($accountIds !== null, fn ($q) => $q->whereIn('ad_account_id', $accountIds ?: [0]))
            ->orderByDesc('synced_at')
            ->orderByDesc('id')
            ->get(['meta_id', 'name', 'status', 'effective_status']) as $c) {
            $cid = trim((string) $c->meta_id);
            if (! preg_match('/^\d{6,}$/', $cid) || isset($camps[$cid])) {
                continue;
            }
            $raw = strtoupper(trim((string) ($c->effective_status ?: $c->status)));
            if ($raw === 'DELETED') {
                continue;
            }
            $camps[$cid] = trim((string) $c->name);
        }

        if ($camps === []) {
            return ['success' => false, 'message' => 'No campaigns in meta_campaigns; kept the current list.', 'imported' => 0, 'replaced' => 0];
        }

        // Carry-over maps, read BEFORE the previous campaign batch is dropped.
        $prevAdTypeByCid = $this->buildAdTypeCarryMap();
        $prevChByCid     = $this->buildChCarryMap();
        $prevB2bByCid    = $this->buildB2bB2cCarryMap();
        $prevCreatorByCid = $this->buildCreatorCarryMap();

        // Campaign ids that belong to OTHER ad accounts: their old sheet rows must
        // not be re-inserted by the "keep rows the API doesn't have" step below.
        $otherAccountCids = [];
        if ($accountIds !== null) {
            foreach (DB::table('meta_campaigns')
                ->whereNotNull('meta_id')
                ->whereNotIn('ad_account_id', $accountIds ?: [0])
                ->pluck('meta_id') as $mid) {
                $otherAccountCids[trim((string) $mid)] = true;
            }
        }

        $linkByCid = [];
        // Rows of the previous Campaign list whose campaign Meta's tables don't
        // have (yet). They are re-inserted untouched so the sync never drops a
        // campaign or its tags — it only adds / refreshes from the API.
        $keepRows = [];
        $prevCampaignBatch = $this->latestBatchPerType()['campaign'] ?? null;
        if ($prevCampaignBatch) {
            foreach (FacebookAllAdsSheet::where('import_batch_id', $prevCampaignBatch)->get(['row_data', 'ad_type', 'ch', 'b2b_b2c', 'creator']) as $pr) {
                $rd   = array_filter($pr->row_data ?? [], fn ($_, $k) => ! str_starts_with((string) $k, '__'), ARRAY_FILTER_USE_BOTH);
                $pcid = $this->findCampaignId($rd);
                $link = trim((string) ($rd['Link'] ?? $rd['link'] ?? $rd['URL'] ?? $rd['Url'] ?? $rd['url'] ?? ''));
                if ($pcid !== null && $pcid !== '' && $link !== '') {
                    $linkByCid[$pcid] = $link;
                }
                if (! $fresh && ($pcid === null || $pcid === '' || (! isset($camps[$pcid]) && ! isset($otherAccountCids[$pcid])))) {
                    $keepRows[] = $pr;
                }
            }
        }

        $batchId = (string) \Illuminate\Support\Str::uuid();
        $imported = 0;
        $replaced = 0;

        DB::beginTransaction();
        try {
            $i = 0;
            foreach ($camps as $cid => $name) {
                $assoc = [
                    '__upload_type' => 'campaign',
                    'Campaign name' => $name,
                    'Campaign ID'   => (string) $cid,
                ];
                if (isset($linkByCid[$cid])) {
                    $assoc['Link'] = $linkByCid[$cid];
                }

                FacebookAllAdsSheet::create([
                    'import_batch_id' => $batchId,
                    'source_filename' => 'Meta API sync',
                    'row_index'       => 2 + $i++,
                    'row_data'        => $assoc,
                    'ad_type'         => $prevAdTypeByCid[$cid] ?? null,
                    'ch'              => $prevChByCid[$cid] ?? null,
                    'b2b_b2c'         => $prevB2bByCid[$cid] ?? null,
                    'creator'         => $prevCreatorByCid[$cid] ?? null,
                    'uploaded_by'     => null,
                ]);
                $imported++;
            }

            foreach ($keepRows as $kr) {
                FacebookAllAdsSheet::create([
                    'import_batch_id' => $batchId,
                    'source_filename' => 'Meta API sync',
                    'row_index'       => 2 + $i++,
                    'row_data'        => $kr->row_data,
                    'ad_type'         => $kr->ad_type,
                    'ch'              => $kr->ch,
                    'b2b_b2c'         => $kr->b2b_b2c,
                    'creator'         => $kr->creator,
                    'uploaded_by'     => null,
                ]);
                $imported++;
            }

            $replaced = $fresh
                ? FacebookAllAdsSheet::query()->where('import_batch_id', '!=', $batchId)->delete()
                : $this->deleteOlderBatchesOfType('campaign', $batchId);
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('FAAS campaign sync from API failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'Failed: ' . $e->getMessage(), 'imported' => 0, 'replaced' => 0];
        }

        return [
            'success'  => true,
            'message'  => "Campaign list rebuilt from Meta API: {$imported} campaign(s), replaced {$replaced} old row(s).",
            'imported' => $imported,
            'replaced' => $replaced,
        ];
    }

    /**
     * Walk recent batches and return ['campaign'=>batchId, 'spend'=>batchId]
     * — i.e. the most recent batch of each upload_type. Falls back to header
     * detection for legacy batches that pre-date the `__upload_type` tag.
     *
     * @return array<string, string>
     */
    private function latestBatchPerType(): array
    {
        $batches = FacebookAllAdsSheet::query()
            ->select('import_batch_id', DB::raw('MIN(id) as first_id'))
            ->groupBy('import_batch_id')
            ->orderByDesc(DB::raw('MIN(id)'))
            ->limit(50)
            ->get();

        if ($batches->isEmpty()) return [];

        $firstIds  = $batches->pluck('first_id')->all();
        $firstRows = FacebookAllAdsSheet::whereIn('id', $firstIds)
            ->pluck('row_data', 'id');

        $latestByType = [];
        foreach ($batches as $b) {
            $rd   = $firstRows[$b->first_id] ?? null;
            if (! is_array($rd)) continue;

            $type = $rd['__upload_type'] ?? null;
            if (! $type) {
                // Legacy batch — sniff from headers.
                $headers = array_keys(array_filter(
                    $rd,
                    fn($_, $k) => ! str_starts_with($k, '__'),
                    ARRAY_FILTER_USE_BOTH
                ));
                $type = $this->detectFormat($headers);
            }
            if ($type && in_array($type, self::UPLOAD_TYPES, true)
                && ! isset($latestByType[$type])) {
                $latestByType[$type] = $b->import_batch_id;
            }
        }
        return $latestByType;
    }

    /**
     * Add a Type to the dropdown. Built-ins (WHOLESALE, DROPSHIP, …) are
     * returned as-is; anything new is stored in facebook_ad_types.
     */
    public function storeAdType(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:32'],
        ]);

        $name = FacebookAllAdsSheet::normalizeAdTypeName($data['name']);
        if ($name === '' || ! preg_match('/^[A-Z0-9][A-Z0-9 \-]{0,31}$/', $name)) {
            return response()->json([
                'success' => false,
                'message' => 'Type must be 1–32 letters, numbers, spaces, or hyphens.',
            ], 422);
        }

        if (! in_array($name, FacebookAllAdsSheet::allAdTypes(), true)) {
            FacebookAdType::firstOrCreate(['name' => $name]);
        }

        return response()->json([
            'success'  => true,
            'ad_type'  => $name,
            'ad_types' => FacebookAllAdsSheet::allAdTypes(),
        ]);
    }

    /**
     * Add a B2B / B2C dropdown option. Built-ins and existing names are
     * returned as-is so the same option is never stored twice.
     */
    public function storeB2bB2cOption(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:32'],
        ]);

        $name = FacebookAllAdsSheet::normalizeAdTypeName($data['name']);
        if ($name === '' || ! preg_match('/^[A-Z0-9][A-Z0-9 \-]{0,31}$/', $name)) {
            return response()->json([
                'success' => false,
                'message' => 'Option must be 1–32 letters, numbers, spaces, or hyphens.',
            ], 422);
        }

        $existing = FacebookB2bB2cOption::options();
        if (! in_array($name, $existing, true)) {
            try {
                FacebookB2bB2cOption::firstOrCreate(['name' => $name]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Another request stored the same name first.
            }
        }

        return response()->json([
            'success' => true,
            'b2b_b2c' => $name,
            'options' => FacebookB2bB2cOption::options(),
        ]);
    }

    /**
     * Saved tags for the sheet. Defaults (Drum Throne, Music Store) are
     * created here when they are missing, so every ads page shares one list.
     */
    public function sheetTags()
    {
        return response()->json([
            'success' => true,
            'tags'    => FacebookSheetTag::catalog(),
        ]);
    }

    public function storeSheetTag(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:48'],
        ]);

        $name = FacebookSheetTag::normalizeName($data['name']);
        if (! FacebookSheetTag::isValidName($name)) {
            return response()->json([
                'success' => false,
                'message' => 'Tag must be 1–48 letters, numbers, spaces, hyphens, or apostrophes.',
            ], 422);
        }

        $key = FacebookSheetTag::nameKey($name);
        $existing = FacebookSheetTag::query()->where('name_key', $key)->first();
        if (! $existing) {
            try {
                FacebookSheetTag::query()->create([
                    'name'       => $name,
                    'name_key'   => $key,
                    'is_default' => false,
                ]);
            } catch (\Illuminate\Database\QueryException $e) {
                // Another request stored the same name first.
            }
        }

        $saved = FacebookSheetTag::query()->where('name_key', $key)->first();

        return response()->json([
            'success'   => true,
            'duplicate' => $existing !== null,
            'message'   => $existing ? 'That tag is already saved.' : null,
            'tag'       => $saved ? [
                'id'         => (int) $saved->id,
                'name'       => (string) $saved->name,
                'is_default' => (bool) $saved->is_default,
            ] : null,
            'tags'      => FacebookSheetTag::catalog(),
        ]);
    }

    /** Save the editable "Req" number of one tag (Tags filter table). */
    public function updateSheetTagReq(Request $request, int $id)
    {
        $tag = FacebookSheetTag::query()->findOrFail($id);
        $data = $request->validate([
            'req'     => ['required', 'integer', 'min:0', 'max:1000000'],
            // Set → the Req of that creator's own Tags filter (kept apart from the general Req).
            'creator' => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Models\FacebookAllAdsSheet::CREATOR_OPTIONS)],
        ]);

        if (! empty($data['creator'])) {
            if (! Schema::hasTable('facebook_sheet_tag_creator_reqs')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Run php artisan migrate to enable per-creator Req.',
                ], 422);
            }
            $where = DB::table('facebook_sheet_tag_creator_reqs')
                ->where('tag_id', (int) $tag->id)
                ->where('creator', $data['creator']);
            if ($where->exists()) {
                $where->update(['req' => (int) $data['req'], 'updated_at' => now()]);
            } else {
                DB::table('facebook_sheet_tag_creator_reqs')->insert([
                    'tag_id'     => (int) $tag->id,
                    'creator'    => $data['creator'],
                    'req'        => (int) $data['req'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return response()->json([
                'success' => true,
                'tag'     => ['id' => (int) $tag->id, 'creator' => $data['creator'], 'req' => (int) $data['req']],
            ]);
        }

        if (! Schema::hasColumn('facebook_sheet_tags', 'req')) {
            return response()->json([
                'success' => false,
                'message' => 'Run php artisan migrate to enable Req.',
            ], 422);
        }

        $tag->req = (int) $data['req'];
        $tag->save();

        return response()->json([
            'success' => true,
            'tag'     => ['id' => (int) $tag->id, 'req' => (int) $tag->req],
        ]);
    }

    public function updateSheetTag(Request $request, int $id)
    {
        $tag = FacebookSheetTag::query()->findOrFail($id);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:48'],
        ]);

        $name = FacebookSheetTag::normalizeName($data['name']);
        if (! FacebookSheetTag::isValidName($name)) {
            return response()->json([
                'success' => false,
                'message' => 'Tag must be 1–48 letters, numbers, spaces, hyphens, or apostrophes.',
            ], 422);
        }

        $key = FacebookSheetTag::nameKey($name);
        $clash = FacebookSheetTag::query()
            ->where('name_key', $key)
            ->where('id', '!=', $tag->id)
            ->exists();
        if ($clash) {
            return response()->json([
                'success' => false,
                'message' => 'That tag already exists.',
            ], 422);
        }

        $previous = $tag->name;
        $tag->name = $name;
        $tag->name_key = $key;
        $tag->save();

        return response()->json([
            'success'  => true,
            'previous' => $previous,
            'tag'      => [
                'id'         => (int) $tag->id,
                'name'       => (string) $tag->name,
                'is_default' => (bool) $tag->is_default,
            ],
            'tags'     => FacebookSheetTag::catalog(),
        ]);
    }

    public function destroySheetTag(int $id)
    {
        $tag = FacebookSheetTag::query()->find($id);
        if (! $tag) {
            return response()->json([
                'success' => true,
                'tags'    => FacebookSheetTag::catalog(),
            ]);
        }

        if ($tag->is_default || $tag->default_key) {
            return response()->json([
                'success' => false,
                'message' => $tag->name.' is a default tag and stays available. Rename it if the label should change.',
                'tags'    => FacebookSheetTag::catalog(),
            ], 422);
        }

        $name = $tag->name;
        $tag->delete();

        return response()->json([
            'success' => true,
            'removed' => $name,
            'tags'    => FacebookSheetTag::catalog(),
        ]);
    }

    /**
     * Replace the tags on one campaign. Names must already exist in the
     * catalog so a campaign cannot invent a tag that the other sections
     * do not know about. An empty list clears the campaign.
     */
    public function assignSheetTags(Request $request)
    {
        $data = $request->validate([
            'campaign_id' => ['required', 'string', 'max:64'],
            'tags'        => ['present', 'array', 'max:30'],
            'tags.*'      => ['string', 'max:48'],
        ]);

        $cid = trim($data['campaign_id']);
        if (! preg_match('/^\d{6,}$/', $cid)) {
            return response()->json([
                'success' => false,
                'message' => 'This row has no campaign id, so a tag cannot be saved on it.',
            ], 422);
        }

        $wanted = [];
        foreach ($data['tags'] as $raw) {
            $name = FacebookSheetTag::normalizeName((string) $raw);
            if ($name === '') {
                continue;
            }
            $wanted[FacebookSheetTag::nameKey($name)] = true;
        }

        $found = $wanted === []
            ? collect()
            : FacebookSheetTag::query()->whereIn('name_key', array_keys($wanted))->get();
        if ($found->count() !== count($wanted)) {
            return response()->json([
                'success' => false,
                'message' => 'Choose tags from the saved list.',
            ], 422);
        }

        DB::transaction(function () use ($cid, $found) {
            FacebookCampaignSheetTag::query()->where('campaign_id', $cid)->delete();
            foreach ($found as $tag) {
                FacebookCampaignSheetTag::query()->create([
                    'campaign_id' => $cid,
                    'tag_id'      => $tag->id,
                ]);
            }
        });

        $names = $found->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->pluck('name')->values()->all();

        return response()->json([
            'success'     => true,
            'campaign_id' => $cid,
            'tags'        => $names,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachSheetTags(array $rows): array
    {
        $cids = [];
        foreach ($rows as $row) {
            $cid = trim((string) ($row['_campaign_id'] ?? ''));
            if ($cid !== '') {
                $cids[] = $cid;
            }
        }

        $map = $this->tagsForCampaigns($cids);
        $landing = $this->landingPagesForCampaigns($cids);
        $media   = $this->mediaForCampaigns($cids);
        foreach ($rows as &$row) {
            $cid = trim((string) ($row['_campaign_id'] ?? ''));
            $row['tags'] = $map[$cid] ?? [];
            $row['landing_page'] = $landing[$cid] ?? '';
            $row['media'] = $media[$cid] ?? null;
        }
        unset($row);

        return $rows;
    }

    /**
     * @param  list<string>  $cids
     * @return array<string, array{type: string, thumb: ?string, full: ?string, video_id: ?string, count: int}>
     */
    private function mediaForCampaigns(array $cids): array
    {
        $cids = array_values(array_unique(array_filter(
            $cids,
            fn ($cid) => is_string($cid) && $cid !== ''
        )));
        if ($cids === [] || ! Schema::hasTable('facebook_campaign_media')) {
            return [];
        }

        $map = [];
        foreach (array_chunk($cids, 1000) as $chunk) {
            foreach (DB::table('facebook_campaign_media')->whereIn('campaign_id', $chunk)->get() as $m) {
                $map[(string) $m->campaign_id] = [
                    'type'     => (string) $m->media_type,
                    'thumb'    => $m->thumbnail_url,
                    'full'     => $m->image_url ?: $m->thumbnail_url,
                    'video_id' => $m->video_id,
                    'count'    => (int) $m->media_count,
                    // every picture / video of the campaign (carousel cards, multi-media ads, several ads)
                    'items'    => ! empty($m->items ?? null) ? (json_decode((string) $m->items, true) ?: []) : [],
                ];
            }
        }

        return $map;
    }

    /**
     * @param  list<string>  $cids
     * @return array<string, string>  campaign_id => landing page URL
     */
    private function landingPagesForCampaigns(array $cids): array
    {
        $cids = array_values(array_unique(array_filter(
            $cids,
            fn ($cid) => is_string($cid) && $cid !== ''
        )));
        if ($cids === [] || ! Schema::hasTable('facebook_campaign_landing_pages')) {
            return [];
        }

        $map = [];
        foreach (array_chunk($cids, 1000) as $chunk) {
            $rows = DB::table('facebook_campaign_landing_pages')
                ->whereIn('campaign_id', $chunk)
                ->get(['campaign_id', 'url']);
            foreach ($rows as $r) {
                $map[(string) $r->campaign_id] = (string) $r->url;
            }
        }

        return $map;
    }

    /**
     * Save the Landing page URL for one campaign. Keyed by Meta campaign id
     * (like tags) so a sheet sync that replaces rows does not drop it.
     * An empty value clears it.
     */
    public function updateLandingPage(Request $request)
    {
        $data = $request->validate([
            'campaign_id'  => ['required', 'string', 'max:64'],
            'landing_page' => ['nullable', 'string', 'max:2000'],
        ]);

        $cid = trim($data['campaign_id']);
        if (! preg_match('/^\d{6,}$/', $cid)) {
            return response()->json([
                'success' => false,
                'message' => 'This row has no campaign id, so a landing page cannot be saved on it.',
            ], 422);
        }

        $url = trim((string) ($data['landing_page'] ?? ''));
        if ($url === '') {
            DB::table('facebook_campaign_landing_pages')->where('campaign_id', $cid)->delete();
        } else {
            if (! preg_match('#^https?://#i', $url)) {
                $url = 'https://' . $url;
            }
            if (! filter_var($url, FILTER_VALIDATE_URL)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Enter a valid URL.',
                ], 422);
            }
            DB::table('facebook_campaign_landing_pages')->updateOrInsert(
                ['campaign_id' => $cid],
                ['url' => $url, 'source' => 'manual', 'updated_at' => now()]
            );
        }

        return response()->json([
            'success'      => true,
            'campaign_id'  => $cid,
            'landing_page' => $url,
        ]);
    }

    /**
     * @param  list<string>  $cids
     * @return array<string, list<string>>
     */
    private function tagsForCampaigns(array $cids): array
    {
        $cids = array_values(array_unique(array_filter(
            $cids,
            fn ($cid) => is_string($cid) && $cid !== ''
        )));
        if ($cids === []
            || ! Schema::hasTable('facebook_campaign_sheet_tags')
            || ! Schema::hasTable('facebook_sheet_tags')) {
            return [];
        }

        $map = [];
        foreach (array_chunk($cids, 1000) as $chunk) {
            $links = DB::table('facebook_campaign_sheet_tags as a')
                ->join('facebook_sheet_tags as t', 't.id', '=', 'a.tag_id')
                ->whereIn('a.campaign_id', $chunk)
                ->orderBy('t.name')
                ->get(['a.campaign_id', 't.name']);
            foreach ($links as $link) {
                $map[(string) $link->campaign_id][] = (string) $link->name;
            }
        }

        return $map;
    }

    /**
     * Persist the B2B / B2C choice on every row that shares this Campaign ID.
     */
    public function updateB2bB2c(Request $request, int $id)
    {
        $options = FacebookB2bB2cOption::options();
        $request->validate([
            'b2b_b2c' => ['nullable', 'string', 'in:'.implode(',', $options)],
        ]);

        $row = FacebookAllAdsSheet::findOrFail($id);
        $value = $request->input('b2b_b2c') ?: null;

        $cid = $this->findCampaignId(array_filter(
            (array) ($row->row_data ?? []),
            fn ($_, $k) => ! str_starts_with($k, '__'),
            ARRAY_FILTER_USE_BOTH
        ));

        $propagated = 1;
        if ($cid !== null && $cid !== '') {
            $like1 = '%"'.str_replace('%', '\\%', $cid).'"%';
            $propagated = FacebookAllAdsSheet::query()
                ->where('row_data', 'like', $like1)
                ->get(['id', 'row_data'])
                ->filter(function ($r) use ($cid) {
                    $rowCid = $this->findCampaignId(array_filter(
                        (array) ($r->row_data ?? []),
                        fn ($_, $k) => ! str_starts_with($k, '__'),
                        ARRAY_FILTER_USE_BOTH
                    ));

                    return $rowCid === $cid;
                })
                ->each(function ($r) use ($value) {
                    $r->row_data = $this->writeB2bIntoRowData((array) ($r->row_data ?? []), $value);
                    $r->b2b_b2c = $value;
                    $r->save();
                })
                ->count();
        } else {
            $row->row_data = $this->writeB2bIntoRowData((array) ($row->row_data ?? []), $value);
            $row->b2b_b2c = $value;
            $row->save();
        }

        return response()->json([
            'success' => true,
            'id' => $row->id,
            'b2b_b2c' => $value,
            'campaign_id' => $cid,
            'propagated' => $propagated,
        ]);
    }

    /**
     * Persist the Ad Type chosen from the dropdown. Propagates the value
     * (or NULL when cleared) to every row that shares the same Campaign ID.
     * Accepts an empty string in `ad_type` to clear the value.
     */
    public function updateAdType(Request $request, int $id)
    {
        $request->validate([
            'ad_type' => ['nullable', 'string', 'in:' . implode(',', FacebookAllAdsSheet::allAdTypes())],
        ]);

        $row = FacebookAllAdsSheet::findOrFail($id);
        $newAdType = $request->input('ad_type') ?: null;

        // Propagate to every row that shares this row's Campaign ID. We
        // identify the cid from the row's row_data (handles both
        // "Campaign ID" and Shopify's "Campaign activities").
        $cid = $this->findCampaignId(array_filter(
            (array) ($row->row_data ?? []),
            fn($_, $k) => ! str_starts_with($k, '__'),
            ARRAY_FILTER_USE_BOTH
        ));

        $propagated = 1;
        if ($cid !== null && $cid !== '') {
            // Two patterns to update on, since the cid can live under either
            // a `Campaign ID`-flavoured key or `Campaign activities`.
            $like1 = '%"' . str_replace('%', '\\%', $cid) . '"%';

            $propagated = FacebookAllAdsSheet::query()
                ->where(function ($q) use ($cid, $like1) {
                    // JSON contains-style lookup that works on MySQL >= 5.7
                    // without needing JSON functions (cid values are always
                    // numeric strings, no escaping headaches).
                    $q->where('row_data', 'like', $like1);
                })
                ->get(['id', 'row_data'])
                ->filter(function ($r) use ($cid) {
                    $rd = (array) ($r->row_data ?? []);
                    $rowCid = $this->findCampaignId(array_filter(
                        $rd,
                        fn($_, $k) => ! str_starts_with($k, '__'),
                        ARRAY_FILTER_USE_BOTH
                    ));
                    return $rowCid === $cid;
                })
                ->each(function ($r) use ($newAdType) {
                    $r->ad_type = $newAdType;
                    $r->save();
                })
                ->count();
        } else {
            // No cid — just update this single row.
            $row->ad_type = $newAdType;
            $row->save();
        }

        return response()->json([
            'success'    => true,
            'id'         => $row->id,
            'ad_type'    => $newAdType,
            'campaign_id'=> $cid,
            'propagated' => $propagated,
        ]);
    }

    /**
     * Persist the CH (channel) chosen from the dropdown. Propagates the
     * value (or NULL when cleared) to every row that shares the same
     * Campaign ID, so CH behaves as a campaign-level attribute — exactly
     * like {@see updateAdType()}. Accepts an empty string to clear.
     */
    public function updateCh(Request $request, int $id)
    {
        $request->validate([
            'ch' => ['nullable', 'string', 'in:' . implode(',', FacebookAllAdsSheet::CH_OPTIONS)],
        ]);

        $row   = FacebookAllAdsSheet::findOrFail($id);
        $newCh = $request->input('ch') ?: null;

        $cid = $this->findCampaignId(array_filter(
            (array) ($row->row_data ?? []),
            fn($_, $k) => ! str_starts_with($k, '__'),
            ARRAY_FILTER_USE_BOTH
        ));

        $propagated = 1;
        if ($cid !== null && $cid !== '') {
            $like1 = '%"' . str_replace('%', '\\%', $cid) . '"%';

            $propagated = FacebookAllAdsSheet::query()
                ->where('row_data', 'like', $like1)
                ->get(['id', 'row_data'])
                ->filter(function ($r) use ($cid) {
                    $rd = (array) ($r->row_data ?? []);
                    $rowCid = $this->findCampaignId(array_filter(
                        $rd,
                        fn($_, $k) => ! str_starts_with($k, '__'),
                        ARRAY_FILTER_USE_BOTH
                    ));
                    return $rowCid === $cid;
                })
                ->each(function ($r) use ($newCh) {
                    $r->ch = $newCh;
                    $r->save();
                })
                ->count();
        } else {
            $row->ch = $newCh;
            $row->save();
        }

        return response()->json([
            'success'    => true,
            'id'         => $row->id,
            'ch'         => $newCh,
            'campaign_id'=> $cid,
            'propagated' => $propagated,
        ]);
    }

    /**
     * Persist the Creator (Mariya / Rahul) chosen from the dropdown. Campaign-level
     * like CH: propagated to every row sharing the Campaign ID. Empty clears it.
     */
    public function updateCreator(Request $request, int $id)
    {
        $request->validate([
            'creator' => ['nullable', 'string', 'in:' . implode(',', FacebookAllAdsSheet::CREATOR_OPTIONS)],
        ]);

        $row        = FacebookAllAdsSheet::findOrFail($id);
        $newCreator = $request->input('creator') ?: null;

        $cid = $this->findCampaignId(array_filter(
            (array) ($row->row_data ?? []),
            fn($_, $k) => ! str_starts_with($k, '__'),
            ARRAY_FILTER_USE_BOTH
        ));

        $propagated = 1;
        if ($cid !== null && $cid !== '') {
            $like = '%"' . str_replace('%', '\\%', $cid) . '"%';

            $propagated = FacebookAllAdsSheet::query()
                ->where('row_data', 'like', $like)
                ->get(['id', 'row_data'])
                ->filter(function ($r) use ($cid) {
                    $rowCid = $this->findCampaignId(array_filter(
                        (array) ($r->row_data ?? []),
                        fn($_, $k) => ! str_starts_with($k, '__'),
                        ARRAY_FILTER_USE_BOTH
                    ));
                    return $rowCid === $cid;
                })
                ->each(function ($r) use ($newCreator) {
                    $r->creator = $newCreator;
                    $r->save();
                })
                ->count();
        } else {
            $row->creator = $newCreator;
            $row->save();
        }

        return response()->json([
            'success'     => true,
            'id'          => $row->id,
            'creator'     => $newCreator,
            'campaign_id' => $cid,
            'propagated'  => $propagated,
        ]);
    }

    /**
     * Bulk-set the CH (channel) column for a list of campaign ids.
     *
     * Frontend sends `{ ch: 'FB'|'Insta'|'', campaign_ids: [...] }`.
     * For every supplied campaign id we update every row that shares it
     * (same per-campaign propagation as {@see updateCh()}). An empty `ch`
     * clears the value. Returns how many campaigns and rows were touched.
     */
    public function bulkCh(Request $request)
    {
        $request->validate([
            'ch'             => ['nullable', 'string', 'in:' . implode(',', FacebookAllAdsSheet::CH_OPTIONS)],
            'campaign_ids'   => ['required', 'array', 'min:1'],
            'campaign_ids.*' => ['string'],
        ]);

        $newCh = $request->input('ch') ?: null;
        $cids  = collect($request->input('campaign_ids', []))
            ->map(fn($c) => trim((string) $c))
            ->filter(fn($c) => $c !== '')
            ->unique()
            ->values()
            ->all();

        if (empty($cids)) {
            return response()->json([
                'success' => false,
                'message' => 'No valid campaign ids supplied.',
            ], 422);
        }

        $campaignsUpdated = 0;
        $rowsUpdated      = 0;

        DB::beginTransaction();
        try {
            foreach ($cids as $cid) {
                $like = '%"' . str_replace('%', '\\%', $cid) . '"%';

                $touched = FacebookAllAdsSheet::query()
                    ->where('row_data', 'like', $like)
                    ->get(['id', 'row_data'])
                    ->filter(function ($r) use ($cid) {
                        $rowCid = $this->findCampaignId(array_filter(
                            (array) ($r->row_data ?? []),
                            fn($_, $k) => ! str_starts_with($k, '__'),
                            ARRAY_FILTER_USE_BOTH
                        ));
                        return $rowCid === $cid;
                    })
                    ->each(function ($r) use ($newCh) {
                        $r->ch = $newCh;
                        $r->save();
                    })
                    ->count();

                if ($touched > 0) {
                    $campaignsUpdated++;
                    $rowsUpdated += $touched;
                }
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Bulk CH update failed: ' . $e->getMessage(),
            ], 500);
        }

        return response()->json([
            'success'           => true,
            'ch'                => $newCh,
            'campaigns_updated' => $campaignsUpdated,
            'rows_updated'      => $rowsUpdated,
        ]);
    }

    /**
     * List every distinct upload batch so the page can offer a switcher.
     */
    public function batches()
    {
        // Pull the aggregate row + a representative `row_data` (from the
        // batch's lowest-id row) so we can extract `__upload_type` without
        // adding a JSON_EXTRACT clause that wouldn't work on older MySQL.
        $batches = FacebookAllAdsSheet::query()
            ->select(
                'import_batch_id',
                DB::raw('MIN(source_filename) as source_filename'),
                DB::raw('MIN(id) as first_id'),
                DB::raw('MIN(created_at) as uploaded_at'),
                DB::raw('COUNT(*) as row_count')
            )
            ->groupBy('import_batch_id')
            ->orderByDesc(DB::raw('MIN(id)'))
            ->limit(50)
            ->get();

        // Resolve the upload_type for each batch from the first row's row_data.
        $firstIds   = $batches->pluck('first_id')->all();
        $firstRows  = FacebookAllAdsSheet::whereIn('id', $firstIds)->pluck('row_data', 'id');

        $batches = $batches->map(function ($b) use ($firstRows) {
            $rd = $firstRows[$b->first_id] ?? null;
            $b->upload_type = is_array($rd) ? ($rd['__upload_type'] ?? null) : null;
            unset($b->first_id);
            return $b;
        });

        return response()->json([
            'success' => true,
            'data'    => $batches,
        ]);
    }

    /**
     * Accept a sheet upload (CSV / TSV / TXT / XLSX / XLS / ODS / .ads / etc.)
     * Parse it, store one row per data row keyed by the first row's headers,
     * and return the new batch id so the page can refresh the table.
     */
    /** Allowed `upload_type` values used by the modal's dropdown. */
    private const UPLOAD_TYPES = ['campaign', 'spend', 'sales'];

    /** true = merged view ignores uploaded Spend / Sales files; those numbers come only from the APIs. */
    private const API_ONLY = true;

    /**
     * The curated columns the Merged view exposes — fixed and friendly,
     * not the union of every uploaded sheet's columns. Each entry is the
     * display title + an ordered list of row_data keys to read from
     * (first non-empty wins). The synthetic `_campaign_id` key (set by
     * findCampaignId during the merge) is checked first for the ID column
     * so Shopify's "Campaign activities" column works automatically.
     */
    /**
     * Curated columns for the Merged view. Each column has either:
     *   • `sources`  — list of row_data keys to read (first non-empty wins).
     *   • `formula`  — [numerator_col, denominator_col, decimals=2] computed
     *                  as (num / den) * 100 and formatted "X.YY%".
     *   • `formatter`— how to render the resolved value:
     *                  'int' → round to whole number, preserving "$" prefix.
     */
    private const MERGED_COLUMNS = [
        ['title' => 'Campaign name', 'sources' => ['Campaign name']],
        // External link to the campaign (from the Campaign sheet's
        // "Link" column). Rendered as a clickable URL by the JS
        // formatter when the value looks like an http(s) URL.
        ['title' => 'Link',          'sources' => ['Link', 'link', 'URL', 'Url', 'url']],
        // ACOS = SPEND / SALES * 100, rounded to integer.
        // Mode "acos" applies the user-defined edge-case rules:
        //   • spend == 0           → 0 %
        //   • spend > 0, sales == 0 → 100 %
        ['title' => 'Acos',          'formula' => ['SPEND', 'SALES', 0, 'acos']],
        ['title' => 'IMPR',          'sources' => ['Impressions']],
        ['title' => 'CLK',           'sources' => ['Clicks (all)']],
        // CTR = CLK / IMPR * 100, rounded to 1 decimal
        ['title' => 'CTR',           'formula' => ['CLK', 'IMPR', 1]],
        ['title' => 'SPEND',         'sources' => ['Amount spent (USD)'], 'formatter' => 'usd_2'],
        // New Shopify export headers first ("Total sales (last non-direct
        // click)" / "Orders (last non-direct click)"), legacy ones as fallback.
        ['title' => 'SALES',         'sources' => ['Total sales (last non-direct click)', 'Sales'], 'formatter' => 'int'],
        ['title' => 'SOLD',          'sources' => ['Orders (last non-direct click)', 'Orders']],
        // CVR = SOLD / CLK * 100, rounded to 1 decimal
        ['title' => 'CVR',           'formula' => ['SOLD', 'CLK', 1]],
        // CPS = SPEND / SOLD (cost per sold), rounded to whole dollars,
        // rendered with a "$" prefix. Mode "cps" skips the *100 and
        // the trailing "%" that `divPct()` adds.
        ['title' => 'CPS',           'formula' => ['SPEND', 'SOLD', 0, 'cps']],
        // Live Shopify sessions (last 30 days) per campaign — set by the live
        // overlay in getMergedView(); blank if the Shopify pull failed and the
        // uploaded export has no Sessions column.
        ['title' => 'Sessions',      'sources' => ['Sessions']],
        // Live Shopify sales / orders (last 30 days, last non-direct click) per campaign id,
        // set by the live overlay in getMergedView(). Unlike SALES / SOLD these never fall
        // back to the uploaded Shopify export, so a blank means "Shopify not reached".
        ['title' => 'Shopify Sales', 'sources' => ['Shopify live sales']],
        ['title' => 'Shopify Sold',  'sources' => ['Shopify live sold']],
        // Lifetime (all-time) ACOS and SALES per campaign. Placeholders here —
        // the values are attached in "Pass 4b" from facebook_campaign_lifetime_stats
        // (filled by `facebook:sync-lifetime-stats` from Meta, date_preset=maximum).
        ['title' => 'Lifetime Spend', 'sources' => []],
        ['title' => 'Lifetime Sales', 'sources' => []],
        ['title' => 'Lifetime Acos',  'sources' => []],
        ['title' => 'Lifetime CTR',   'sources' => []],
        ['title' => 'LT Sold',        'sources' => []],
        ['title' => 'LT CVR',         'sources' => []],
        ['title' => 'LT CPS',         'sources' => []],
        // From the Shopify B2C analytics page, matched by parent name — see "Pass 4c".
        ['title' => 'Price',          'sources' => []],
        ['title' => 'GPFT$',          'sources' => []],
        ['title' => 'GPFT%',          'sources' => []],
        ['title' => 'LMP',            'sources' => []],
        // Sbgt = suggested budget driven by the ACOS bracket — see
        // acosBudgetRule(). Placed at the end so the row reads as
        // "metrics → recommendation".
        ['title' => 'Sbgt',          'rule'    => 'acos_budget'],
        // Meta Bgt = the daily budget that is ACTUALLY set on the campaign in Meta
        // (live from the Marketing API, see liveMetaDailyBudgets()). Sbgt above is
        // only the suggestion; this is what Ads Manager shows. Blank for campaigns
        // whose budget lives on the ad sets (no campaign-level daily budget).
        ['title' => 'Meta Bgt',      'sources' => ['Meta daily budget'], 'formatter' => 'usd_2'],
        // Audit Req + History — placeholder columns. The cell value
        // comes from facebook_campaign_audits (latest row per campaign
        // id); the projection writes `_audit_score`, `_audit_at`,
        // `_audit_by`, `_audit_comments` onto each row. Paused rows
        // with no saved audit flash "AUDIT NOW"; a saved audit turns
        // the cell green and keeps the notes + timestamp.
        ['title' => 'Audit Req',     'sources' => []],
        ['title' => 'History',       'sources' => []],
        // Campaign delivery state, sourced verbatim from Meta's Spend
        // export (column header: "Campaign delivery"). Values include
        // "Active", "In draft", "Paused", "Inactive", etc.
        ['title' => 'Status',        'sources' => ['Campaign delivery']],
        // Kept last — ID is rarely needed for scanning metrics.
        ['title' => 'CAMPAIGN ID',   'sources' => ['_campaign_id', 'Campaign ID', 'CAMPAIGN ID', 'Marketing campaign', 'Campaign activities']],
    ];

    /**
     * Audit checklist — intentionally empty. The Audit modal has no
     * built-in/static checks: every check is manually added by the user
     * via the "Add custom check" box and stored in custom_items. Old rows
     * keep whatever built-in keys they had at audit time, so history is
     * unaffected.
     */
    private const AUDIT_CHECKLIST = [];

    /**
     * Header-signature rules used by {@see validateUploadFormat()} to make
     * sure the file the user uploaded actually matches the type they picked
     * in the modal. Each rule lists case-insensitive substrings that must
     * appear in (or be absent from) the joined header row.
     */
    private const FORMAT_RULES = [
        'campaign' => [
            // Two-column "Campaign name / Campaign ID" sheet. ID column must
            // be present, and none of the metric columns may appear.
            'required_any' => ['campaign id', 'campaign_id'],
            'forbidden'    => ['sessions', 'spend', 'amount spent', 'impressions', 'reporting starts'],
            'description'  => 'a Campaign list (columns: "Campaign name" + "Campaign ID" + optional "Link")',
        ],
        'spend' => [
            // Any Meta Ads Manager export with spend metrics — covers both
            // the plain Spend report (Reach / Impressions / Amount spent /
            // Clicks) and the Sales-objective campaign export which adds
            // "Reporting starts", "Result indicator", "Shops-assisted
            // purchases" on top. Sessions (Shopify) is the only forbidden
            // column — that's what `sales` is for now.
            'required_any' => ['spend', 'amount spent', 'impressions'],
            'forbidden'    => ['sessions', 'campaign activities', 'marketing campaign'],
            'description'  => 'a Meta Ads Manager export (Spend / Impressions / Clicks — plain Spend or Sales-objective)',
        ],
        'sales' => [
            // Shopify Marketing → Attribution → Campaign activities export.
            // The signature columns (`Campaign activities` + Sessions + Sales
            // + Orders) only show up together in this specific Shopify report.
            // Meta exports (which carry Reporting starts / Result indicator /
            // Shops-assisted purchases) are forbidden here — they belong to
            // the Spend type.
            // New format: "Marketing campaign" / "Marketing channel" /
            // "Traffic type" / "Total sales (last non-direct click)" /
            // "Sessions" / "Orders (last non-direct click)" / ...
            // Legacy format ("Campaign activities" + Sales + Orders) is
            // still accepted.
            'required_any' => ['marketing campaign', 'campaign activities'],
            'required_all' => [
                'sessions',
                'sales',
                'orders',
            ],
            'forbidden'    => [
                'reporting starts',
                'result indicator',
                'shops-assisted purchases',
                'amount spent',
            ],
            'description'  => 'a Shopify Sales export (Marketing campaign / Marketing channel / Traffic type / Total sales (last non-direct click) / Sessions / Orders (last non-direct click) / Conversion rate / Ad spend / ROAS / CPA / CAC / Impressions / Clicks / CTR / Average order value / New customers / Returning customers)',
        ],
    ];

    public function upload(Request $request)
    {
        $request->validate([
            // Allow ANY file type — we sniff the format ourselves.
            'file'        => 'required|file|max:51200',
            // Required so each batch is tagged with one of the three kinds
            // the user picked in the modal (saves UI space vs. 3 buttons).
            'upload_type' => ['required', 'string', 'in:' . implode(',', self::UPLOAD_TYPES)],
        ]);

        $file       = $request->file('file');
        $ext        = strtolower($file->getClientOriginalExtension());
        $name       = $file->getClientOriginalName();
        $uploadType = $request->input('upload_type');

        try {
            $rows = $this->parseFile($file->getRealPath(), $ext);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to parse file: ' . $e->getMessage(),
            ], 422);
        }

        if (count($rows) < 2) {
            return response()->json([
                'success' => false,
                'message' => 'File contains no data rows after the header row.',
            ], 422);
        }

        // First non-empty row is treated as the header row.
        $headerRowIdx = 0;
        foreach ($rows as $i => $r) {
            if (count(array_filter($r, fn($v) => $v !== null && trim((string) $v) !== '')) > 0) {
                $headerRowIdx = $i;
                break;
            }
        }

        $rawHeaders = $rows[$headerRowIdx];
        $headers    = [];
        foreach ($rawHeaders as $idx => $h) {
            $clean = trim((string) $h);
            if ($clean === '') {
                $clean = "column_" . ($idx + 1);
            }
            // Disambiguate duplicate header names so JSON keys are unique.
            $base    = $clean;
            $counter = 2;
            while (in_array($clean, $headers, true)) {
                $clean = $base . '_' . $counter++;
            }
            $headers[$idx] = $clean;
        }

        // Sanity-check: does the file actually look like a {$uploadType}?
        // If not, refuse — the user almost certainly picked the wrong option.
        $formatErr = $this->validateUploadFormat($uploadType, $headers);
        if ($formatErr) {
            return response()->json([
                'success' => false,
                'message' => $formatErr,
            ], 422);
        }

        $batchId  = (string) Str::uuid();
        $userId   = auth()->id();
        $imported = 0;
        $replaced = 0;
        $lossyIds = 0; // rows whose id Excel already rounded beyond repair

        // Build a Campaign ID → ad_type / ch carry-over map BEFORE inserting
        // (and before we drop the previous batch of this type) so tags the
        // user set on a campaign survive the replace.
        $prevAdTypeByCid = $this->buildAdTypeCarryMap();
        $prevChByCid     = $this->buildChCarryMap();
        $prevB2bByCid    = $this->buildB2bB2cCarryMap();
        $prevCreatorByCid = $this->buildCreatorCarryMap();

        DB::beginTransaction();
        try {
            foreach (array_slice($rows, $headerRowIdx + 1) as $i => $row) {
                $assoc = [];
                foreach ($headers as $idx => $h) {
                    $val = $row[$idx] ?? null;
                    $assoc[$h] = is_string($val) ? trim($val) : $val;
                }
                // Drop wholly-empty rows.
                $hasValue = false;
                foreach ($assoc as $v) {
                    if ($v !== null && $v !== '' && $v !== false) { $hasValue = true; break; }
                }
                if (! $hasValue) continue;

                // Carry over Ad Type from a previous row with the same
                // Campaign ID, if one exists. (Lookup uses the cleaned $assoc
                // BEFORE we prepend the __upload_type meta key, so the column
                // detection works the same as on previously-stored rows.)
                $rowCid     = $this->findCampaignId($assoc);
                if ($rowCid !== null && $this->isLossyCampaignId($rowCid)) {
                    $lossyIds++;
                }
                $carriedAdType = $rowCid !== null ? ($prevAdTypeByCid[$rowCid] ?? null) : null;
                $carriedCh     = $rowCid !== null ? ($prevChByCid[$rowCid] ?? null) : null;
                $carriedB2b    = $rowCid !== null ? ($prevB2bByCid[$rowCid] ?? null) : null;
                $carriedCreator = $rowCid !== null ? ($prevCreatorByCid[$rowCid] ?? null) : null;

                // Tuck the upload type inside the existing `row_data` JSON
                // (under a double-underscore meta key) so we don't need a new
                // DB column. The display layer hides keys starting with `__`.
                $assoc = ['__upload_type' => $uploadType] + $assoc;

                FacebookAllAdsSheet::create([
                    'import_batch_id' => $batchId,
                    'source_filename' => $name,
                    'row_index'       => $headerRowIdx + 2 + $i,
                    'row_data'        => $assoc,
                    'ad_type'         => $carriedAdType,
                    'ch'              => $carriedCh,
                    'b2b_b2c'         => $carriedB2b,
                    'creator'         => $carriedCreator,
                    'uploaded_by'     => $userId,
                ]);
                $imported++;
            }

            // Keep only the newest batch of this upload type. Older
            // Campaign / Spend / Sales files are dropped so the table
            // matches the merged view (latest of each type).
            if ($imported > 0) {
                $replaced = $this->deleteOlderBatchesOfType($uploadType, $batchId);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to save rows: ' . $e->getMessage(),
            ], 500);
        }

        $message = "Imported {$imported} row(s) from {$name}";
        if ($replaced > 0) {
            $message .= ', replaced the previous '.ucfirst($uploadType).' upload';
        }
        if ($lossyIds > 0) {
            $message .= ". WARNING: {$lossyIds} row(s) have campaign IDs that were rounded (e.g. 1.20255E+17), "
                . 'so they cannot be matched to campaigns and will show $0. '
                . 'Re-export the file and upload it without opening/saving it in Excel '
                . '(or format the campaign column as Text first).';
        }

        return response()->json([
            'success'     => true,
            'message'     => $message,
            'batch_id'    => $batchId,
            'filename'    => $name,
            'upload_type' => $uploadType,
            'imported'    => $imported,
            'replaced'    => $replaced,
            'columns'     => array_values($headers),
        ]);
    }

    /**
     * True for ids Excel rounded so hard they can't identify one campaign:
     * scientific notation with fewer than 10 significant digits
     * ("1.20255E+17"), or a long number ending in 5+ zeros ("6890960000000").
     */
    private function isLossyCampaignId(string $cid): bool
    {
        $cid = trim($cid);
        if (preg_match('/^(\d+)(?:\.(\d+))?e\+?(\d+)$/i', $cid, $m)) {
            return strlen(rtrim($m[1] . ($m[2] ?? ''), '0')) < 10 && (int) $m[3] >= 10;
        }

        return ctype_digit($cid) && strlen($cid) >= 12 && preg_match('/0{5,}$/', $cid) === 1;
    }

    /**
     * Drop every batch of `$uploadType` except `$keepBatchId`. Used after a
     * successful upload so Campaign / Spend / Sales each keep a single
     * current file. Type is read from `__upload_type`, with the same
     * header sniff as {@see latestBatchPerType()} for legacy batches.
     */
    private function deleteOlderBatchesOfType(string $uploadType, string $keepBatchId): int
    {
        $firstIds = FacebookAllAdsSheet::query()
            ->select('import_batch_id', DB::raw('MIN(id) as first_id'))
            ->where('import_batch_id', '!=', $keepBatchId)
            ->groupBy('import_batch_id')
            ->pluck('first_id', 'import_batch_id');

        if ($firstIds->isEmpty()) {
            return 0;
        }

        $firstRows = FacebookAllAdsSheet::query()
            ->whereIn('id', $firstIds->values())
            ->get(['id', 'row_data'])
            ->keyBy('id');

        $stale = [];
        foreach ($firstIds as $batchId => $firstId) {
            $rd = $firstRows[$firstId]->row_data ?? null;
            if (! is_array($rd)) {
                continue;
            }
            $type = $rd['__upload_type'] ?? null;
            if (! $type) {
                $headers = array_keys(array_filter(
                    $rd,
                    fn ($_, $k) => ! str_starts_with((string) $k, '__'),
                    ARRAY_FILTER_USE_BOTH
                ));
                $type = $this->detectFormat($headers);
            }
            if ($type === $uploadType) {
                $stale[] = $batchId;
            }
        }

        if ($stale === []) {
            return 0;
        }

        return FacebookAllAdsSheet::query()
            ->whereIn('import_batch_id', $stale)
            ->delete();
    }

    /**
     * Verify the uploaded file's header row matches the upload type the user
     * picked from the modal dropdown. Returns null on success or a
     * human-friendly error string. The check is case-insensitive substring
     * matching against the joined header row, so small wording variations
     * ("Spend" vs "Amount spent (USD)") are tolerated.
     */
    private function validateUploadFormat(string $uploadType, array $headers): ?string
    {
        $rule = self::FORMAT_RULES[$uploadType] ?? null;
        if (! $rule) {
            return null; // unknown type — defensive, validation should have caught it
        }

        $joined = mb_strtolower(implode('|', $headers));

        // Forbidden columns — if present, the file is one of the *other* types.
        foreach ($rule['forbidden'] ?? [] as $bad) {
            if (mb_strpos($joined, mb_strtolower($bad)) !== false) {
                $detected = $this->detectFormat($headers);
                $hint     = $detected
                    ? "Did you mean to pick \"" . ucfirst($detected) . "\"?"
                    : 'Make sure you picked the right type from the dropdown.';
                return "This file doesn't look like {$rule['description']} — it has a \"{$bad}\" column which belongs to a different format. {$hint}";
            }
        }

        // required_all — every listed substring must appear somewhere.
        foreach ($rule['required_all'] ?? [] as $needle) {
            if (mb_strpos($joined, mb_strtolower($needle)) === false) {
                return "This file doesn't look like {$rule['description']} — expected a column containing \"{$needle}\".";
            }
        }

        // required_any — at least one of the listed substrings must appear.
        if (! empty($rule['required_any'])) {
            $hit = false;
            foreach ($rule['required_any'] as $needle) {
                if (mb_strpos($joined, mb_strtolower($needle)) !== false) {
                    $hit = true; break;
                }
            }
            if (! $hit) {
                $list = '"' . implode('", "', $rule['required_any']) . '"';
                return "This file doesn't look like {$rule['description']} — expected at least one column matching {$list}.";
            }
        }

        return null;
    }

    /**
     * Best-effort guess at which `upload_type` the headers actually represent
     * — used purely to make the rejection message helpful ("Did you mean…?").
     */
    private function detectFormat(array $headers): ?string
    {
        $joined = mb_strtolower(implode('|', $headers));

        // Shopify Attribution: campaign activities + sessions is the
        // unmistakable signature.
        if ((mb_strpos($joined, 'marketing campaign') !== false
                || mb_strpos($joined, 'campaign activities') !== false)
            && mb_strpos($joined, 'sessions') !== false) {
            return 'sales';
        }
        // Plain Meta Spend / Meta Sales-objective both fall under Spend now.
        if (mb_strpos($joined, 'amount spent') !== false
            || mb_strpos($joined, 'impressions') !== false
            || preg_match('/(^|\|)spend(\||$)/', $joined)) {
            return 'spend';
        }
        if (mb_strpos($joined, 'campaign id') !== false
            || mb_strpos($joined, 'campaign_id') !== false) {
            return 'campaign';
        }
        return null;
    }

    /**
     * Read any tabular file into a 0-indexed array of rows. Handles:
     *
     *   • PhpSpreadsheet-supported spreadsheets (xlsx, xls, xlsm, ods)
     *   • Delimited text (csv, tsv, txt, .ads, anything else) with auto-
     *     detected delimiter (tab > comma > semicolon > pipe).
     *
     * @return array<int, array<int, mixed>>
     */
    private function parseFile(string $path, string $ext): array
    {
        $spreadsheetExts = ['xlsx', 'xls', 'xlsm', 'ods'];

        if (in_array($ext, $spreadsheetExts, true)) {
            $spreadsheet = IOFactory::load($path);
        } else {
            // CSV-family: sniff delimiter from the first non-empty line.
            $delim = $this->sniffDelimiter($path);
            $reader = new CsvReader();
            $reader->setDelimiter($delim);
            $reader->setEnclosure('"');
            $reader->setSheetIndex(0);
            $reader->setInputEncoding(CsvReader::GUESS_ENCODING);

            $spreadsheet = $reader->load($path);
        }

        return $this->normalizeRows($spreadsheet);
    }

    private function sniffDelimiter(string $path): string
    {
        $sample = '';
        $h = @fopen($path, 'r');
        if ($h) {
            // Read up to ~32k of content so we don't get fooled by a short
            // first line that lacks delimiters.
            $sample = (string) fread($h, 32768);
            fclose($h);
        }
        $candidates = ["\t" => 0, ',' => 0, ';' => 0, '|' => 0];
        foreach ($candidates as $d => &$c) {
            $c = substr_count($sample, $d);
        }
        unset($c);
        arsort($candidates);
        $top = array_key_first($candidates);
        return $candidates[$top] > 0 ? $top : ',';
    }

    /**
     * Convert a Spreadsheet to a clean 0-indexed array, trimming the trailing
     * fully-empty rows that PhpSpreadsheet sometimes appends.
     *
     * @return array<int, array<int, mixed>>
     */
    private function normalizeRows(Spreadsheet $spreadsheet): array
    {
        $sheet = $spreadsheet->getActiveSheet();
        $rows  = $sheet->toArray(null, true, true, false);

        // Trim trailing empty rows (common with .xlsx files that store a
        // big "used range" beyond the actual data).
        while (! empty($rows)) {
            $last = end($rows);
            $allEmpty = true;
            foreach ($last as $cell) {
                if ($cell !== null && trim((string) $cell) !== '') {
                    $allEmpty = false; break;
                }
            }
            if ($allEmpty) array_pop($rows);
            else break;
        }
        return array_values($rows);
    }
}
