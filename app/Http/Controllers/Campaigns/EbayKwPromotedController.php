<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Models\Ebay2PriorityReport;
use App\Models\EbayPriorityReport;
use App\Models\ProductMaster;
use App\Models\ShopifySku;
use App\Services\Amazon\AmazonBidUtilizationService;
use App\Support\AmazonAcosSbgtRule;
use App\Support\AmazonAdsBgtCvrRule;
use App\Support\AmazonAdsBgtDilRule;
use App\Support\AmazonAdsSbgt;
use App\Support\AmazonAdsSbidRule;
use App\Support\Ebay2PromotedBudgetCap;
use App\Support\EbayKwPromotedRules;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EbayKwPromotedController extends Controller
{
    public function index()
    {
        $cfg = $this->cfg();
        $prefix = $this->account() === 'ebay2' ? 'ebay2.kw.promoted' : 'ebay.kw.promoted';

        return view('campaign.ebay-kw-promoted', [
            'pageTitle' => $cfg['title'],
            'csvName' => $cfg['csv'],
            'dataRoute' => $cfg['data_route'],
            'pullRoute' => $cfg['pull_route'],
            'statusRoute' => $cfg['status_route'],
            'sbidRuleUrl' => route($prefix.'.sbid-rule'),
            'budgetRulesUrl' => route($prefix.'.bgt-rules'),
            'acosBands' => EbayKwPromotedRules::load($this->account())['acos']['bands'],
            'utilAfterBgt' => $this->account() === 'ebay2',
            'budgetCap' => $this->account() === 'ebay2' ? Ebay2PromotedBudgetCap::load() : null,
        ]);
    }

    public function saveBudgetCap(Request $request): JsonResponse
    {
        $rule = $request->validate([
            'enabled' => 'required|boolean',
            'acos_from' => 'required|numeric|between:0,100000',
            'acos_cap' => 'required|integer|between:0,9999',
            'high_acos_from' => 'required|numeric|between:0,100000|gt:acos_from',
            'high_acos_cap' => 'required|integer|between:0,9999',
            'dil_above' => 'required|numeric|between:0,100000',
            'dil_cap' => 'required|integer|between:0,9999',
        ], ['high_acos_from.gt' => 'The second ACOS threshold must be higher than the first.']);
        $rule['enabled'] = $request->boolean('enabled');
        Ebay2PromotedBudgetCap::save($rule);

        return response()->json(['rule' => $rule]);
    }

    public function sbidRule(Request $request): JsonResponse
    {
        $account = $this->account();
        if ($request->isMethod('post')) {
            $input = $request->validate(array_fill_keys(array_keys(AmazonAdsSbidRule::defaults()), 'required|numeric'));
            try {
                $rules = EbayKwPromotedRules::save($account, ['sbid' => $input]);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        } else {
            $rules = EbayKwPromotedRules::load($account);
        }

        return response()->json(['rule' => $rules['sbid']])->header('Cache-Control', 'no-store');
    }

    public function budgetRules(Request $request): JsonResponse
    {
        $account = $this->account();
        $keys = $account === 'ebay2' ? ['acos', 'cvr', 'dil'] : ['acos'];
        if ($request->isMethod('post')) {
            $validation = [];
            foreach ($keys as $key) {
                $amount = $key === 'acos' ? 'sbgt' : 'bgt';
                $validation["$key.bands"] = 'required|array|min:1';
                $validation["$key.bands.*.{$key}_from"] = 'required|numeric';
                $validation["$key.bands.*.{$key}_to"] = "required|numeric|gte:$key.bands.*.{$key}_from";
                $validation["$key.bands.*.$amount"] = 'required|numeric';
                $validation["$key.bands.*.label"] = 'nullable|string';
                $validation["$key.bands.*.color"] = ['nullable', 'regex:/^#[0-9a-f]{6}$/i'];
            }
            $input = $request->validate($validation);
            try {
                $rules = EbayKwPromotedRules::save($account, $input);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['message' => $e->getMessage()], 422);
            }
        } else {
            $rules = array_intersect_key(EbayKwPromotedRules::load($account), array_flip($keys));
        }

        return response()->json(['rules' => $rules])->header('Cache-Control', 'no-store');
    }

    /**
     * Running Promoted Listings Priority (COST_PER_CLICK) campaigns from the
     * eBay Marketing API, with L30 / L7 / L2 / L1 results from the Priority report.
     */
    public function data(): JsonResponse
    {
        $token = $this->accessToken();
        if ($token === null) {
            return response()->json([
                'data' => [],
                'count' => 0,
                'error' => $this->cfg()['title'].' token failed. Check the eBay app credentials.',
            ], 502);
        }

        try {
            $campaigns = $this->runningPriorityCampaigns($token);
        } catch (\Throwable $e) {
            Log::warning('ebay KW promoted campaign fetch failed: '.$e->getMessage());

            return response()->json([
                'data' => [],
                'count' => 0,
                'error' => 'eBay campaign API failed: '.$e->getMessage(),
            ], 502);
        }

        $campaigns = array_merge($campaigns, $this->priorityResultCampaigns(array_column($campaigns, 'campaign_id')));
        $metrics = $this->metricsByCampaign(array_column($campaigns, 'campaign_id'));
        $rows = [];
        foreach ($campaigns as $campaign) {
            $byRange = $metrics[$campaign['campaign_id']] ?? [];
            $rows[] = array_merge($campaign, [
                'l30' => $this->window($byRange['L30'] ?? null),
                'l7' => $this->window($byRange['L7'] ?? null),
                'l2' => $this->window($byRange['L2'] ?? null),
                'l1' => $this->window($byRange['L1'] ?? null),
            ]);
        }

        $rows = $this->attachInventory($rows);
        $rows = $this->attachSuggested($rows);
        usort($rows, static fn ($a, $b) => strcasecmp($a['campaign_name'], $b['campaign_name']));

        $running = count(array_filter($rows, static fn ($row) => $row['status'] === 'RUNNING'));

        return response()->json([
            'data' => $rows,
            'count' => count($rows),
            'running' => $running,
            'fetched_at' => now()->format('Y-m-d H:i'),
            'results_pulled_at' => $this->latestReportAt($metrics),
        ]);
    }

    public function pull(): JsonResponse
    {
        if ($this->pullRunning()) {
            return response()->json(['running' => true, 'message' => 'A Priority results pull is already running.']);
        }

        $php = PHP_BINARY ?: 'php';
        if (stripos($php, 'fpm') !== false || stripos($php, 'cgi') !== false) {
            $cli = trim((string) shell_exec('command -v php 2>/dev/null'));
            if ($cli !== '') {
                $php = $cli;
            }
        }

        $flag = $this->pullFlag();
        @file_put_contents($flag, (string) time());
        $log = storage_path('logs/'.$this->cfg()['log']);
        $cmd = escapeshellarg($php).' '.escapeshellarg(base_path('artisan')).' '.$this->cfg()['command'];
        exec('nohup sh -c '.escapeshellarg($cmd.'; rm -f '.escapeshellarg($flag)).' >> '.escapeshellarg($log).' 2>&1 &');

        return response()->json([
            'running' => true,
            'message' => 'Pulling Promoted Listings Priority results from eBay.',
        ]);
    }

    public function pullStatus(): JsonResponse
    {
        return response()->json([
            'running' => $this->pullRunning(),
        ]);
    }

    private function accessToken(): ?string
    {
        $cfg = $this->cfg();
        $cached = Cache::get($cfg['token_cache']);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $clientId = config($cfg['services'].'.app_id');
        $clientSecret = config($cfg['services'].'.cert_id');
        $refresh = config($cfg['services'].'.refresh_token');
        if (!$clientId || !$clientSecret || !$refresh) {
            return null;
        }

        try {
            $response = Http::asForm()
                ->withBasicAuth($clientId, $clientSecret)
                ->timeout(30)
                ->post('https://api.ebay.com/identity/v1/oauth2/token', [
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $refresh,
                    'scope' => 'https://api.ebay.com/oauth/api_scope/sell.marketing',
                ]);
        } catch (\Throwable $e) {
            Log::warning('ebay KW promoted token failed: '.$e->getMessage());

            return null;
        }

        if (!$response->successful()) {
            Log::warning('ebay KW promoted token refresh: '.$response->body());

            return null;
        }

        $token = $response->json('access_token');
        if (!is_string($token) || $token === '') {
            return null;
        }

        Cache::put($this->cfg()['token_cache'], $token, now()->addMinutes(50));

        return $token;
    }

    /**
     * @return list<array{campaign_id:string,campaign_name:string,status:string,daily_budget:float,funding:string}>
     */
    private function runningPriorityCampaigns(string $token): array
    {
        $rows = [];
        $limit = 200;
        $offset = 0;

        do {
            $response = Http::withToken($token)
                ->timeout(120)
                ->get('https://api.ebay.com/sell/marketing/v1/ad_campaign', [
                    'campaign_status' => 'RUNNING',
                    'limit' => $limit,
                    'offset' => $offset,
                ]);

            if ($response->status() === 400 && $offset === 0) {
                $response = Http::withToken($token)
                    ->timeout(120)
                    ->get('https://api.ebay.com/sell/marketing/v1/ad_campaign', [
                        'limit' => $limit,
                        'offset' => $offset,
                    ]);
            }

            if (!$response->ok()) {
                throw new \RuntimeException('campaign list HTTP '.$response->status());
            }

            $data = $response->json();
            $batch = $data['campaigns'] ?? [];
            $total = (int) ($data['total'] ?? 0);

            foreach ($batch as $campaign) {
                $status = strtoupper((string) ($campaign['campaignStatus'] ?? ''));
                $funding = strtoupper((string) ($campaign['fundingStrategy']['fundingModel'] ?? ''));
                $id = (string) ($campaign['campaignId'] ?? '');
                if ($id === '' || $status !== 'RUNNING' || $funding !== 'COST_PER_CLICK') {
                    continue;
                }

                $rows[] = [
                    'campaign_id' => $id,
                    'campaign_name' => (string) ($campaign['campaignName'] ?? ''),
                    'status' => $status,
                    'daily_budget' => (float) ($campaign['budget']['daily']['amount']['value'] ?? 0),
                    'funding' => 'COST_PER_CLICK',
                ];
            }

            $offset += $limit;
            $more = $batch !== [] && ($total === 0 ? count($batch) === $limit : $offset < $total);
        } while ($more);

        return $rows;
    }

    /**
     * Priority report campaigns that have clicks, impressions, or sales,
     * including ones eBay no longer has as RUNNING.
     *
     * @param  list<string>  $already
     * @return list<array{campaign_id:string,campaign_name:string,status:string,daily_budget:float,funding:string}>
     */
    private function priorityResultCampaigns(array $already): array
    {
        $have = array_flip($already);
        $out = [];

        $query = $this->reports()
            ->whereIn('report_range', ['L30', 'L7', 'L2', 'L1'])
            ->where(function ($query) {
                $query->where('cpc_clicks', '>', 0)
                    ->orWhere('cpc_impressions', '>', 0)
                    ->orWhere('cpc_attributed_sales', '>', 0);
            });
        if ($this->cfg()['filter_funding']) {
            $query->where(function ($query) {
                $query->where('funding_model', 'COST_PER_CLICK')
                    ->orWhereNull('funding_model')
                    ->orWhere('funding_model', '');
            });
        }
        $query->orderByRaw("FIELD(report_range, 'L30', 'L7', 'L2', 'L1')")
            ->get()
            ->each(function (Model $row) use (&$out, $have) {
                $id = (string) $row->campaign_id;
                if ($id === '' || isset($have[$id]) || isset($out[$id])) {
                    return;
                }
                $out[$id] = [
                    'campaign_id' => $id,
                    'campaign_name' => (string) $row->campaign_name,
                    'status' => strtoupper((string) ($row->campaignStatus ?: '')),
                    'daily_budget' => (float) ($row->campaignBudgetAmount ?? 0),
                    'funding' => 'COST_PER_CLICK',
                ];
            });

        return array_values($out);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, array<string, EbayPriorityReport>>
     */
    private function metricsByCampaign(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $out = [];
        $this->reports()
            ->whereIn('campaign_id', $ids)
            ->whereIn('report_range', ['L30', 'L7', 'L2', 'L1'])
            ->orderBy('updated_at')
            ->get()
            ->each(function (Model $row) use (&$out) {
                $out[(string) $row->campaign_id][(string) $row->report_range] = $row;
            });

        return $out;
    }

    /** @param  array<string, array<string, EbayPriorityReport>>  $metrics */
    private function latestReportAt(array $metrics): ?string
    {
        $latest = null;
        foreach ($metrics as $ranges) {
            foreach ($ranges as $row) {
                $at = $row->updated_at;
                if ($at && ($latest === null || $at->gt($latest))) {
                    $latest = $at;
                }
            }
        }

        return $latest?->format('Y-m-d H:i');
    }

    /**
     * SBGT and SBID from the same rules as /amazon-ads/all.
     * SBGT = BGT ACOS + Bgt CVR + Bgt Dil (floored). This page has no views, price, reviews, GPFT, or flag.
     * SBID compares UB7 and UB1, then L1 / L2 / L7 CPC, the same way Amazon does.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachSuggested(array $rows): array
    {
        $rules = EbayKwPromotedRules::load($this->account());
        $cap = $this->account() === 'ebay2' ? Ebay2PromotedBudgetCap::load() : null;
        foreach ($rows as &$row) {
            $budget = (float) ($row['daily_budget'] ?? 0);
            $util = function (string $key, int $times) use ($row, $budget): float {
                $spend = (float) ($row[$key]['spend'] ?? 0);

                return $budget > 0 ? ($spend / $budget) * $times * 100 : 0.0;
            };
            $cpc = function (string $key) use ($row): float {
                return (float) ($row[$key]['cpc'] ?? 0);
            };

            try {
                $bid = AmazonBidUtilizationService::sbidFromUb2Ub1Cpc(
                    $util('l7', 7),
                    $util('l1', 1),
                    $cpc('l1'),
                    $cpc('l2'),
                    $cpc('l7'),
                    rule: $rules['sbid']
                );
                $row['sbid'] = $bid['sbid'];
            } catch (\Throwable $e) {
                $row['sbid'] = null;
            }

            try {
                $l30 = $row['l30'] ?? [];
                $acos = ! empty($l30['present']) ? (float) $l30['acos'] : null;
                $acosPart = $acos !== null ? AmazonAcosSbgtRule::sbgtFromAcosAndBands($acos, $rules['acos']['bands']) : null;
                $cvrPart = AmazonAdsBgtCvrRule::apply((float) ($l30['cvr'] ?? 0), $rules['cvr'])['bgt'] ?? null;
                $dilPart = AmazonAdsBgtDilRule::apply($row['dil'] ?? null, $rules['dil'])['bgt'] ?? null;
                $sbgt = AmazonAdsSbgt::sumFromParts(null, $cvrPart, $acosPart, null, null, $dilPart);
                $row['sbgt'] = $cap === null ? $sbgt : Ebay2PromotedBudgetCap::apply(
                    $cap, $sbgt, $acos, $row['inv'] > 0 ? $row['dil'] : null
                );
            } catch (\Throwable $e) {
                $row['sbgt'] = null;
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Parent Shopify INV and Dil (OV L30 ÷ INV), same totals as the eBay analytics parent row.
     * Campaign "PARENT {name} KW" maps to product_master.parent "{name}".
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function attachInventory(array $rows): array
    {
        $keys = [];
        foreach ($rows as $row) {
            $key = $this->parentKey((string) ($row['campaign_name'] ?? ''));
            if ($key !== null) {
                $keys[$key] = true;
            }
        }

        $totals = $this->parentInventory(array_keys($keys));
        foreach ($rows as &$row) {
            $key = $this->parentKey((string) ($row['campaign_name'] ?? ''));
            $hit = $key !== null ? ($totals[$key] ?? null) : null;
            $inv = (int) round((float) ($hit['inv'] ?? 0));
            $l30 = (float) ($hit['l30'] ?? 0);
            $row['inv'] = $inv;
            $row['dil'] = $inv > 0 ? round(($l30 / $inv) * 100, 2) : 0.0;
        }
        unset($row);

        return $rows;
    }

    private function parentKey(string $name): ?string
    {
        $name = strtoupper(trim((string) preg_replace('/\s+/u', ' ', $name)));
        if (str_ends_with($name, ' KW')) {
            $name = trim(substr($name, 0, -3));
        }
        if (! str_starts_with($name, 'PARENT ')) {
            return null;
        }
        $key = trim(substr($name, 7));

        return $key !== '' ? $key : null;
    }

    /**
     * @param  list<string>  $keys  UPPER parent names
     * @return array<string, array{inv: float, l30: float}>
     */
    private function parentInventory(array $keys): array
    {
        if ($keys === []) {
            return [];
        }

        $wanted = array_fill_keys($keys, true);
        $lookup = [];
        foreach ($keys as $key) {
            $lookup[] = $key;
            $lookup[] = 'PARENT '.$key;
        }
        $placeholders = implode(',', array_fill(0, count($lookup), '?'));
        $children = ProductMaster::query()
            ->whereRaw('UPPER(TRIM(parent)) IN ('.$placeholders.')', $lookup)
            ->whereRaw("UPPER(TRIM(sku)) NOT LIKE 'PARENT%'")
            ->get(['sku', 'parent']);

        $skusByParent = [];
        foreach ($children as $pm) {
            $key = strtoupper(trim((string) preg_replace('/\s+/u', ' ', (string) $pm->parent)));
            if (str_starts_with($key, 'PARENT ')) {
                $key = trim(substr($key, 7));
            }
            if (! isset($wanted[$key]) || $pm->sku === null || $pm->sku === '') {
                continue;
            }
            $skusByParent[$key][] = (string) $pm->sku;
        }

        $shopify = ShopifySku::mapByProductSkus(array_merge(...array_values($skusByParent ?: [[]])));
        $out = [];
        foreach ($skusByParent as $key => $skus) {
            $inv = 0.0;
            $l30 = 0.0;
            foreach ($skus as $sku) {
                $hit = $shopify->get($sku);
                if ($hit === null) {
                    continue;
                }
                $inv += (float) ($hit->inv ?? 0);
                $l30 += (float) ($hit->quantity ?? 0);
            }
            $out[$key] = ['inv' => $inv, 'l30' => $l30];
        }

        return $out;
    }

    /** @return array<string, float|int> */
    private function window(?Model $row): array
    {
        if ($row === null) {
            return [
                'present' => false,
                'impressions' => 0,
                'clicks' => 0,
                'sold' => 0,
                'sales' => 0.0,
                'spend' => 0.0,
                'acos' => 0.0,
                'roas' => 0.0,
                'cpc' => 0.0,
                'ctr' => 0.0,
                'cvr' => 0.0,
            ];
        }

        $spend = $this->money($row->cpc_ad_fees_payout_currency ?: $row->cpc_ad_fees_listingsite_currency);
        $sales = $this->money($row->cpc_sale_amount_payout_currency ?: $row->cpc_sale_amount_listingsite_currency);
        $clicks = (int) ($row->cpc_clicks ?? 0);
        $sold = (int) ($row->cpc_attributed_sales ?? 0);
        $impr = (int) ($row->cpc_impressions ?? 0);

        return [
            'present' => true,
            'impressions' => $impr,
            'clicks' => $clicks,
            'sold' => $sold,
            'sales' => round($sales, 2),
            'spend' => round($spend, 2),
            'acos' => $sales > 0 ? round($spend / $sales * 100, 1) : ($spend > 0 ? 100.0 : 0.0),
            'roas' => $spend > 0 ? round($sales / $spend, 2) : 0.0,
            'cpc' => $clicks > 0 ? round($spend / $clicks, 2) : round($this->money($row->cost_per_click), 2),
            'ctr' => $impr > 0 ? round($clicks / $impr * 100, 2) : round((float) ($row->cpc_ctr ?? 0), 2),
            'cvr' => $clicks > 0 ? round($sold / $clicks * 100, 2) : round((float) ($row->cpc_conversion_rate ?? 0), 2),
        ];
    }

    private function money(mixed $value): float
    {
        return (float) str_replace(['USD ', 'USD', ','], '', (string) ($value ?? '0'));
    }

    private function account(): string
    {
        return request()->route('account') === 'ebay2' ? 'ebay2' : 'ebay1';
    }

    /** @return array{title:string,csv:string,services:string,model:class-string<Model>,command:string,token_cache:string,log:string,flag:string,data_route:string,pull_route:string,status_route:string,filter_funding:bool} */
    private function cfg(): array
    {
        if ($this->account() === 'ebay2') {
            return [
                'title' => 'eBay 2 KW Promoted',
                'csv' => 'ebay2-kw-promoted.csv',
                'services' => 'services.ebay2',
                'model' => Ebay2PriorityReport::class,
                'command' => 'app:ebay2-campaign-reports',
                'token_cache' => 'ebay2_kw_promoted_token',
                'log' => 'ebay2_kw_promoted_pull.log',
                'flag' => 'ebay2_kw_promoted.pull',
                'data_route' => 'ebay2.kw.promoted.data',
                'pull_route' => 'ebay2.kw.promoted.pull',
                'status_route' => 'ebay2.kw.promoted.pull.status',
                'filter_funding' => true,
            ];
        }

        return [
            'title' => 'eBay KW Promoted',
            'csv' => 'ebay-kw-promoted.csv',
            'services' => 'services.ebay',
            'model' => EbayPriorityReport::class,
            'command' => 'app:ebay-campaign-reports',
            'token_cache' => 'ebay1_kw_promoted_token',
            'log' => 'ebay_kw_promoted_pull.log',
            'flag' => 'ebay_kw_promoted.pull',
            'data_route' => 'ebay.kw.promoted.data',
            'pull_route' => 'ebay.kw.promoted.pull',
            'status_route' => 'ebay.kw.promoted.pull.status',
            'filter_funding' => false,
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Model> */
    private function reports()
    {
        $model = $this->cfg()['model'];

        return $model::query();
    }

    private function pullFlag(): string
    {
        return storage_path('app/'.$this->cfg()['flag']);
    }

    private function pullRunning(): bool
    {
        $flag = $this->pullFlag();

        return is_file($flag) && (time() - (int) filemtime($flag)) < 10800;
    }
}
