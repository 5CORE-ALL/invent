<?php

namespace App\Services;

use App\Models\AmazonAdsNar;
use App\Models\AmazonAdsPauseRuleState;
use App\Models\AmazonSbCampaignReport;
use App\Models\AmazonSpCampaignReport;
use App\Services\FbaInventoryService;
use App\Support\AmazonAcosSbgtRule;
use App\Support\AmazonAdsAcosPauseRules;
use App\Support\AmazonAdsCampaignSkuMetrics;
use App\Support\AmazonAdsDesiredSbgtResolver;
use App\Support\AmazonAdsPauseRule;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluate Dil% against latest SP/SB campaigns and push PAUSED to Amazon for
 * PARENT and child SKU campaigns. Only PARENT campaigns are turned back on.
 */
class AmazonAdsPauseRuleApplicator
{
    /** @var array<string, string> */
    private array $reasonsByCid = [];

    /** @var array<string, string> */
    private array $namesByCid = [];

    /** @var array<string, string> */
    private array $queuedPauseNames = [];

    /** @var array<string, string> */
    private array $queuedEnableNames = [];

    private bool $trackRuleState = false;

    public function __construct(
        private readonly AmazonAdsService $ads
    ) {}

    /**
     * @return array{
     *     paused: int,
     *     enabled: int,
     *     unchanged: int,
     *     skipped: int,
     *     failed: int,
     *     errors: list<string>
     * }
     */
    public function applyAll(bool $dryRun = false): array
    {
        @ini_set('max_execution_time', '300');
        @ini_set('memory_limit', '512M');

        $this->queuedPauseNames = [];
        $this->queuedEnableNames = [];
        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
            'paused_names' => [],
            'enabled_names' => [],
        ];

        $rule = AmazonAdsPauseRule::resolvedRule();
        $hasCampaign = AmazonAdsPauseRule::hasCampaignBands($rule);
        if ($hasCampaign) {
            $sp = $this->collectLatestCampaigns('sp');
            $sb = $this->collectLatestCampaigns('sb');
            $names = array_values(array_unique(array_filter(array_merge(
                array_column($sp, 'campaignName'),
                array_column($sb, 'campaignName')
            ), static fn ($n) => is_string($n) && trim($n) !== '')));
            $familyByName = AmazonAdsCampaignSkuMetrics::parentFamiliesForCampaignNames($names);
            $parentNames = [];
            foreach ($familyByName as $fam) {
                $fam = trim((string) $fam);
                if ($fam !== '') {
                    $parentNames[] = 'PARENT '.$fam;
                }
            }
            $metricsByName = AmazonAdsCampaignSkuMetrics::mapForCampaignNames(array_values(array_unique(array_merge($names, $parentNames))));
            $parentDilByFam = AmazonAdsCampaignSkuMetrics::parentDilByFamilyFromMetrics($metricsByName);

            $this->applyChannel('sp', $sp, $rule, $metricsByName, $familyByName, $parentDilByFam, $dryRun, $stats);
            $this->applyChannel('sb', $sb, $rule, $metricsByName, $familyByName, $parentDilByFam, $dryRun, $stats);
        }

        $acosKeys = AmazonAdsAcosPauseRules::enabledKeys($rule);
        if ($acosKeys !== []) {
            $this->applyAcosRules($acosKeys, $dryRun, $stats);
        }

        $again = $this->pauseReactivatedChildCampaigns($dryRun);
        $stats['paused'] += (int) ($again['paused'] ?? 0);
        $stats['unchanged'] += (int) ($again['unchanged'] ?? 0);
        $stats['skipped'] += (int) ($again['skipped'] ?? 0);
        $stats['failed'] += (int) ($again['failed'] ?? 0);
        foreach ($again['errors'] ?? [] as $err) {
            $stats['errors'][] = $err;
        }
        foreach ($again['paused_names'] ?? [] as $name) {
            $this->queuedPauseNames[] = $name;
        }

        $stats['paused_names'] = array_values(array_unique(array_filter($this->queuedPauseNames)));
        $stats['enabled_names'] = array_values(array_unique(array_filter($this->queuedEnableNames)));

        if (! $hasCampaign && $acosKeys === [] && $stats['paused'] === 0) {
            $stats['errors'][] = 'No pause rule is ON — Amazon was not updated.';
            Log::warning('amazon:ads-pause-rule skipped: all pause rules are off.');
        }

