<?php

namespace App\Support;

/**
 * "SBGT breakdown" popup for the Google Ads grids (Shopping, SERP, YouTube): every part that makes up
 * the suggested daily budget, the rules that changed the total, and what happens to the budget.
 *
 * Read-only. It explains a grid row that is already computed; it never recomputes SBGT.
 * Shopping sums six BGT parts, SERP and YouTube use the ACOS band only.
 */
final class GoogleAdsSbgtBreakdown
{
    /**
     * @param  array<string, mixed>  $row  Hydrated grid row (same values as the grid and Push SBGT)
     * @param  array{sbgt: array<string, mixed>}  $rawRule
     * @param  'pause'|'run'|null  $acosLtDecision  {@see GoogleShoppingBgtAcosLtRule::zeroBlockDecision()}
     * @return array<string, mixed>
     */
    public static function build(array $row, array $rawRule, string $channel, ?string $acosLtDecision = null): array
    {
        $isShopping = $channel === 'shopping';
        $cfg = is_array($rawRule['sbgt'] ?? null) ? $rawRule['sbgt'] : [];
        $sbgt = self::num($row['sbgt'] ?? null);
        $sbgt = $sbgt === null ? null : (int) $sbgt;

        $parts = $isShopping
            ? self::shoppingParts($row, $cfg)
            : [self::acosPart($row, $cfg, $sbgt)];

        $sum = 0;
        foreach ($parts as $part) {
            $sum += $part['value'] ?? 0;
        }

        $current = self::num($row['lbgt'] ?? null);
        $currentLabel = 'Live daily budget (LBgt)';
        if ($current === null || $current <= 0) {
            $current = self::num($row['bgt'] ?? null);
            $currentLabel = 'Current daily budget (BGT)';
        }

        return [
            'campaign_name' => (string) ($row['campaign_name'] ?? ''),
            'sbgt' => $sbgt,
            'current' => $current,
            'current_label' => $currentLabel,
            'parts' => $parts,
            'sum' => $sum,
            'adjustments' => $isShopping ? self::adjustments($row, $cfg, $sum, $acosLtDecision) : [],
            'banner' => self::banner($row, $channel, $sbgt, $current),
            'how' => self::howItWorks($channel),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $cfg
     * @return list<array{name: string, based: string, band: string, value: int|null}>
     */
    private static function shoppingParts(array $row, array $cfg): array
    {
        $views = self::num($row['views_l7'] ?? null);
        $cvr = self::num($row['cvr_l30'] ?? null);
        $price = self::num($row['price'] ?? null);
        $dil = self::num($row['dil'] ?? null);
        $acosLt = self::num($row['bgt_acos_lt_value'] ?? null);
        $ltSpend = self::num($row['lt_spend'] ?? null);

        return [
            self::part('Bgt Views', $views === null ? 'Shopify views L7 (no value)' : 'Shopify views L7 = '.number_format($views), $row, 'bgt_views'),
            self::part('Bgt Cvr', $cvr === null ? 'Campaign CVR L30 (no value)' : 'Campaign CVR L30 (sold ÷ clicks) = '.self::fmt($cvr).'%', $row, 'bgt_cvr'),
            self::acosPart($row, $cfg, self::intOrNull($row['bgt_acos'] ?? null)),
            self::part('BGT PRC', $price === null ? 'Price (no value)' : 'Price = $'.self::fmt($price, 2), $row, 'bgt_prc'),
            self::part('BGT DIL', $dil === null ? 'Dil% (no value)' : 'Dil% (OV L30 ÷ INV) = '.self::fmt($dil, 0).'%', $row, 'bgt_dil'),
            self::part(
                'BGT Vs LT ACOS',
                ($acosLt === null ? 'Lifetime ACOS (no value)' : 'Lifetime ACOS = '.self::fmt($acosLt).'%')
                    .($ltSpend === null ? '' : ' · lifetime spend $'.self::fmt($ltSpend, 2)),
                $row,
                'bgt_acos_lt'
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{name: string, based: string, band: string, value: int|null}
     */
    private static function part(string $name, string $based, array $row, string $key): array
    {
        return [
            'name' => $name,
            'based' => $based,
            'band' => trim((string) ($row[$key.'_label'] ?? '')),
            'value' => self::intOrNull($row[$key] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $cfg
     * @return array{name: string, based: string, band: string, value: int|null}
     */
    private static function acosPart(array $row, array $cfg, ?int $value): array
    {
        $acos = self::num($row['acos_l30'] ?? null);
        $band = '';
        if ($acos !== null) {
            foreach (GoogleShoppingCampaignsRawRule::normalizeSbgtBands($cfg['bands'] ?? []) as $b) {
                if ($acos >= $b['acos_from'] && $acos <= $b['acos_to']) {
                    $range = $b['acos_to'] >= 9999
                        ? self::fmt($b['acos_from']).'%+'
                        : self::fmt($b['acos_from']).'–'.self::fmt($b['acos_to']).'%';
                    $band = trim($b['label'].' ('.$range.')');
                    break;
                }
            }
        }

        return [
            'name' => 'BGT ACOS',
            'based' => $acos === null ? 'Campaign ACOS L30 (no value)' : 'Campaign ACOS L30 = '.self::fmt($acos).'%',
            'band' => $band,
            'value' => $value,
        ];
    }

    /**
     * Rules that change the plain sum, in the order {@see GoogleShoppingBgtParts::applyToRow()} applies them.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>  $cfg
     * @return list<string>
     */
    private static function adjustments(array $row, array $cfg, int $sum, ?string $acosLtDecision): array
    {
        $out = [];
        if ($sum < 0) {
            $out[] = 'The sum is below $0, so SBGT is $0.';
        }
        if ($acosLtDecision === 'pause') {
            $out[] = 'BGT Vs LT ACOS gave 0 and lifetime spend is at least $'.self::fmt(GoogleShoppingBgtAcosLtRule::PAUSE_MIN_LT_SPEND).', so SBGT is $0.';
        } elseif (! empty($row['sbgt_acos_lt_floor'])) {
            $out[] = 'BGT Vs LT ACOS gave 0 but lifetime spend is under $'.self::fmt(GoogleShoppingBgtAcosLtRule::PAUSE_MIN_LT_SPEND).', so the ad keeps running and SBGT is at least $1.';
        }

        $cap = self::num($row['sbgt_cap'] ?? null);
        $beforeCap = $acosLtDecision === 'pause' ? 0 : max(0, $sum, empty($row['sbgt_acos_lt_floor']) ? 0 : 1);
        if ($cap !== null && $beforeCap > $cap) {
            $out[] = 'Capped at $'.self::fmt($cap).' (max '.self::fmt((float) ($cfg['max_pct_of_price'] ?? 10)).'% of price).';
        }

        $inv = self::num($row['inventory'] ?? null);
        if ((bool) ($cfg['pause_if_inv_zero'] ?? true) && $inv !== null && $inv <= 0) {
            $out[] = 'INV is '.self::fmt($inv).', so SBGT is $0.';
        }

        $price = self::num($row['price'] ?? null);
        $priceBelow = (float) ($cfg['pause_price_below'] ?? 20);
        if ($priceBelow > 0 && $price !== null && $price > 0 && $price < $priceBelow) {
            $out[] = 'Price $'.self::fmt($price, 2).' is below $'.self::fmt($priceBelow, 2).', so SBGT is $0.';
        }

        $dil = self::num($row['dil'] ?? null);
        $dilAbove = (float) ($cfg['pause_dil_above'] ?? 50);
        if ($dilAbove > 0 && $dil !== null && $dil > $dilAbove) {
            $out[] = 'Dil '.self::fmt($dil, 0).'% is above '.self::fmt($dilAbove).'%, so SBGT is $0.';
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{type: 'bad'|'ok'|'push', message: string}
     */
    private static function banner(array $row, string $channel, ?int $sbgt, ?float $current): array
    {
        $status = strtoupper(trim((string) ($row['campaign_status'] ?? '')));
        if ($sbgt === null) {
            return ['type' => 'bad', 'message' => 'No SBGT for this campaign.'];
        }
        if ($status !== '' && $status !== 'ENABLED') {
            return ['type' => 'bad', 'message' => 'Campaign status is '.$status.', so no budget is pushed. SBGT is $'.$sbgt.'.'];
        }
        if ($sbgt < 1) {
            return ['type' => 'bad', 'message' => 'SBGT is $'.$sbgt.'. A $0 budget cannot be pushed to Google Ads, so this campaign is paused instead.'];
        }
        if ($current === null || $current <= 0) {
            return ['type' => 'push', 'message' => 'SBGT is $'.$sbgt.'. No current daily budget is known for this campaign.'];
        }
        if (abs($current - $sbgt) < 0.01) {
            return ['type' => 'ok', 'message' => 'SBGT $'.$sbgt.' already matches the current daily budget. Nothing to push.'];
        }

        $next = match ($channel) {
            'shopping' => 'The scheduled budget match pushes $'.$sbgt.' to Google Ads, or use Push SBGT.',
            'serp' => 'The daily 17:51 IST budget job updates it, or use Push SBGT.',
            default => 'Use Push SBGT to send it.',
        };

        return ['type' => 'push', 'message' => 'Current daily budget is $'.self::fmt($current, 2).' but SBGT is $'.$sbgt.'. '.$next];
    }

    private static function howItWorks(string $channel): string
    {
        if ($channel !== 'shopping') {
            return 'SBGT = BGT ACOS. The campaign ACOS L30 picks one band from the ACOS → SBGT rule table. '
                .'A total of $0 or less cannot be pushed, so the campaign is paused instead.';
        }

        return 'SBGT = Bgt Views + Bgt Cvr + BGT ACOS + BGT PRC + BGT DIL + BGT Vs LT ACOS. '
            .'Each part is read from its own rule table, using the number shown in "Based on". Parts can be negative. '
            .'The price cap and pause rules are applied after the sum. '
            .'A total of $0 cannot be pushed, so the campaign is paused instead.';
    }

    private static function num(mixed $v): ?float
    {
        return is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
    }

    private static function intOrNull(mixed $v): ?int
    {
        $n = self::num($v);

        return $n === null ? null : (int) $n;
    }

    private static function fmt(float $n, int $decimals = 1): string
    {
        $s = number_format($n, $decimals, '.', ',');

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }
}
