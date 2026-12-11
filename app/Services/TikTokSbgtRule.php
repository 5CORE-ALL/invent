<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Sbgt" (suggested daily budget) rule for the /tiktok-dashboard campaigns table.
 *
 * Same rule model as /facebook-all-ads-sheet: an ordered list of bands, each with an ACOS From / To
 * (with a comparison operator on every bound) plus a spend threshold; the FIRST band whose three
 * comparisons all match the campaign gives its Sbgt (0 = "pause"). The bands are stored in the
 * `tiktok_sbgt_rules` table (TikTok's own table - NOT the Facebook one) under the key `tiktok_dashboard`.
 * That table is shared with the TikTok Video Ads sheet, which only reads its own key `tiktok_all`.
 *
 * TikTok has no lifetime ACOS / spend, so the rule always runs on the L30 numbers of the campaign
 * (spend = cost, sales = gross revenue) - the same fallback the Meta rule uses when a campaign has
 * no lifetime row.
 *
 * This class only COMPUTES suggestions. Nothing here pushes a budget to TikTok.
 */
class TikTokSbgtRule
{
    public const KEY = 'tiktok_dashboard';

    private const OPS = ['>', '>=', '<', '<=', '='];

    /** @return list<array<string, mixed>> */
    public static function defaultBands(): array
    {
        return [
            ['acos_from' => 0,  'acos_from_op' => '>=', 'acos_to' => 10,   'acos_to_op' => '<=', 'spend_from' => 0,  'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 20, 'label' => 'Excellent'],
            ['acos_from' => 10, 'acos_from_op' => '>=', 'acos_to' => 20,   'acos_to_op' => '<=', 'spend_from' => 0,  'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 15, 'label' => 'Good'],
            ['acos_from' => 20, 'acos_from_op' => '>=', 'acos_to' => 30,   'acos_to_op' => '<=', 'spend_from' => 0,  'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 10, 'label' => 'Fair'],
            ['acos_from' => 30, 'acos_from_op' => '>=', 'acos_to' => 40,   'acos_to_op' => '<=', 'spend_from' => 0,  'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 5,  'label' => 'Poor'],
            ['acos_from' => 40, 'acos_from_op' => '>=', 'acos_to' => 50,   'acos_to_op' => '<=', 'spend_from' => 0,  'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 2,  'label' => 'Bad'],
            // Pause: ACOS >= 80% AND spend >= $30 (Sbgt 0).
            ['acos_from' => 80, 'acos_from_op' => '>=', 'acos_to' => 9999, 'acos_to_op' => '<=', 'spend_from' => 30, 'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 0,  'label' => 'Pause'],
            // Everything else at 50%+ keeps the minimum budget.
            ['acos_from' => 50, 'acos_from_op' => '>=', 'acos_to' => 9999, 'acos_to_op' => '<=', 'spend_from' => 0,  'spend_op' => '>=', 'spend_to' => 9999, 'sbgt' => 1,  'label' => 'Very Bad'],
        ];
    }

    /** Key of the Auto Push switch on /tiktok-dashboard (same table, separate row from the rule itself). */
    public const AUTO_PUSH_KEY = 'tiktok_dashboard_auto_push';

    /** Auto Push switch: while ON the scheduler queues Sbgt as the TikTok daily budget. OFF by default. */
    public static function autoPushEnabled(): bool
    {
        try {
            if (Schema::hasTable('tiktok_sbgt_rules')) {
                $row = DB::table('tiktok_sbgt_rules')->where('key', self::AUTO_PUSH_KEY)->first();
                $rule = $row ? json_decode((string) $row->rule, true) : null;

                return is_array($rule) && ! empty($rule['enabled']);
            }
        } catch (\Throwable) {
            // treat as off
        }

        return false;
    }

    public static function setAutoPush(bool $on): void
    {
        if (! Schema::hasTable('tiktok_sbgt_rules')) {
            throw new \RuntimeException('The rules table does not exist yet.');
        }
        DB::table('tiktok_sbgt_rules')->updateOrInsert(
            ['key' => self::AUTO_PUSH_KEY],
            ['rule' => json_encode(['enabled' => $on]), 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** Is the rule switched on? Off by default: until it is turned on, no Sbgt is suggested. */
    public static function enabled(): bool
    {
        try {
            if (Schema::hasTable('tiktok_sbgt_rules')) {
                $row = DB::table('tiktok_sbgt_rules')->where('key', self::KEY)->first();
                if ($row) {
                    $rule = json_decode((string) $row->rule, true);

                    return is_array($rule) && ! empty($rule['enabled']);
                }
            }
        } catch (\Throwable) {
            // treat as off
        }

        return false;
    }

    /** The saved bands (or the defaults when nothing is saved / the table is missing). */
    public static function bands(): array
    {
        try {
            if (Schema::hasTable('tiktok_sbgt_rules')) {
                $row = DB::table('tiktok_sbgt_rules')->where('key', self::KEY)->first();
                if ($row) {
                    $rule = json_decode((string) $row->rule, true);
                    if (is_array($rule) && ! empty($rule['bands']) && is_array($rule['bands'])) {
                        return self::normalize($rule['bands']);
                    }
                }
            }
        } catch (\Throwable) {
            // fall through to the defaults
        }

        return self::normalize(self::defaultBands());
    }

    /**
     * Validate + store the bands. Returns the cleaned bands.
     *
     * @param  array<int, mixed>  $bands
     * @return list<array<string, mixed>>
     *
     * @throws \InvalidArgumentException
     */
    public static function save(array $bands, bool $enabled = false): array
    {
        if ($bands === []) {
            throw new \InvalidArgumentException('At least one band is required.');
        }
        $clean = [];
        foreach ($bands as $b) {
            if (! is_array($b)) {
                continue;
            }
            $from = (float) ($b['acos_from'] ?? 0);
            $to = (float) ($b['acos_to'] ?? 9999);
            $fromOp = self::op($b['acos_from_op'] ?? null, '>=');
            $toOp = self::op($b['acos_to_op'] ?? null, '<=');
            if (in_array($fromOp, ['>', '>='], true) && in_array($toOp, ['<', '<='], true) && $from > $to) {
                throw new \InvalidArgumentException('Each band needs ACOS From ≤ ACOS To when From is > or >= and To is < or <=.');
            }
            $clean[] = [
                'acos_from' => $from,
                'acos_from_op' => $fromOp,
                'acos_to' => $to,
                'acos_to_op' => $toOp,
                'spend_from' => (float) ($b['spend_from'] ?? 0),
                'spend_op' => self::op($b['spend_op'] ?? null, '>='),
                'spend_to' => 9999.0,
                'sbgt' => max(0, (int) ($b['sbgt'] ?? 0)),
                'label' => mb_substr(trim((string) ($b['label'] ?? '')), 0, 40),
            ];
        }
        if ($clean === []) {
            throw new \InvalidArgumentException('At least one band is required.');
        }
        if (! Schema::hasTable('tiktok_sbgt_rules')) {
            throw new \RuntimeException('The rules table does not exist yet.');
        }

        DB::table('tiktok_sbgt_rules')->updateOrInsert(
            ['key' => self::KEY],
            ['rule' => json_encode(['bands' => $clean, 'enabled' => $enabled]), 'updated_at' => now(), 'created_at' => now()]
        );

        return self::normalize($clean);
    }

    /**
     * Match one campaign (its L30 spend and sales) against the bands.
     *
     * @param  list<array<string, mixed>>|null  $bands  pass the loaded bands when matching many campaigns
     * @return array{sbgt: ?int, label: ?string, color: ?string, pause: bool, acos: float, spend: float}
     */
    public static function match(float $spend, float $sales, ?array $bands = null): array
    {
        // Same edge cases as the Acos column: no spend = 0%, spend with no sales = 100%.
        if ($spend == 0.0) {
            $acos = 0.0;
        } elseif ($sales == 0.0) {
            $acos = 100.0;
        } else {
            $acos = $spend / $sales * 100;
        }
        foreach ($bands ?? self::bands() as $band) {
            if (self::compare($acos, $band['acos_from_op'], (float) $band['acos_from'])
                && self::compare($acos, $band['acos_to_op'], (float) $band['acos_to'])
                && self::compare($spend, $band['spend_op'], (float) $band['spend_from'])) {
                $sbgt = (int) $band['sbgt'];

                return [
                    'sbgt' => $sbgt,
                    'label' => $band['label'] !== '' ? $band['label'] : null,
                    'color' => self::acosColor($acos),
                    'pause' => $sbgt <= 0,
                    'acos' => round($acos, 2),
                    'spend' => round($spend, 2),
                ];
            }
        }

        return ['sbgt' => null, 'label' => null, 'color' => null, 'pause' => false, 'acos' => round($acos, 2), 'spend' => round($spend, 2)];
    }

    /** Same palette as the Acos column: 0-10 magenta, 10-20 green, 20-30 light blue, 30-40 yellow, >40 red. */
    public static function acosColor(float $pct): string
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

    /** Colour a band by the midpoint of its ACOS range (for the rule editor). */
    public static function bandColor(float $from, float $to): string
    {
        $hi = $to < 9000 ? $to : $from + 10;

        return self::acosColor(($from + $hi) / 2);
    }

    /** @param  array<int, mixed>  $bands */
    private static function normalize(array $bands): array
    {
        $out = [];
        foreach ($bands as $b) {
            if (! is_array($b)) {
                continue;
            }
            $from = (float) ($b['acos_from'] ?? 0);
            $to = (float) ($b['acos_to'] ?? 9999);
            $out[] = [
                'acos_from' => $from,
                'acos_from_op' => self::op($b['acos_from_op'] ?? null, '>='),
                'acos_to' => $to,
                'acos_to_op' => self::op($b['acos_to_op'] ?? null, '<='),
                'spend_from' => (float) ($b['spend_from'] ?? 0),
                'spend_op' => self::op($b['spend_op'] ?? null, '>='),
                'spend_to' => (float) ($b['spend_to'] ?? 9999),
                'sbgt' => (int) ($b['sbgt'] ?? 0),
                'label' => (string) ($b['label'] ?? ''),
                'color' => self::bandColor($from, $to),
            ];
        }

        return $out;
    }

    private static function op(mixed $op, string $default): string
    {
        $op = is_string($op) ? trim($op) : '';

        return in_array($op, self::OPS, true) ? $op : $default;
    }

    private static function compare(float $value, string $op, float $bound): bool
    {
        return match ($op) {
            '>' => $value > $bound,
            '>=' => $value >= $bound,
            '<' => $value < $bound,
            '<=' => $value <= $bound,
            '=' => abs($value - $bound) < 0.0001,
            default => false,
        };
    }
}