        return $stats;
    }

    /**
     * Rules 2-4: pause a parent's KW / PT / HL campaigns while that ad type's ACOS% is red on
     * /amazon-ads/missing. Only ENABLED campaigns are paused; nothing is ever turned back on here.
     *
     * @param  list<string>  $keys  kw / pt / hl
     * @param  array<string, mixed>  $stats
     */
    private function applyAcosRules(array $keys, bool $dryRun, array &$stats): void
    {
        $red = AmazonAdsAcosPauseRules::redCampaigns($keys);
        if ($red === []) {
            return;
        }
        $this->trackRuleState = true;
        $latest = [];
        foreach (['sp', 'sb'] as $channel) {
            foreach ($this->collectLatestCampaigns($channel) as $row) {
                $latest[$channel][AmazonAdsPauseRule::normalizeCampaignName($row['campaignName'])] = $row;
            }
        }

        $pauseIds = ['sp' => [], 'sb' => []];
        foreach ($red as $hit) {
            $channel = AmazonAdsAcosPauseRules::RULES[$hit['key']]['channel'];
            $row = $latest[$channel][AmazonAdsPauseRule::normalizeCampaignName($hit['campaign_name'])] ?? null;
            if ($row === null) {
                $stats['skipped']++;
                continue;
            }
            if ($row['campaignStatus'] !== AmazonAdsPauseRule::ACTION_ENABLED) {
                $stats['unchanged']++;
                continue;
            }
            $cid = $row['campaign_id'];
            $pauseIds[$channel][] = $cid;
            $this->namesByCid[$cid] = $row['campaignName'];
            $this->reasonsByCid[$cid] = AmazonAdsAcosPauseRules::reason($hit['key'], $hit['acos']);
            $this->queuedPauseNames[$cid] = $row['campaignName'];
        }

        foreach ($pauseIds as $channel => $ids) {
            if ($dryRun) {
                $stats['paused'] += count(array_unique($ids));
            } else {
                $this->pushState($channel, $ids, AmazonAdsPauseRule::ACTION_PAUSED, $stats);
            }
        }
    }

    /**
     * Pause SP or SB campaigns (e.g. grid SBGT is 0 and cannot be pushed as daily budget).
     *
     * @param  'sp'|'sb'  $channel
     * @param  list<string>  $campaignIds
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>}
     */
    public function pauseCampaigns(string $channel, array $campaignIds): array
    {
        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];
        $ids = array_values(array_unique(array_filter(
            array_map(static fn ($id) => trim((string) $id), $campaignIds),
            static fn (string $id): bool => $id !== ''
        )));
        if ($ids === [] || ! in_array($channel, ['sp', 'sb'], true)) {
            return $stats;
        }
        $this->pushState($channel, $ids, AmazonAdsPauseRule::ACTION_PAUSED, $stats);

        return $stats;
    }

    /**
     * NAR (No Ads Run): pause every NAR campaign that is ENABLED on Amazon right now (read live, not from the
     * daily report). Catches a campaign someone turned on in the Amazon console or any other tool.
     *
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>, nar: int}
     */
    public function enforceNar(bool $dryRun = false): array
    {
        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
            'nar' => 0,
        ];
        $byChannel = ['sp' => [], 'sb' => []];
        foreach (AmazonAdsNar::idMap(true) as $cid => $channel) {
            $stats['nar']++;
            if (isset($byChannel[$channel])) {
                $byChannel[$channel][] = (string) $cid;
            } else {
                $stats['skipped']++;
            }
        }
        foreach ($byChannel as $channel => $ids) {
            if ($ids === []) {
                continue;
            }
            try {
                $live = $channel === 'sb'
                    ? $this->ads->listSbCampaignsByIds($ids, ['ENABLED'])
                    : $this->ads->listSpCampaignsByIds($ids, ['ENABLED']);
            } catch (\Throwable $e) {
                $stats['errors'][] = strtoupper($channel).': could not read the NAR campaigns from Amazon: '.self::shortAmazonError($e->getMessage());
                Log::warning('Amazon Ads NAR enforce: live read failed', ['channel' => $channel, 'error' => $e->getMessage()]);

                continue;
            }
            $on = [];
            foreach ($live as $c) {
                $cid = trim((string) ($c['campaignId'] ?? ''));
                if ($cid !== '' && strtoupper(trim((string) ($c['state'] ?? ''))) === 'ENABLED') {
                    $on[$cid] = $cid;
                    $this->namesByCid[$cid] = trim((string) ($c['name'] ?? ''));
                }
            }
            $on = array_values($on);
            $stats['unchanged'] += max(0, count($ids) - count($on));
            if ($on === []) {
                continue;
            }
            if ($dryRun) {
                $stats['paused'] += count($on);

                continue;
            }
            $this->pushState($channel, $on, AmazonAdsPauseRule::ACTION_PAUSED, $stats);
        }

        return $stats;
    }

    /**
     * Pause child SKU campaigns that show Active Again. PARENT Active Again stays on.
     *
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>, paused_names: list<string>}
     */
    public function pauseReactivatedChildCampaigns(bool $dryRun = false): array
    {
        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
            'paused_names' => [],
        ];
        if (! class_exists(AmazonAdsPauseRuleState::class)) {
            return $stats;
        }
        AmazonAdsPauseRuleState::ensureTable();
        $byChannel = ['sp' => [], 'sb' => []];
        $this->trackRuleState = true;
        foreach (AmazonAdsPauseRuleState::query()->whereNotNull('reactivated_at')->get() as $row) {
            $name = trim((string) ($row->campaign_name ?? ''));
            if ($name === '' || AmazonAdsPauseRule::isParentCampaign($name)) {
                $stats['skipped']++;
                continue;
            }
            $ch = in_array($row->channel, ['sp', 'sb'], true) ? $row->channel : 'sp';
            $cid = trim((string) $row->campaign_id);
            if ($cid === '') {
                $stats['skipped']++;
                continue;
            }
            $byChannel[$ch][] = $cid;
            $this->namesByCid[$cid] = $name;
            $this->reasonsByCid[$cid] = 'Pause — SKU Active Again (PARENT stays on)';
            $stats['paused_names'][] = $name;
        }
        $stats['paused_names'] = array_values(array_unique($stats['paused_names']));
        $allIds = array_merge($byChannel['sp'], $byChannel['sb']);
        if ($allIds === []) {
            return $stats;
        }
        if ($dryRun) {
            $stats['paused'] = count($allIds);

            return $stats;
        }
        foreach ($byChannel as $channel => $ids) {
            $chunk = $this->pauseCampaigns($channel, $ids);
            $stats['paused'] += (int) ($chunk['paused'] ?? 0);
            $stats['failed'] += (int) ($chunk['failed'] ?? 0);
            $stats['skipped'] += (int) ($chunk['skipped'] ?? 0);
            foreach ($chunk['errors'] ?? [] as $err) {
                $stats['errors'][] = $err;
            }
        }

        return $stats;
    }

    /**
     * Pause campaigns this job previously turned back on, except an explicit keep list.
     *
     * @param  list<string>  $keepNames
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>, kept: int}
     */
    public function pauseReactivatedExceptNames(array $keepNames, bool $dryRun = false): array
    {
        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
            'kept' => 0,
        ];
        $keep = [];
        foreach ($keepNames as $name) {
            $key = AmazonAdsPauseRule::normalizeCampaignName((string) $name);
            if ($key !== '') {
                $keep[$key] = true;
            }
        }
        $byChannel = ['sp' => [], 'sb' => []];
        $stateIds = [];
        foreach (AmazonAdsPauseRuleState::query()->whereNotNull('reactivated_at')->get() as $row) {
            $key = AmazonAdsPauseRule::normalizeCampaignName((string) ($row->campaign_name ?? ''));
            if (isset($keep[$key])) {
                $stats['kept']++;
                continue;
            }
            $ch = in_array($row->channel, ['sp', 'sb'], true) ? $row->channel : 'sp';
            $byChannel[$ch][] = (string) $row->campaign_id;
            $stateIds[] = $row->id;
        }
        if ($dryRun) {
            $stats['paused'] = count($byChannel['sp']) + count($byChannel['sb']);

            return $stats;
        }
        foreach ($byChannel as $channel => $ids) {
            $chunk = $this->pauseCampaigns($channel, $ids);
            $stats['paused'] += (int) ($chunk['paused'] ?? 0);
            $stats['failed'] += (int) ($chunk['failed'] ?? 0);
            $stats['skipped'] += (int) ($chunk['skipped'] ?? 0);
            foreach ($chunk['errors'] ?? [] as $err) {
                $stats['errors'][] = $err;
            }
        }
        if ($stateIds !== []) {
            AmazonAdsPauseRuleState::query()->whereIn('id', $stateIds)->update(['reactivated_at' => null]);
        }

        return $stats;
    }

    /**
     * Turn named campaigns back on (PAUSED → ENABLED) even if they were leftover rule pauses.
     *
     * @param  list<string>  $campaignNames
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>}
     */
    public function enableCampaignsByNames(array $campaignNames, bool $dryRun = false): array
    {
        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
        ];
        $want = [];
        foreach ($campaignNames as $name) {
            $key = AmazonAdsPauseRule::normalizeCampaignName((string) $name);
            if ($key !== '') {
                $want[$key] = true;
            }
        }
        if ($want === []) {
            return $stats;
        }

        $rule = AmazonAdsPauseRule::resolvedRule();
        $this->trackRuleState = true;
        foreach (['sp', 'sb'] as $channel) {
            $rows = $this->collectLatestCampaigns($channel);
            $names = array_values(array_unique(array_filter(
                array_column($rows, 'campaignName'),
                static fn ($n) => is_string($n) && trim($n) !== ''
            )));
            $metricsByName = AmazonAdsCampaignSkuMetrics::mapForCampaignNames($names);
            $openPauses = AmazonAdsPauseRuleState::openPausesByCampaignId($channel);
            $enableIds = [];
            foreach ($rows as $row) {
                $key = AmazonAdsPauseRule::normalizeCampaignName((string) $row['campaignName']);
                if ($key === '' || ! isset($want[$key])) {
                    continue;
                }
                $campaignName = (string) $row['campaignName'];
                if (! AmazonAdsPauseRule::isParentCampaign($campaignName)) {
                    $stats['skipped']++;
                    continue;
                }
                $status = strtoupper(trim((string) $row['campaignStatus']));
                if ($status === 'ARCHIVED') {
                    $stats['skipped']++;
                    continue;
                }
                $this->namesByCid[$row['campaign_id']] = $campaignName;
                $m = $metricsByName[$row['campaignName']] ?? [];
                $gm = AmazonAdsCampaignSkuMetrics::gridMetricsForPause($m);
                $decision = AmazonAdsPauseRule::decide($rule, [
                    'dil' => $gm['dil'],
                    'parent_dil' => AmazonAdsCampaignSkuMetrics::parentDilForCampaign(
                        $campaignName,
                        AmazonAdsCampaignSkuMetrics::parentFamiliesForCampaignNames([$campaignName]),
                        AmazonAdsCampaignSkuMetrics::parentDilByFamilyFromMetrics($metricsByName)
                    ),
                ], $campaignName);
                $this->reasonsByCid[$row['campaign_id']] = ($decision['status'] ?? '') === AmazonAdsPauseRule::ACTION_PAUSED
                    ? (string) $decision['reason']
                    : AmazonAdsPauseRule::fallbackPauseReason();
                if ($status === AmazonAdsPauseRule::ACTION_ENABLED) {
                    $stats['unchanged']++;
                    continue;
                }
                $open = $openPauses[$row['campaign_id']] ?? null;
                if (! AmazonAdsPauseRule::shouldAutoEnable(
                    $decision,
                    $status,
                    is_array($open) ? ($open['paused_at'] ?? null) : null,
                    null,
                    $campaignName,
                    is_array($open) ? (string) ($open['paused_reason'] ?? '') : ''
                )) {
                    $stats['skipped']++;
                    continue;
                }
                $sku = (string) ($m['sku'] ?? '');
                if ($sku !== '' && FbaInventoryService::blocksEnableForFbaSuffixZeroFbaInv($sku)) {
                    $stats['skipped']++;
                    continue;
                }
                $enableIds[] = $row['campaign_id'];
            }
            if ($dryRun) {
                $stats['enabled'] += count($enableIds);
                continue;
            }
            $this->pushState($channel, $enableIds, AmazonAdsPauseRule::ACTION_ENABLED, $stats);
        }

        return $stats;
    }

    /**
     * Turn PARENT campaigns that are PAUSED on Amazon back on when they are ready to run:
     *   - inventory is available: Inv > 0 and the Dil% pause rule does not hit (same Inv / Dil as the Ads All grid);
     *   - budget is available: the 7-part SBGT of the campaign is above 0 (a $0 SBGT is what pauses an ad) and no
     *     enabled ACOS pause rule (KW / PT / HL red) holds it.
     * The paused state is read LIVE from Amazon (the daily report status can be a day old). Child SKU campaigns are
     * never touched. FBA-suffix SKUs with no FBA stock stay off.
     *
     * @param  list<string>|null  $onlyCampaignIds  limit to these campaign ids (null = every paused PARENT campaign)
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>, candidates: list<array<string, mixed>>, blocked: array<string, int>, paused_parents: int}
     */
    public function activateReadyParents(bool $dryRun = false, ?array $onlyCampaignIds = null): array
    {
        @ini_set('max_execution_time', '300');
        @ini_set('memory_limit', '512M');

        $stats = [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => [],
            'candidates' => [],
            'blocked' => ['inventory' => 0, 'dil' => 0, 'budget' => 0, 'acos_red' => 0, 'fba' => 0, 'nar' => 0],
            'paused_parents' => 0,
        ];
        $only = null;
        if ($onlyCampaignIds !== null) {
            $only = [];
            foreach ($onlyCampaignIds as $id) {
                $id = trim((string) $id);
                if ($id !== '') {
                    $only[$id] = true;
                }
            }
            if ($only === []) {
                return $stats;
            }
        }

        $rule = AmazonAdsPauseRule::resolvedRule();
        // Campaigns an enabled ACOS pause rule (red KW / PT / HL) holds paused.
        $redNames = [];
        $acosKeys = AmazonAdsAcosPauseRules::enabledKeys($rule);
        if ($acosKeys !== []) {
            foreach (AmazonAdsAcosPauseRules::redCampaigns($acosKeys) as $hit) {
                $redNames[AmazonAdsPauseRule::normalizeCampaignName((string) $hit['campaign_name'])] = true;
            }
        }
        $this->trackRuleState = true;

        foreach (['sp', 'sb'] as $channel) {
            try {
                $live = $channel === 'sb'
                    ? $this->ads->listAllSbCampaigns(['PAUSED'])
                    : $this->ads->listAllSpCampaigns(['PAUSED']);
            } catch (\Throwable $e) {
                $stats['errors'][] = strtoupper($channel).': could not read the paused campaigns from Amazon: '.self::shortAmazonError($e->getMessage());
                Log::warning('Amazon Ads activate-ready: live paused list failed', ['channel' => $channel, 'error' => $e->getMessage()]);

                continue;
            }

            $rows = [];
            foreach ($live as $c) {
                $name = trim((string) ($c['name'] ?? ''));
                $cid = trim((string) ($c['campaignId'] ?? ''));
                if ($name === '' || $cid === '' || strtoupper(trim((string) ($c['state'] ?? 'PAUSED'))) !== 'PAUSED') {
                    continue;
                }
                if (! AmazonAdsPauseRule::isParentCampaign($name)) {
                    continue; // child SKU campaigns are never turned back on here
                }
                if ($only !== null && ! isset($only[$cid])) {
                    continue;
                }
                $rows[$cid] = ['campaign_id' => $cid, 'campaignName' => $name];
            }
            $stats['paused_parents'] += count($rows);
            if ($rows === []) {
                continue;
            }
            $rows = array_values($rows);
            $names = array_column($rows, 'campaignName');

            try {
                $budgets = AmazonAdsDesiredSbgtResolver::sbgtForCampaigns($rows, $channel);
                $familyByName = AmazonAdsCampaignSkuMetrics::parentFamiliesForCampaignNames($names);
                $parentNames = [];
                foreach ($familyByName as $fam) {
                    $fam = trim((string) $fam);
                    if ($fam !== '') {
                        $parentNames[] = 'PARENT '.$fam;
                    }
                }
                $metricsByName = AmazonAdsCampaignSkuMetrics::mapForCampaignNames(array_values(array_unique(array_merge($names, $parentNames))));
                $parentDilByFam = AmazonAdsCampaignSkuMetrics::parentDilByFamilyFromMetrics($metricsByName);
                $invByCid = AmazonAdsCampaignSkuMetrics::shopifyInvForCampaignIds(array_column($rows, 'campaign_id'));
            } catch (\Throwable $e) {
                $stats['errors'][] = strtoupper($channel).': could not load inventory / budget: '.self::shortAmazonError($e->getMessage());
                Log::warning('Amazon Ads activate-ready: inventory / budget lookup failed', ['channel' => $channel, 'error' => $e->getMessage()]);

                continue;
            }

            $enableIds = [];
            foreach ($rows as $row) {
                $cid = $row['campaign_id'];
                $name = $row['campaignName'];
                if (AmazonAdsNar::isOn($cid)) {
                    $stats['blocked']['nar']++;

                    continue;
                }
                $digits = preg_replace('/\D+/', '', $cid) ?: '';
                $mSku = AmazonAdsCampaignSkuMetrics::overlayCampaignInventory(
                    is_array($metricsByName[$name] ?? null) ? $metricsByName[$name] : [],
                    $digits !== '' ? ($invByCid[$digits] ?? null) : null
                );
                $gm = AmazonAdsCampaignSkuMetrics::gridMetricsForPause($mSku);
                $inv = isset($mSku['inv']) && is_numeric($mSku['inv']) ? (float) $mSku['inv'] : null;

                if ($inv === null || $inv <= 0) {
                    $stats['blocked']['inventory']++;

                    continue;
                }
                $decision = AmazonAdsPauseRule::decide($rule, [
                    'dil' => $gm['dil'],
                    'parent_dil' => AmazonAdsCampaignSkuMetrics::parentDilForCampaign($name, $familyByName, $parentDilByFam),
                ], $name);
                if (($decision['status'] ?? '') === AmazonAdsPauseRule::ACTION_PAUSED) {
                    $stats['blocked']['dil']++;

                    continue;
                }
                if (isset($redNames[AmazonAdsPauseRule::normalizeCampaignName($name)])) {
                    $stats['blocked']['acos_red']++;

                    continue;
                }
                $sbgt = $budgets[$cid] ?? null;
                if ($sbgt === null || (float) $sbgt <= 0) {
                    $stats['blocked']['budget']++;

                    continue;
                }
                $sku = (string) ($mSku['sku'] ?? '');
                if ($sku !== '' && FbaInventoryService::blocksEnableForFbaSuffixZeroFbaInv($sku)) {
                    $stats['blocked']['fba']++;

                    continue;
                }

                $enableIds[] = $cid;
                $this->namesByCid[$cid] = $name;
                $this->reasonsByCid[$cid] = 'Auto-activate - INV '.rtrim(rtrim(number_format($inv, 2, '.', ''), '0'), '.').' and budget $'.rtrim(rtrim(number_format((float) $sbgt, 2, '.', ''), '0'), '.');
                $stats['candidates'][] = [
                    'channel' => $channel,
                    'campaign_id' => $cid,
                    'campaign_name' => $name,
                    'inv' => $inv,
                    'dil' => $gm['dil'],
                    'sbgt' => (float) $sbgt,
                ];
            }

            if ($dryRun) {
                $stats['enabled'] += count($enableIds);

                continue;
            }
            $this->pushState($channel, $enableIds, AmazonAdsPauseRule::ACTION_ENABLED, $stats);
        }

        return $stats;
    }

    /**
     * Reviews product-ad pause is retired. Child ads are never paused or re-enabled here.
     *
     * @return array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>, scope: string}
     */
    public function applyReviewsProductAds(bool $dryRun = false): array
    {
        return [
            'paused' => 0,
            'enabled' => 0,
            'unchanged' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => ['Reviews product-ad pause was removed. Only PARENT Dil% is applied.'],
            'scope' => 'product_ads',
        ];
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @return list<array{campaign_id: string, campaignName: string, campaignStatus: string, acos: ?float}>
     */
    private function collectLatestCampaigns(string $channel): array
    {
        $table = $channel === 'sb' ? 'amazon_sb_campaign_reports' : 'amazon_sp_campaign_reports';
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'campaign_id')) {
            return [];
        }
        $cols = ['campaign_id', 'campaignName', 'campaignStatus', 'cost'];
        if (Schema::hasColumn($table, 'spend')) {
            $cols[] = 'spend';
        }
        if (Schema::hasColumn($table, 'sales30d')) {
            $cols[] = 'sales30d';
        }
        if (Schema::hasColumn($table, 'sales')) {
            $cols[] = 'sales';
        }
        if (Schema::hasColumn($table, 'pink_dil_paused_at')) {
            $cols[] = 'pink_dil_paused_at';
        }
        $query = $channel === 'sb'
            ? AmazonSbCampaignReport::query()
            : AmazonSpCampaignReport::query();
        if (Schema::hasColumn($table, 'report_date_range')) {
            $query->where('report_date_range', 'L30');
        }
        $profileId = trim($this->ads->resolvedProfileId());
        if ($profileId !== '' && Schema::hasColumn($table, 'profile_id')) {
            $query->where(function ($q) use ($profileId) {
                $q->where('profile_id', $profileId)
                    ->orWhereNull('profile_id')
                    ->orWhere('profile_id', '');
            });
        }
        $rows = $query
            ->whereNotNull('campaign_id')
            ->where('campaign_id', '!=', '')
            ->orderByDesc('id')
            ->get($cols);

        $seen = [];
        $stampedAt = [];
        foreach ($rows as $row) {
            $cid = trim((string) ($row->campaign_id ?? ''));
            $pink = trim((string) ($row->pink_dil_paused_at ?? ''));
            if ($cid === '' || $pink === '') {
                continue;
            }
            if (! isset($stampedAt[$cid]) || $pink > $stampedAt[$cid]) {
                $stampedAt[$cid] = $pink;
            }
        }
        $out = [];
        foreach ($rows as $row) {
            $cid = trim((string) ($row->campaign_id ?? ''));
            if ($cid === '' || isset($seen[$cid])) {
                continue;
            }
            $seen[$cid] = true;
            $status = strtoupper(trim((string) ($row->campaignStatus ?? '')));
            $out[] = [
                'campaign_id' => $cid,
                'campaignName' => trim((string) ($row->campaignName ?? '')),
                'campaignStatus' => $status,
                'acos' => AmazonAcosSbgtRule::acosPercentForSbgtFromReportRow($row->toArray()),
                'paused_at' => $stampedAt[$cid] ?? null,
            ];
        }

        return $out;
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @param  list<array{campaign_id: string, campaignName: string, campaignStatus: string, acos: ?float}>  $rows
     * @param  array<string, mixed>  $rule
     * @param  array<string, array{sku: string, price: ?float, dil: ?float, inv: ?float, l30: ?float, rating?: ?float}>  $metricsByName
     * @param  array<string, string>  $familyByName
     * @param  array<string, float>  $parentDilByFam
     * @param  array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>}  $stats
     */
    private function applyChannel(
        string $channel,
        array $rows,
        array $rule,
        array $metricsByName,
        array $familyByName,
        array $parentDilByFam,
        bool $dryRun,
        array &$stats
    ): void {
        $pauseIds = [];
        $enableIds = [];
        $this->trackRuleState = true;
        $openPauses = AmazonAdsPauseRuleState::openPausesByCampaignId($channel);
        foreach ($rows as $row) {
            $status = $row['campaignStatus'];
            $campaignName = (string) $row['campaignName'];
            if ($status === 'ARCHIVED') {
                $stats['skipped']++;
                continue;
            }
            $m = $metricsByName[$campaignName] ?? ['price' => null, 'dil' => null, 'sku' => ''];
            $gm = AmazonAdsCampaignSkuMetrics::gridMetricsForPause($m);
            $decision = AmazonAdsPauseRule::decide($rule, [
                'dil' => $gm['dil'],
                'parent_dil' => AmazonAdsCampaignSkuMetrics::parentDilForCampaign(
                    $campaignName,
                    $familyByName,
                    $parentDilByFam
                ),
            ], $campaignName);
            $desired = $decision['status'];
            $this->namesByCid[$row['campaign_id']] = $campaignName;
            $this->reasonsByCid[$row['campaign_id']] = (string) ($decision['reason'] ?? AmazonAdsPauseRule::fallbackPauseReason());
            $open = $openPauses[$row['campaign_id']] ?? null;
            $pausedAt = is_array($open) ? ($open['paused_at'] ?? null) : null;
            $pausedReason = is_array($open) ? (string) ($open['paused_reason'] ?? '') : '';
            if ($desired === AmazonAdsPauseRule::ACTION_PAUSED) {
                if ($status === AmazonAdsPauseRule::ACTION_PAUSED) {
                    // Keep Dil stamps only. Do not rewrite Price / pink / manual
                    // pauses as Dil — that would later enable old ads.
                    if (is_array($open) && AmazonAdsPauseRule::isDilPauseReason($pausedReason)) {
                        AmazonAdsPauseRuleState::recordPause(
                            $channel,
                            $row['campaign_id'],
                            $campaignName,
                            $this->reasonsByCid[$row['campaign_id']]
                        );
                    }
                    $stats['unchanged']++;
                    continue;
                }
                $pauseIds[] = $row['campaign_id'];
                $this->queuedPauseNames[$row['campaign_id']] = $campaignName;
                continue;
            }
            if (AmazonAdsPauseRule::shouldAutoEnable($decision, $status, $pausedAt, null, $campaignName, $pausedReason)) {
                $sku = (string) ($m['sku'] ?? '');
                if ($sku !== '' && FbaInventoryService::blocksEnableForFbaSuffixZeroFbaInv($sku)) {
                    $stats['skipped']++;
                    continue;
                }
                $enableIds[] = $row['campaign_id'];
                $this->queuedEnableNames[$row['campaign_id']] = $campaignName;
                continue;
            }
            $stats['unchanged']++;
        }

        if ($dryRun) {
            $stats['paused'] += count($pauseIds);
            $stats['enabled'] += count($enableIds);

            return;
        }

        $this->pushState($channel, $pauseIds, AmazonAdsPauseRule::ACTION_PAUSED, $stats);
        $this->pushState($channel, $enableIds, AmazonAdsPauseRule::ACTION_ENABLED, $stats);
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @param  list<string>  $campaignIds
     * @param  array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>}  $stats
     */
    private function pushState(string $channel, array $campaignIds, string $state, array &$stats): void
    {
        $campaignIds = array_values(array_unique(array_filter($campaignIds, static fn ($id) => trim((string) $id) !== '')));
        if ($state === AmazonAdsPauseRule::ACTION_ENABLED) {
            // NAR (No Ads Run) campaigns are never turned on, whatever rule asked for it.
            $nar = AmazonAdsNar::narAmong($campaignIds);
            if ($nar !== []) {
                $campaignIds = array_values(array_diff($campaignIds, $nar));
                $stats['skipped'] += count($nar);
                Log::info('amazon-ads: NAR campaigns kept off', ['channel' => $channel, 'campaign_ids' => $nar]);
            }
        }
        if ($campaignIds === []) {
            return;
        }
        $chunkSize = $channel === 'sb' ? 10 : 10;
        foreach (array_chunk($campaignIds, $chunkSize) as $chunk) {
            $this->pushStateChunk($channel, $chunk, $state, $stats, true);
        }
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @param  list<string>  $chunk
     * @param  array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>}  $stats
     */
    private function pushStateChunk(string $channel, array $chunk, string $state, array &$stats, bool $retrySingles): void
    {
        try {
            $payload = [];
            foreach ($chunk as $id) {
                $payload[] = [
                    'campaignId' => (string) $id,
                    'state' => $state,
                ];
            }
            $result = $channel === 'sb'
                ? $this->ads->updateSbCampaigns($payload)
                : $this->ads->updateCampaigns($payload);
            $this->recordPushResult($channel, $chunk, $state, $result, $stats);
        } catch (\Throwable $e) {
            if ($retrySingles && count($chunk) > 1) {
                Log::warning('Amazon Ads pause rule batch failed; retrying one campaign at a time', [
                    'channel' => $channel,
                    'state' => $state,
                    'count' => count($chunk),
                    'error' => $e->getMessage(),
                ]);
                foreach ($chunk as $id) {
                    $this->pushStateChunk($channel, [$id], $state, $stats, false);
                }

                return;
            }
            $decoded = self::decodeThrownAmazonBody($e);
            if (is_array($decoded)) {
                $this->recordPushResult($channel, $chunk, $state, $decoded, $stats);

                return;
            }
            $stats['failed'] += count($chunk);
            $stats['errors'][] = self::shortAmazonError($e->getMessage());
            Log::error('Amazon Ads pause rule push failed', [
                'channel' => $channel,
                'state' => $state,
                'count' => count($chunk),
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @param  list<string>  $chunk
     * @param  array<string, mixed>  $result
     * @param  array{paused: int, enabled: int, unchanged: int, skipped: int, failed: int, errors: list<string>}  $stats
     */
    private function recordPushResult(string $channel, array $chunk, string $state, array $result, array &$stats): void
    {
        [$okIds, $failMsgs] = self::parseUpdateResult($result, $chunk);
        $alreadyOk = [];
        $realFails = [];
        foreach ($failMsgs as $msg) {
            if (self::isAlreadyInDesiredStateMessage($msg, $state)) {
                $cid = self::campaignIdPrefixFromError($msg);
                if ($cid !== '') {
                    $alreadyOk[] = $cid;
                }
            } else {
                $realFails[] = $msg;
            }
        }
        $okIds = array_values(array_unique(array_merge($okIds, $alreadyOk)));
        if ($okIds === [] && $realFails === [] && $failMsgs !== []) {
            $okIds = $chunk;
            $realFails = [];
        }
        $this->updateLocalStatus($channel, $okIds, $state);
        if ($this->trackRuleState) {
            $this->recordRuleStates($channel, $okIds, $state);
        }
        if ($state === AmazonAdsPauseRule::ACTION_PAUSED) {
            $stats['paused'] += count($okIds);
        } else {
            $stats['enabled'] += count($okIds);
        }
        $stats['failed'] += count($realFails);
        foreach ($realFails as $msg) {
            $stats['errors'][] = $msg;
        }
    }

    /**
     * @param  array<string, mixed>  $result
     * @param  list<string>  $chunk
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function parseUpdateResult(array $result, array $chunk): array
    {
        $block = is_array($result['campaigns'] ?? null) ? $result['campaigns'] : $result;
        $success = is_array($block['success'] ?? null) ? $block['success'] : [];
        $errors = [];
        if (is_array($block['error'] ?? null)) {
            $errors = $block['error'];
        } elseif (is_array($block['errors'] ?? null)) {
            $errors = $block['errors'];
        }
        $ok = [];
        foreach ($success as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (isset($row['campaignId']) && (string) $row['campaignId'] !== '') {
                $ok[] = (string) $row['campaignId'];
            } elseif (isset($row['index']) && isset($chunk[(int) $row['index']])) {
                $ok[] = (string) $chunk[(int) $row['index']];
            }
        }
        $failMsgs = [];
        foreach ($errors as $row) {
            if (! is_array($row)) {
                if (is_string($row) && $row !== '') {
                    $failMsgs[] = $row;
                }
                continue;
            }
            $cid = trim((string) ($row['campaignId'] ?? ''));
            if ($cid === '' && isset($row['index']) && isset($chunk[(int) $row['index']])) {
                $cid = (string) $chunk[(int) $row['index']];
            }
            $err = data_get($row, 'errors.0.errorValue.message')
                ?? data_get($row, 'errors.0.message')
                ?? data_get($row, 'errorValue.message')
                ?? ($row['message'] ?? null);
            $err = is_string($err) && $err !== '' ? $err : 'Amazon rejected campaign';
            $failMsgs[] = $cid !== '' ? $cid.': '.$err : $err;
        }
        if ($ok === [] && $failMsgs === []) {
            $top = $result['message'] ?? $result['details'] ?? $result['code'] ?? $block['message'] ?? null;
            if (is_string($top) && trim($top) !== '') {
                $msg = trim($top);
                foreach ($chunk as $id) {
                    $failMsgs[] = $id.': '.$msg;
                }
            } else {
                $ok = $chunk;
            }
        }

        return [$ok, $failMsgs];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decodeThrownAmazonBody(\Throwable $e): ?array
    {
        if (! $e instanceof \GuzzleHttp\Exception\RequestException || ! $e->hasResponse()) {
            return null;
        }
        $decoded = json_decode((string) $e->getResponse()->getBody(), true);

        return is_array($decoded) ? $decoded : null;
    }

    private static function shortAmazonError(string $msg): string
    {
        $msg = trim((string) preg_replace('/\s+/', ' ', $msg));
        if (strlen($msg) > 280) {
            return substr($msg, 0, 277).'...';
        }

        return $msg;
    }

    private static function isAlreadyInDesiredStateMessage(string $msg, string $state): bool
    {
        $m = strtolower($msg);
        $st = strtolower($state);

        return str_contains($m, 'already')
            && (str_contains($m, $st) || str_contains($m, 'specified state') || str_contains($m, 'current state'));
    }

    private static function campaignIdPrefixFromError(string $msg): string
    {
        if (preg_match('/^(\d+)\s*:/', $msg, $m) === 1) {
            return $m[1];
        }

        return '';
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @param  list<string>  $campaignIds
     */
    private function recordRuleStates(string $channel, array $campaignIds, string $state): void
    {
        foreach ($campaignIds as $id) {
            $id = trim((string) $id);
            if ($id === '') {
                continue;
            }
            $name = (string) ($this->namesByCid[$id] ?? '');
            $reason = (string) ($this->reasonsByCid[$id] ?? AmazonAdsPauseRule::fallbackPauseReason());
            try {
                if ($state === AmazonAdsPauseRule::ACTION_PAUSED) {
                    AmazonAdsPauseRuleState::recordPause($channel, $id, $name, $reason);
                } else {
                    AmazonAdsPauseRuleState::recordReactivate($channel, $id, $name, $reason);
                }
            } catch (\Throwable $e) {
                Log::warning('Amazon Ads pause rule: state persist failed', [
                    'channel' => $channel,
                    'campaign_id' => $id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  'sp'|'sb'  $channel
     * @param  list<string>  $campaignIds
     */
    private function updateLocalStatus(string $channel, array $campaignIds, string $state): void
    {
        if ($campaignIds === []) {
            return;
        }
        $table = $channel === 'sb' ? 'amazon_sb_campaign_reports' : 'amazon_sp_campaign_reports';
        $payload = ['campaignStatus' => $state];
        if (Schema::hasColumn($table, 'pink_dil_paused_at')) {
            $payload['pink_dil_paused_at'] = $state === AmazonAdsPauseRule::ACTION_PAUSED ? now() : null;
        }
        // Keep the Keyword Targeting page's live-status copy in step with what was just pushed, so its Status column
        // never lags behind a pause / enable made here (it would otherwise wait for the next background refresh).
        \App\Http\Controllers\AmazonAds\AmazonFbmTargetingController::markLiveCampaignStates($channel, $campaignIds, $state);
        try {
            if ($channel === 'sb') {
                AmazonSbCampaignReport::query()->whereIn('campaign_id', $campaignIds)->update($payload);
            } else {
                AmazonSpCampaignReport::query()->whereIn('campaign_id', $campaignIds)->update($payload);
            }
        } catch (\Throwable $e) {
            Log::warning('Amazon Ads pause rule: local status update failed', [
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
