<?php

namespace App\Http\Controllers\Warehouse;

use App\Http\Controllers\Controller;
use App\Models\IncomingData;
use Illuminate\Http\Request;
use App\Models\Warehouse;
use App\Models\Inventory;
use App\Models\ProductMaster;
use App\Models\OpenboxInventory;
use App\Models\EbayMetric;
use App\Models\MarketplacePercentage;
use App\Models\OpenboxSprice;
use App\Models\OpenboxSale;
use App\Models\OpenboxAudit;
use App\Models\OpenboxChannelListing;
use App\Models\OpenboxInventoryLog;
use App\Models\ShopifySku;
use App\Http\Controllers\Channels\ChannelMasterController;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use App\Support\SkuImageResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class WarehouseController extends Controller
{
    /** Default SPRICE = eBay price x this factor. */
    private const SPRICE_FACTOR = 0.80;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $warehouses = Warehouse::latest()->get();
        return view('warehouses.all-warehouse', compact('warehouses'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'group' => 'required|string',
            'location' => 'required|string',
        ]);

        Warehouse::create($validated);

        return response()->json(['success' => true, 'message' => 'Warehouse added successfully.']);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        return response()->json(Warehouse::findOrFail($id));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'group' => 'required|string',
            'location' => 'required|string',
        ]);

        $warehouse = Warehouse::findOrFail($id);
        $warehouse->update($validated);

        return response()->json(['success' => true, 'message' => 'Warehouse updated successfully.']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
       $warehouse = Warehouse::findOrFail($id);
        $warehouse->delete();

        return response()->json(['success' => true, 'message' => 'Warehouse deleted Successfully']);

    }

    public function list()
    {
        return response()->json(Warehouse::all());
    }

    public function viewWarehouseSkus($id): JsonResponse
    {
        // $warehouse = Warehouse::findOrFail($id);

        // $skus = Inventory::select('sku')
        //     ->select('verified_stock', 'sku','warehouse_id','approved_by','created_at')
        //     ->where('warehouse_id', $id)
        //     ->groupBy('sku')
        //     ->get();

        $skus = Inventory::with('warehouse')
            ->where('warehouse_id', $id)
            ->select('sku', 'verified_stock', 'warehouse_id', 'approved_by', 'created_at')
            ->orderBy('created_at', 'desc')
            ->get();

        $data = $skus->map(function ($item) {
            return [
                'sku' => $item->sku,
                'total_quantity' => $item->verified_stock,
                'warehouse_name' => $item->warehouse->name ?? '',
                'approved_by' => $item->approved_by,
                'date' => Carbon::parse($item->created_at)->format('d M Y, h:i A'),
            ];
        }); 

        return response()->json(['data' => $data]);

        // return view('warehouses.warehouse-skus-listing', compact('warehouse', 'skus'));
    }


    public function returnGodown(Request $request)
    {
        $warehouseId = 1;
        $data = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }
        
        return view('warehouses.return-godown', compact('data'));
    }

    /** Sale OB Records on its own page (data comes from listOpenBoxSales). */
    public function openBoxSalesPage()
    {
        return view('warehouses.openbox-sales');
    }

    public function openBoxGodown(Request $request)
    {
        $warehouseId = 2;
        // "<SKU> OPENBOX" rows are already represented by openbox_inventories; skip them here to avoid double counting.
        $openboxData = Inventory::with('warehouse')
            ->where('warehouse_id', $warehouseId)
            ->where('sku', 'NOT LIKE', '% OPENBOX')
            ->get();
        $incomingData = IncomingData::with('warehouse')->where('warehouse_id', $warehouseId)->get();
        $openboxInventory = OpenboxInventory::with('warehouse')
            ->where('warehouse_id', $warehouseId)
            ->orderByDesc('approved_at')
            ->get();

        // toBase(): plain concatenation (Eloquent merge() de-dupes by primary key across different tables)
        // Tag each row with its source table so the edit action knows which record to update.
        $tag = fn ($rows, string $source) => $rows->map(function ($row) use ($source) {
            $row->setAttribute('source', $source);
            return $row;
        });

        $data = $tag($openboxInventory, 'openbox')->toBase()
            ->merge($tag($openboxData, 'inventory')->toBase())
            ->merge($tag($incomingData, 'incoming')->toBase())
            ->values();

        // SKU thumbnails (an "<SKU> OPENBOX" row uses the image of its original SKU).
        $images = SkuImageResolver::forSkus(
            $data->map(fn ($r) => OpenboxInventory::baseFromSku((string) $r->sku))
        );

        // eBay (1) price from ebay_metrics, LP / Ship from Product Master — all by the original SKU.
        $baseSkus = $data->map(fn ($r) => OpenboxInventory::baseFromSku((string) $r->sku))
            ->filter()->unique()->values();

        // Matched on the normalized SKU (case / NBSP / hyphen / double-space safe), because ebay_metrics.sku is not
        // always byte-identical to the SKU on this page. When a SKU has several metric rows, one with a price wins.
        $ebayPrices = [];
        EbayMetric::query()
            ->get(['sku', 'ebay_price'])
            ->each(function ($m) use (&$ebayPrices) {
                $k = ShopifySku::normalizeSkuForShopifyLookup($m->sku);
                $p = is_numeric($m->ebay_price) ? (float) $m->ebay_price : 0.0;
                if ($k !== '' && (! isset($ebayPrices[$k]) || ($ebayPrices[$k] <= 0 && $p > 0))) {
                    $ebayPrices[$k] = $p;
                }
            });

        $costs = [];
        ProductMaster::query()
            ->whereIn('sku', $baseSkus->all())
            ->get()
            ->each(function ($pm) use (&$costs) {
                $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
                $values = array_change_key_case($values, CASE_LOWER);
                $lp = isset($values['lp']) ? (float) $values['lp'] : (float) ($pm->lp ?? 0);
                $ship = isset($values['ship']) ? (float) $values['ship'] : (float) ($pm->ship ?? 0);
                $costs[ShopifySku::normalizeSkuForShopifyLookup($pm->sku)] = ['lp' => $lp, 'ship' => $ship];
            });

        // Saved (edited) SPRICE per row SKU; default is eBay price x 0.80.
        $savedSprices = OpenboxSprice::query()
            ->whereIn('sku', $data->map(fn ($r) => strtoupper(trim((string) $r->sku)))->unique()->values()->all())
            ->pluck('sprice', 'sku');

        $channelFlags = OpenboxChannelListing::query()
            ->whereIn('sku', $data->map(fn ($r) => strtoupper(trim((string) $r->sku)))->unique()->values()->all())
            ->get()
            ->keyBy('sku');

        // latest audit per SKU (the AUDITOR column); older audits stay in the history
        $lastAudits = [];
        if (Schema::hasTable('openbox_audits')) {
            $latestIds = OpenboxAudit::query()
                ->selectRaw('MAX(id) as id, COUNT(*) as n, UPPER(TRIM(sku)) as k')
                ->groupBy('k')
                ->get();
            $byId = OpenboxAudit::query()->whereIn('id', $latestIds->pluck('id'))->get()->keyBy('id');
            foreach ($latestIds as $g) {
                $a = $byId[$g->id] ?? null;
                if ($a) {
                    $lastAudits[$g->k] = ['name' => $a->auditor_name, 'at' => $a->audited_at?->format('Y-m-d H:i:s'), 'n' => (int) $g->n];
                }
            }
        }

        $data->each(function ($r) use ($images, $ebayPrices, $costs, $savedSprices, $channelFlags, $lastAudits) {
            $audit = $lastAudits[strtoupper(trim((string) $r->sku))] ?? null;
            $r->setAttribute('last_auditor', $audit['name'] ?? null);
            $r->setAttribute('last_audited_at', $audit['at'] ?? null);
            $r->setAttribute('audit_count', $audit['n'] ?? 0);
            $flags = $channelFlags[strtoupper(trim((string) $r->sku))] ?? null;
            foreach (OpenboxChannelListing::CHANNELS as $ch) {
                $r->setAttribute('ch_' . $ch, $flags ? (bool) $flags->{$ch} : false);
            }

            $base = OpenboxInventory::baseFromSku((string) $r->sku);
            $r->setAttribute('image_url', $images[strtolower(trim($base))] ?? null);

            $norm = ShopifySku::normalizeSkuForShopifyLookup($base);
            $ebay = $ebayPrices[$norm] ?? null;
            $ebay = is_numeric($ebay) && (float) $ebay > 0 ? (float) $ebay : null;
            $r->setAttribute('ebay_price', $ebay);

            $saved = $savedSprices[strtoupper(trim((string) $r->sku))] ?? null;
            $hasSaved = $saved !== null;
            $r->setAttribute('sprice_saved', $hasSaved);
            $r->setAttribute('sprice', $hasSaved
                ? (float) $saved
                : ($ebay !== null ? round($ebay * self::SPRICE_FACTOR, 2) : null));

            $r->setAttribute('lp', $costs[$norm]['lp'] ?? 0);
            $r->setAttribute('ship', $costs[$norm]['ship'] ?? 0);
        });

        if ($request->ajax()) {
            return response()->json([
                'data' => $data,
                'meta' => $this->ebayProfitMeta(),
            ]);
        }

        $skus = ProductMaster::query()
            ->whereNotNull('sku')
            ->where('sku', '!=', '')
            ->where('sku', 'NOT LIKE', 'PARENT %')
            ->orderBy('sku')
            ->pluck('sku');

        $auditQuestions = OpenboxAudit::DEFAULT_QUESTIONS;
        $canAudit = OpenboxAudit::canAudit(Auth::user()); // audits are Ritu-only

        return view('warehouses.openbox-godown', compact('data', 'skus', 'auditQuestions', 'canAudit'));
    }

    /**
     * eBay rule inputs for the profit columns (same as EbayController::saveSpriceToDatabase):
     *   S GPFT = (S*pct - ship - lp) / S * 100        S PFT = S GPFT - ads%
     *   S GROI = (S*pct - lp - ship) / lp * 100       S ROI = (S*pct - ship - lp - S*ads%) / lp * 100
     */
    private function ebayProfitMeta(): array
    {
        $adPercent = Cache::remember('openbox_godown_ebay_ads_percent', now()->addMinutes(10), function () {
            try {
                return (float) app(ChannelMasterController::class)->getEbayMasterAdsPercent();
            } catch (\Throwable $e) {
                Log::warning('Open Box godown: could not load eBay ads %', ['error' => $e->getMessage()]);
                return 0.0;
            }
        });

        return [
            'percentage' => MarketplacePercentage::takeHomeDecimal('Ebay'),
            'ad_percent' => $adPercent,
            'sprice_factor' => self::SPRICE_FACTOR,
            'channels' => $this->saleChannelConfigs($adPercent),
            // Sales badges: every recorded sale counts as 1 unit
            'sales_qty' => OpenboxSale::query()->count(),
            'sales_value' => round((float) OpenboxSale::query()->sum('sale_value'), 2),
        ];
    }

    /**
     * Channels offered in the "+ Sales" modal, with the take-home margin the app already uses for each:
     *   eBay   marketplace_percentages "Ebay"   (ship counted, ads % for PFT / ROI)  - EbayController rule
     *   Reverb marketplace_percentages "Reverb" (ship counted)                        - ReverbController rule
     *   Vinted marketplace_percentages "Vinted" (default 95%, no ship)                - Vinted analytics rule
     *   Depop  marketplace_percentages "Depop"  (default 87%, no ship)                - Depop rule
     * 'margin' is a 0-1 take-home factor.
     */
    private function saleChannelConfigs(?float $ebayAds = null): array
    {
        if ($ebayAds === null) {
            $ebayAds = (float) Cache::get('openbox_godown_ebay_ads_percent', 0.0);
        }

        return [
            'ebay' => ['label' => 'eBay', 'margin' => MarketplacePercentage::takeHomeDecimal('Ebay'), 'use_ship' => true, 'ads' => $ebayAds],
            'reverb' => ['label' => 'Reverb', 'margin' => MarketplacePercentage::takeHomeOrNull('Reverb') ?? 0.85, 'use_ship' => true, 'ads' => 0.0],
            'vinted' => ['label' => 'Vinted', 'margin' => MarketplacePercentage::takeHomeOrNull('Vinted') ?? 0.95, 'use_ship' => false, 'ads' => 0.0],
            'depop' => ['label' => 'Depop', 'margin' => MarketplacePercentage::takeHomeOrNull('Depop') ?? 0.87, 'use_ship' => false, 'ads' => 0.0],
        ];
    }

    /** Profit of one sale at $price on a channel: (price x margin - ship - LP), GPFT % of price, GROI % of LP. */
    private function saleChannelProfit(float $price, float $lp, float $ship, array $cfg): array
    {
        $shipUsed = $cfg['use_ship'] ? max(0.0, $ship) : 0.0;
        $profit = $price * $cfg['margin'] - $shipUsed - $lp;

        return [
            'ship' => $shipUsed,
            'profit' => round($profit, 2),
            'gpft' => $price > 0 ? round($profit / $price * 100, 2) : null,
            'groi' => $lp > 0 ? round($profit / $lp * 100, 2) : null,
        ];
    }

    /** LP / Ship from Product Master for a row SKU (an "X OPENBOX" SKU uses the original SKU's costs). */
    private function saleCostsForSku(string $sku): array
    {
        $base = OpenboxInventory::baseFromSku($sku);
        $pm = ProductMaster::query()->where('sku', $base)->first();
        if (! $pm) {
            return ['lp' => 0.0, 'ship' => 0.0];
        }

        $values = is_array($pm->Values) ? $pm->Values : (is_string($pm->Values) ? (json_decode($pm->Values, true) ?: []) : []);
        $values = array_change_key_case($values, CASE_LOWER);

        return [
            'lp' => isset($values['lp']) ? (float) $values['lp'] : (float) ($pm->lp ?? 0),
            'ship' => isset($values['ship']) ? (float) $values['ship'] : (float) ($pm->ship ?? 0),
        ];
    }

    /**
     * Record a sale of an Open Box SKU ("+ Sales" button); a signed Qty adds to / reduces the SKU's inventory.
     * With a channel, the channel margin and the resulting profit / GPFT / GROI are stored with the sale.
     */
    public function storeOpenBoxSale(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'sale_value' => 'required|numeric|gt:0|max:99999999',
            // units sold: a sale always reduces the SKU's inventory by this amount
            'quantity' => 'nullable|integer|min:1|max:100000',
            'channel' => 'nullable|in:ebay,reverb,vinted,depop',
        ]);

        $sku = trim($validated['sku']);
        $qty = -abs((int) ($validated['quantity'] ?? 1)); // always a reduction (default 1 unit)
        $wh = OpenboxInventory::WAREHOUSE_ID;

        // the row this SKU lives in on the page (Open Box inventory first, then main inventory, then incoming)
        $source = null;
        $row = null;
        foreach (['openbox' => OpenboxInventory::class, 'inventory' => Inventory::class, 'incoming' => IncomingData::class] as $src => $model) {
            $found = $model::where('warehouse_id', $wh)->where('sku', $sku)->first();
            if ($found) {
                $source = $src;
                $row = $found;
                break;
            }
        }

        if (! $row) {
            return response()->json([
                'success' => false,
                'message' => 'Selected SKU is not in the Open Box godown.',
            ], 422);
        }

        // channel margin + profit snapshot (only when the migration adding the columns has run)
        $extra = [];
        if (Schema::hasColumn('openbox_sales', 'quantity')) {
            $extra['quantity'] = $qty;
        }
        if (! empty($validated['channel']) && Schema::hasColumn('openbox_sales', 'channel')) {
            $cfg = $this->saleChannelConfigs()[$validated['channel']];
            $costs = $this->saleCostsForSku($sku);
            $calc = $this->saleChannelProfit((float) $validated['sale_value'], $costs['lp'], $costs['ship'], $cfg);
            $extra += [
                'channel' => $validated['channel'],
                'margin_pct' => round($cfg['margin'] * 100, 2),
                'lp' => $costs['lp'],
                'ship' => $calc['ship'],
                'profit' => $calc['profit'],
                'gpft' => $calc['gpft'],
                'groi' => $calc['groi'],
            ];
        }

        $sale = null;
        try {
            DB::transaction(function () use ($qty, $row, $source, $sku, $validated, $extra, &$sale) {
                if ($qty !== 0) {
                    $oldQty = $this->getOpenBoxQuantity($row, $source);
                    if ($oldQty + $qty < 0) {
                        throw new \DomainException("Cannot reduce {$sku} by " . abs($qty) . ": only {$oldQty} in stock.");
                    }
                    $this->setOpenBoxQuantity($row, $source, $oldQty + $qty);
                    $row->save();

                    OpenboxInventoryLog::record(
                        (string) $row->sku, $qty < 0 ? 'sale' : 'added', $oldQty, $oldQty + $qty,
                        $row->reason, $row->reason, $source, (int) $row->id
                    );
                }

                $sale = OpenboxSale::create($extra + [
                    'sku' => $sku,
                    'sale_value' => round((float) $validated['sale_value'], 2),
                    'sold_by' => Auth::user()->name ?? 'N/A',
                    'sold_at' => Carbon::now('America/New_York'),
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage() . ' Sale not recorded.'], 422);
        }

        $note = $qty < 0 ? ' Inventory reduced by ' . abs($qty) . '.' : ($qty > 0 ? " Inventory increased by {$qty}." : '');

        return response()->json(['success' => true, 'message' => 'Sale recorded.' . $note, 'data' => $sale]);
    }

    /**
     * Records for the "Sale Open Box Records" tabulator, newest first.
     */
    public function listOpenBoxSales(): JsonResponse
    {
        $rows = OpenboxSale::query()
            ->orderByDesc('sold_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn ($s) => [
                'id' => $s->id,
                'sku' => $s->sku,
                'sale_value' => $s->sale_value,
                'channel' => $s->channel ?? null,
                'quantity' => $s->quantity ?? null,
                'margin_pct' => $s->margin_pct ?? null,
                'profit' => $s->profit ?? null,
                'gpft' => $s->gpft ?? null,
                'groi' => $s->groi ?? null,
                'sold_by' => $s->sold_by,
                'sold_at' => $s->sold_at ? $s->sold_at->format('Y-m-d H:i:s') : null,
            ]);

        return response()->json(['data' => $rows]);
    }

    /**
     * Save an audit report for a listing. Always inserts a new row (history is never overwritten) and
     * rejects a repeated submission of the same form (token) or an identical double-click.
     */
    public function storeOpenBoxAudit(Request $request): JsonResponse
    {
        if (! OpenboxAudit::canAudit(Auth::user())) {
            return response()->json(['success' => false, 'message' => 'Only Ritu can submit audits.'], 403);
        }

        if (! Schema::hasTable('openbox_audits')) {
            return response()->json(['success' => false, 'message' => 'Audit tables are not installed yet (run migrations).'], 503);
        }

        $rules = [
            'token' => 'required|string|min:8|max:64',
            'sku' => 'required|string|max:255',
            'source' => 'nullable|in:openbox,inventory,incoming',
            'row_id' => 'nullable|integer|min:1',
            'answers' => 'required|array',
            'custom' => 'nullable|array|max:20',
            'custom.*.question' => 'required|string|min:3|max:255',
            'custom.*.answer' => 'required|in:yes,no',
            'remarks' => 'nullable|string|max:1000',
        ];
        foreach (array_keys(OpenboxAudit::DEFAULT_QUESTIONS) as $no) {
            $rules["answers.$no"] = 'required|in:yes,no';
        }
        $validated = $request->validate($rules, [
            'answers.*.required' => 'Please answer every checklist question.',
            'answers.*.in' => 'Answers must be Yes or No.',
            'custom.*.question.required' => 'Each added question needs some text.',
            'custom.*.question.min' => 'Each added question needs some text.',
            'custom.*.answer.required' => 'Please answer every added question.',
        ]);

        $sku = trim($validated['sku']);
        $user = Auth::user();
        $auditorName = $user->name ?? 'N/A';

        // the audit must point at a real listing on this page
        $found = null;
        $source = null;
        foreach (['openbox' => OpenboxInventory::class, 'inventory' => Inventory::class, 'incoming' => IncomingData::class] as $src => $model) {
            $q = $model::where('warehouse_id', OpenboxInventory::WAREHOUSE_ID)->where('sku', $sku);
            if (! empty($validated['source']) && $validated['source'] === $src && ! empty($validated['row_id'])) {
                $q->where('id', $validated['row_id']);
            }
            $row = $q->first();
            if ($row) {
                $found = $row;
                $source = $src;
                break;
            }
        }
        if (! $found) {
            return response()->json(['success' => false, 'message' => 'Selected SKU is not in the OB Warehouse.'], 422);
        }

        // snapshot of the whole checklist: default questions first, then the auditor's own questions
        $items = [];
        foreach (OpenboxAudit::DEFAULT_QUESTIONS as $no => $text) {
            $items[] = ['no' => $no, 'question' => $text, 'answer' => $validated['answers'][$no], 'custom' => false];
        }
        $no = count($items);
        foreach (($validated['custom'] ?? []) as $c) {
            $items[] = ['no' => ++$no, 'question' => trim(preg_replace('/\s+/', ' ', $c['question'])), 'answer' => $c['answer'], 'custom' => true];
        }
        $yes = count(array_filter($items, fn ($i) => $i['answer'] === 'yes'));

        // duplicate guards: same form token, or the same auditor auditing the same SKU again within 15 seconds
        $dup = OpenboxAudit::where('submission_token', $validated['token'])->exists()
            || OpenboxAudit::where('auditor_name', $auditorName)
                ->where('sku', $found->sku)
                ->where('created_at', '>=', Carbon::now()->subSeconds(15))
                ->exists();
        if ($dup) {
            return response()->json(['success' => false, 'duplicate' => true, 'message' => 'This audit was already submitted.'], 409);
        }

        try {
            $audit = OpenboxAudit::create([
                'submission_token' => $validated['token'],
                'sku' => $found->sku,
                'source' => $source,
                'row_id' => $found->id,
                'auditor_id' => $user->id ?? null,
                'auditor_name' => $auditorName,
                'items' => $items,
                'yes_count' => $yes,
                'no_count' => count($items) - $yes,
                'remarks' => isset($validated['remarks']) ? trim($validated['remarks']) ?: null : null,
                'audited_at' => Carbon::now('America/New_York'),
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return response()->json(['success' => false, 'duplicate' => true, 'message' => 'This audit was already submitted.'], 409);
        }

        return response()->json(['success' => true, 'message' => 'Audit submitted.', 'data' => $this->auditPayload($audit)]);
    }

    /** All audit reports, newest first (read-only). */
    public function listOpenBoxAudits(Request $request): JsonResponse
    {
        if (! Schema::hasTable('openbox_audits')) {
            return response()->json(['data' => []]);
        }

        $q = OpenboxAudit::query();
        if ($request->filled('sku')) { // one row's history
            $q->whereRaw('UPPER(TRIM(sku)) = ?', [strtoupper(trim((string) $request->query('sku')))]);
        }

        $rows = $q->orderByDesc('audited_at')->orderByDesc('id')->limit(1000)->get()
            ->map(fn ($a) => $this->auditPayload($a));

        return response()->json(['data' => $rows]);
    }

    private function auditPayload(OpenboxAudit $a): array
    {
        return [
            'id' => $a->id,
            'sku' => $a->sku,
            'source' => $a->source,
            'row_id' => $a->row_id,
            'auditor_name' => $a->auditor_name,
            'audited_at' => $a->audited_at ? $a->audited_at->format('Y-m-d H:i:s') : null,
            'items' => $a->items ?? [],
            'yes_count' => $a->yes_count,
            'no_count' => $a->no_count,
            'remarks' => $a->remarks,
        ];
    }

    /**
     * Tick / untick a marketplace (ebay, reverb, vinted, depop) for a row SKU.
     */
    public function saveOpenBoxChannel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'channel' => 'required|in:' . implode(',', OpenboxChannelListing::CHANNELS),
            'checked' => 'required|boolean',
        ]);

        $row = OpenboxChannelListing::firstOrNew(['sku' => strtoupper(trim($validated['sku']))]);
        $row->{$validated['channel']} = (bool) $validated['checked'];
        $row->updated_by = Auth::user()->name ?? 'N/A';
        $row->save();

        return response()->json(['success' => true]);
    }

    /**
     * Save an edited SPRICE for a row SKU. Empty / 0 clears it (falls back to eBay price x 0.80).
     */
    public function saveOpenBoxSprice(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'sprice' => 'nullable|numeric|min:0',
        ]);

        $sku = strtoupper(trim($validated['sku']));
        $sprice = $validated['sprice'] ?? null;

        if ($sprice === null || $sprice === '' || (float) $sprice <= 0) {
            OpenboxSprice::where('sku', $sku)->delete();

            return response()->json(['success' => true, 'cleared' => true]);
        }

        OpenboxSprice::updateOrCreate(
            ['sku' => $sku],
            ['sprice' => round((float) $sprice, 2), 'updated_by' => Auth::user()->name ?? 'N/A']
        );

        return response()->json(['success' => true, 'cleared' => false, 'sprice' => round((float) $sprice, 2)]);
    }

    /**
     * Edit quantity / reason of a row shown on the Open Box godown page.
     * $source: openbox (openbox_inventories) | inventory (inventories) | incoming (incoming_data).
     */
    public function updateOpenBoxRow(Request $request, string $source, int $id): JsonResponse
    {
        $validated = $request->validate([
            'quantity' => 'required|integer|min:0',
            'reason' => 'nullable|string|max:1000',
        ]);

        $row = $this->findOpenBoxRow($source, $id);

        if (! $row) {
            return response()->json(['success' => false, 'message' => 'Row not found in Open Box godown.'], 404);
        }

        $qty = (int) $validated['quantity'];
        $reason = trim((string) ($validated['reason'] ?? ''));

        $oldQty = $this->getOpenBoxQuantity($row, $source);
        $oldReason = $row->reason;

        $this->setOpenBoxQuantity($row, $source, $qty);
        $row->reason = $reason !== '' ? $reason : null;
        $row->save();

        OpenboxInventoryLog::record(
            (string) $row->sku, 'edited', $oldQty, $qty, $oldReason, $row->reason, $source, (int) $row->id
        );

        return response()->json(['success' => true, 'message' => 'Row updated.', 'data' => $row]);
    }

    /**
     * History shown from the dot in the USER column: every add / return / edit for a row SKU, newest first.
     */
    public function openBoxHistory(Request $request): JsonResponse
    {
        $validated = $request->validate(['sku' => 'required|string|max:255']);

        $logs = OpenboxInventoryLog::query()
            ->where('sku', strtoupper(trim($validated['sku'])))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn ($l) => [
                'action' => $l->action,
                'old_qty' => $l->old_qty,
                'new_qty' => $l->new_qty,
                'old_reason' => $l->old_reason,
                'new_reason' => $l->new_reason,
                'user' => $l->user_name,
                'at' => Carbon::parse($l->created_at)->timezone('America/New_York')->format('Y-m-d H:i:s'),
            ]);

        return response()->json(['data' => $logs]);
    }

    /**
     * Bulk edit selected rows. Only the fields that are filled in are applied.
     */
    public function bulkUpdateOpenBoxRows(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:500',
            'items.*.source' => 'required|in:openbox,inventory,incoming',
            'items.*.id' => 'required|integer',
            'quantity' => 'nullable|integer|min:0',
            'reason' => 'nullable|string|max:1000',
        ]);

        $hasQty = isset($validated['quantity']) && $validated['quantity'] !== '';
        $reason = trim((string) ($validated['reason'] ?? ''));

        if (! $hasQty && $reason === '') {
            return response()->json([
                'success' => false,
                'message' => 'Enter a quantity and/or a reason to apply.',
            ], 422);
        }

        $updated = 0;
        DB::transaction(function () use ($validated, $hasQty, $reason, &$updated) {
            foreach ($validated['items'] as $item) {
                $row = $this->findOpenBoxRow($item['source'], (int) $item['id']);
                if (! $row) {
                    continue;
                }
                $oldQty = $this->getOpenBoxQuantity($row, $item['source']);
                $oldReason = $row->reason;
                if ($hasQty) {
                    $this->setOpenBoxQuantity($row, $item['source'], (int) $validated['quantity']);
                }
                if ($reason !== '') {
                    $row->reason = $reason;
                }
                $row->save();
                OpenboxInventoryLog::record(
                    (string) $row->sku, 'bulk_edit', $oldQty, $this->getOpenBoxQuantity($row, $item['source']),
                    $oldReason, $row->reason, $item['source'], (int) $row->id
                );
                $updated++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "{$updated} row(s) updated.",
            'updated' => $updated,
        ]);
    }

    /**
     * Delete one or many rows of the Open Box godown (the trash button; works on ticked rows too).
     * The deletion is written to the history log (old qty -> null) before the row is removed.
     */
    public function deleteOpenBoxRows(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:500',
            'items.*.source' => 'required|in:openbox,inventory,incoming',
            'items.*.id' => 'required|integer',
        ]);

        $deleted = 0;
        DB::transaction(function () use ($validated, &$deleted) {
            foreach ($validated['items'] as $item) {
                $row = $this->findOpenBoxRow($item['source'], (int) $item['id']);
                if (! $row) {
                    continue;
                }

                OpenboxInventoryLog::record(
                    (string) $row->sku, 'deleted', $this->getOpenBoxQuantity($row, $item['source']), null,
                    $row->reason, null, $item['source'], (int) $row->id
                );
                $row->delete();
                $deleted++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "{$deleted} row(s) deleted.",
            'deleted' => $deleted,
        ]);
    }

    private function findOpenBoxRow(string $source, int $id)
    {
        $row = match ($source) {
            'openbox' => OpenboxInventory::find($id),
            'inventory' => Inventory::find($id),
            'incoming' => IncomingData::find($id),
            default => null,
        };

        return ($row && (int) $row->warehouse_id === OpenboxInventory::WAREHOUSE_ID) ? $row : null;
    }

    private function getOpenBoxQuantity($row, string $source): int
    {
        return (int) ($source === 'inventory' ? $row->verified_stock : $row->quantity);
    }

    private function setOpenBoxQuantity($row, string $source, int $qty): void
    {
        if ($source === 'inventory') {
            $row->verified_stock = $qty;
        } else {
            $row->quantity = $qty;
        }
    }

    /**
     * Add inventory (quantity) for a SKU in the Open Box godown.
     * The selected SKU is stored as a new SKU with an " OPENBOX" suffix in the
     * `openbox_inventories` table. Local only: no Shopify sync.
     * Adds to the existing row if the OPENBOX SKU is already present.
     */
    public function storeOpenBoxInventory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:255',
            'quantity' => 'required|integer|not_in:0',
            'reason' => 'nullable|string|max:1000',
        ]);

        [$baseSku] = $this->resolveOpenBoxBaseSku($validated['sku']);
        if ($baseSku === '') {
            return response()->json(['success' => false, 'message' => 'Enter a SKU.'], 422);
        }

        $qty = (int) $validated['quantity'];
        try {
            $row = $this->addOpenBoxStock($baseSku, $qty, trim((string) ($validated['reason'] ?? '')));
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'message' => ($qty > 0 ? "Added {$qty}" : 'Reduced ' . abs($qty)) . " unit(s) of {$row->sku}. Total: {$row->quantity}.",
            'data' => $row,
        ]);
    }

    /**
     * Add / reduce several SKUs at once (the multi-row Add Inventory modal; a negative quantity reduces).
     * All-or-nothing: if any SKU is not in Product Master, or a reduction exceeds stock, nothing is saved. The same SKU listed twice is simply added twice.
     */
    public function storeManyOpenBoxInventory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:200',
            'items.*.sku' => 'required|string|max:255',
            'items.*.quantity' => 'required|integer|not_in:0',
            'items.*.reason' => 'nullable|string|max:1000',
        ]);

        $newSkus = [];
        $items = collect($validated['items'])->map(function ($i) use (&$newSkus) {
            [$base, $inMaster] = $this->resolveOpenBoxBaseSku($i['sku']);
            if ($base !== '' && ! $inMaster) {
                $newSkus[$base] = true;
            }

            return [
                'base' => $base,
                'qty' => (int) $i['quantity'],
                'reason' => trim((string) ($i['reason'] ?? '')),
            ];
        });

        if ($items->contains(fn ($i) => $i['base'] === '')) {
            return response()->json(['success' => false, 'message' => 'Enter a SKU for every row. Nothing was saved.'], 422);
        }

        $units = 0;
        try {
            DB::transaction(function () use ($items, &$units) {
                foreach ($items as $i) {
                    $this->addOpenBoxStock($i['base'], $i['qty'], $i['reason']);
                    $units += $i['qty'];
                }
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage() . ' Nothing was saved.'], 422);
        }

        return response()->json([
            'success' => true,
            'message' => "Saved {$items->count()} row(s), net " . ($units > 0 ? '+' : '') . "{$units} unit(s)."
                . ($newSkus ? ' New SKU(s) added: ' . implode(', ', array_keys($newSkus)) . '.' : ''),
            'new_skus' => array_keys($newSkus),
            'count' => $items->count(),
            'units' => $units,
        ]);
    }

    /**
     * Clean a typed / selected SKU into its base SKU (no OPENBOX suffix, single spaces).
     * A SKU that exists in Product Master (case-insensitive) is returned in its Product Master spelling;
     * anything else is accepted as a brand-new SKU. Returns [base sku, exists in Product Master].
     */
    private function resolveOpenBoxBaseSku(string $typed): array
    {
        $base = trim(preg_replace('/\s+/u', ' ', OpenboxInventory::baseFromSku($typed)));
        if ($base === '') {
            return ['', false];
        }

        $pmSku = ProductMaster::query()->where('sku', $base)->value('sku');

        // a SKU that is not in Product Master is stored upper-case so "et 10 xyz" and "ET 10 XYZ" are the same SKU
        return $pmSku ? [(string) $pmSku, true] : [mb_strtoupper($base), false];
    }

    /**
     * Add $qty units to "<base> OPENBOX" (created if missing); a negative $qty reduces the stock instead.
     * Writes the history log. Throws DomainException if a reduction would go below zero.
     */
    private function addOpenBoxStock(string $baseSku, int $qty, string $reason): OpenboxInventory
    {
        $newSku = OpenboxInventory::makeSku($baseSku);

        $row = OpenboxInventory::firstOrNew(['sku' => $newSku]);
        $oldQty = (int) ($row->quantity ?? 0);
        $oldReason = $row->reason;

        if ($qty < 0 && $oldQty + $qty < 0) {
            throw new \DomainException($row->exists
                ? "Cannot reduce {$newSku} by " . abs($qty) . ": only {$oldQty} in stock."
                : "{$newSku} is not in Open Box inventory yet, so there is nothing to reduce.");
        }
        $row->base_sku = $baseSku;
        $row->quantity = $oldQty + $qty;
        $row->warehouse_id = OpenboxInventory::WAREHOUSE_ID;
        if ($reason !== '') {
            $row->reason = $reason;
        }
        $row->approved_by = Auth::user()->name ?? 'N/A';
        $row->approved_at = Carbon::now('America/New_York');
        $row->save();

        OpenboxInventoryLog::record(
            $newSku, $qty > 0 ? 'added' : 'reduced', $oldQty, (int) $row->quantity, $oldReason, $row->reason, 'openbox', (int) $row->id
        );

        return $row;
    }

    public function showroomGodown(Request $request)
    {
        $warehouseId = 3;
        $data = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.showroom-godown', compact('data'));
    }

    public function usedItemGodown(Request $request)
    {
        $warehouseId = 4;
        $data = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.useditem-godown', compact('data'));
    }

    public function trashGodown(Request $request)
    {
        $warehouseId = 5;
        $trashData = Inventory::with('warehouse')->where('warehouse_id', $warehouseId)->get();
        $incomingData = IncomingData::with('warehouse')->where('warehouse_id', $warehouseId)->get();
        $data = $trashData->merge($incomingData)->values();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.trash-godown', compact('data'));
    }


    public function mainGodown(Request $request)
    {
        $warehouseId = 6;
        $data = IncomingData::with('warehouse')->where('warehouse_id', $warehouseId)->get();

        if ($request->ajax()) {
            return response()->json(['data' => $data]);
        }

        return view('warehouses.main-godown', compact('data'));
    }


}


