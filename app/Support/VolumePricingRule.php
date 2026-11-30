<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * /volume-pricing rules.
 *
 * A rule = conditions (which SKUs) + up to 3 quantity slabs (min qty -> % off the SKU's price)
 * + a cap on the total weight of one shipment (never more than 20 LB).
 *
 * For a SKU weighing W lb the largest quantity that still fits is floor(cap / W). Slab i covers
 * its min qty up to the next slab's min qty - 1 (the last slab runs to that largest quantity);
 * a slab that starts above the largest quantity cannot be offered ("over limit").
 */
class VolumePricingRule
{
    public const MAX_SLABS = 3;

    public const MAX_SHIPMENT_LB = 20.0;

    public const MAX_PCT = 80.0;

    /**
     * Validate and clean a rule from the editor. Throws InvalidArgumentException with a user-facing message.
     *
     * @param  array<string, mixed>  $raw
     * @return array{name:string,is_active:bool,priority:int,max_weight_lb:float,slabs:list<array{min_qty:int,pct:float}>,conditions:array<string,mixed>}
     */
    public static function normalize(array $raw): array
    {
        $name = trim((string) ($raw['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Give the rule a name.');
        }

        $maxWeight = is_numeric($raw['max_weight_lb'] ?? null) ? (float) $raw['max_weight_lb'] : self::MAX_SHIPMENT_LB;
        if ($maxWeight <= 0) {
            throw new InvalidArgumentException('Max shipment weight must be greater than 0 LB.');
        }
        $maxWeight = round(min($maxWeight, self::MAX_SHIPMENT_LB), 2);

        $slabs = [];
        foreach (is_array($raw['slabs'] ?? null) ? $raw['slabs'] : [] as $s) {
            if (! is_array($s)) {
                continue;
            }
            $qty = $s['min_qty'] ?? null;
            $pct = $s['pct'] ?? null;
            if (($qty === null || $qty === '') && ($pct === null || $pct === '')) {
                continue;
            }
            if (! is_numeric($qty) || (int) $qty < 2 || (float) $qty != (int) $qty) {
                throw new InvalidArgumentException('Each slab needs a whole quantity of 2 or more.');
            }
            if (! is_numeric($pct) || (float) $pct <= 0 || (float) $pct > self::MAX_PCT) {
                throw new InvalidArgumentException('Each slab discount must be between 0.1% and '.(int) self::MAX_PCT.'%.');
            }
            $slabs[] = ['min_qty' => (int) $qty, 'pct' => round((float) $pct, 1)];
        }
        if ($slabs === []) {
            throw new InvalidArgumentException('Add at least one slab.');
        }
        if (count($slabs) > self::MAX_SLABS) {
            throw new InvalidArgumentException('A rule can have at most '.self::MAX_SLABS.' slabs.');
        }
        usort($slabs, fn ($a, $b) => $a['min_qty'] <=> $b['min_qty']);
        for ($i = 1; $i < count($slabs); $i++) {
            if ($slabs[$i]['min_qty'] === $slabs[$i - 1]['min_qty']) {
                throw new InvalidArgumentException('Two slabs start at the same quantity.');
            }
            if ($slabs[$i]['pct'] < $slabs[$i - 1]['pct']) {
                throw new InvalidArgumentException('A bigger quantity slab must give the same or a bigger discount.');
            }
        }

        $c = is_array($raw['conditions'] ?? null) ? $raw['conditions'] : [];
        $numOrNull = static fn ($v): ?float => is_numeric($v) ? round((float) $v, 2) : null;
        $conditions = [
            'weight_min' => $numOrNull($c['weight_min'] ?? null),
            'weight_max' => $numOrNull($c['weight_max'] ?? null),
            'dil_min' => $numOrNull($c['dil_min'] ?? null),
            'dil_max' => $numOrNull($c['dil_max'] ?? null),
            'text' => mb_substr(trim((string) ($c['text'] ?? '')), 0, 300),
        ];

        return [
            'name' => mb_substr($name, 0, 80),
            'is_active' => (bool) ($raw['is_active'] ?? true),
            'priority' => max(1, min(9999, (int) ($raw['priority'] ?? 100))),
            'max_weight_lb' => $maxWeight,
            'slabs' => $slabs,
            'conditions' => $conditions,
        ];
    }

    /**
     * Does this SKU fall under the rule's conditions?
     *
     * @param  array{sku:string,parent:?string,weight_lb:?float,dil:float}  $ctx
     * @param  array<string, mixed>  $conditions
     */
    public static function matches(array $ctx, array $conditions): bool
    {
        $w = $ctx['weight_lb'];
        $wMin = $conditions['weight_min'] ?? null;
        $wMax = $conditions['weight_max'] ?? null;
        if ($wMin !== null || $wMax !== null) {
            if ($w === null) {
                return false;
            }
            if ($wMin !== null && $w < (float) $wMin) {
                return false;
            }
            if ($wMax !== null && $w > (float) $wMax) {
                return false;
            }
        }

        $dMin = $conditions['dil_min'] ?? null;
        $dMax = $conditions['dil_max'] ?? null;
        if ($dMin !== null && $ctx['dil'] < (float) $dMin) {
            return false;
        }
        if ($dMax !== null && $ctx['dil'] > (float) $dMax) {
            return false;
        }

        $terms = array_values(array_filter(array_map('trim', explode(',', (string) ($conditions['text'] ?? '')))));
        if ($terms !== []) {
            $hay = mb_strtolower($ctx['sku'].' | '.($ctx['parent'] ?? ''));
            foreach ($terms as $t) {
                if (str_contains($hay, mb_strtolower($t))) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    /** Largest quantity whose total weight stays within the cap (0 when the weight is unknown or one unit is already over). */
    public static function maxQty(?float $weightLb, float $capLb): int
    {
        if ($weightLb === null || $weightLb <= 0) {
            return 0;
        }

        return (int) floor(($capLb + 0.00001) / $weightLb);
    }

    /**
     * Slab sub-rows for one SKU.
     *
     * @param  list<array{min_qty:int,pct:float}>  $slabs
     * @return list<array<string, mixed>>
     */
    public static function slabRows(?float $weightLb, float $capLb, array $slabs): array
    {
        $maxQty = self::maxQty($weightLb, $capLb);
        $out = [];
        $n = count($slabs);
        foreach (array_values($slabs) as $i => $s) {
            $from = (int) $s['min_qty'];
            $to = $i + 1 < $n ? (int) $slabs[$i + 1]['min_qty'] - 1 : $maxQty;
            $blocked = $weightLb === null || $weightLb <= 0 || $from > $maxQty;
            if (! $blocked) {
                $to = min($to, $maxQty);
            }
            $out[] = [
                '_slab' => true,
                'slab_no' => $i + 1,
                'qty_from' => $from,
                'qty_to' => $blocked ? $from : $to,
                'pct' => (float) $s['pct'],
                'blocked' => $blocked,
                // the last slab is "from this qty and any quantity above it" (shown as N+, limited only by the shipment cap)
                'open_ended' => $i + 1 === $n,
                'ship_lb_from' => $weightLb !== null ? round($from * $weightLb, 2) : null,
                'ship_lb_to' => $weightLb !== null ? round(($blocked ? $from : $to) * $weightLb, 2) : null,
            ];
        }

        return $out;
    }
}
