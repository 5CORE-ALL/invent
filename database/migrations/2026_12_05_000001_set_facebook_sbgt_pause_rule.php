<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Facebook all-ads sheet pause rule: pause (Sbgt 0) when
 *   LT ACOS >= 80%  AND  LT Spend >= $30.
 *
 * Edits the stored `facebook_all` rule in place: old Sbgt-0 bands are dropped and the
 * new pause band is inserted ahead of the first band that could match ACOS >= 80, so
 * every other band keeps its settings. Campaigns at 80%+ ACOS with LT spend under $30
 * fall through to the remaining bands (or a minimum-budget fallback).
 */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('facebook_sbgt_rules')->where('key', 'facebook_all')->first();
        if (! $row) {
            return; // controller default rule already contains the pause band
        }

        $rule  = json_decode($row->rule, true) ?: [];
        $bands = $rule['bands'] ?? [];
        if (! is_array($bands) || $bands === []) {
            return;
        }

        // Legacy rows only have a cumulative `acos_max` — convert to From–To bands.
        $hasFromTo = false;
        foreach ($bands as $b) {
            if (array_key_exists('acos_from', $b) || array_key_exists('acos_to', $b)) {
                $hasFromTo = true;
                break;
            }
        }
        if (! $hasFromTo) {
            usort($bands, fn ($a, $b) => ((float) ($a['acos_max'] ?? 0)) <=> ((float) ($b['acos_max'] ?? 0)));
            $prev = 0.0;
            $converted = [];
            foreach ($bands as $b) {
                $to = (float) ($b['acos_max'] ?? 9999);
                $converted[] = [
                    'acos_from'    => $prev,
                    'acos_from_op' => '>=',
                    'acos_to'      => $to,
                    'acos_to_op'   => '<=',
                    'spend_from'   => (float) ($b['spend_from'] ?? 0),
                    'spend_op'     => '>=',
                    'spend_to'     => (float) ($b['spend_to'] ?? 9999),
                    'sbgt'         => (int) ($b['sbgt'] ?? 0),
                    'label'        => (string) ($b['label'] ?? ''),
                    'color'        => (string) ($b['color'] ?? '#6c757d'),
                ];
                $prev = $to;
            }
            $bands = $converted;
        }

        // Drop the old pause bands (Sbgt 0).
        $bands = array_values(array_filter($bands, fn ($b) => (int) ($b['sbgt'] ?? 0) > 0));

        $pause = [
            'acos_from'    => 80,
            'acos_from_op' => '>=',
            'acos_to'      => 9999,
            'acos_to_op'   => '<=',
            'spend_from'   => 30,
            'spend_op'     => '>=',
            'spend_to'     => 9999,
            'sbgt'         => 0,
            'label'        => 'Pause',
            'color'        => '#dc2626',
        ];

        $at = null;
        foreach ($bands as $i => $b) {
            if ((float) ($b['acos_to'] ?? 9999) >= 80) {
                $at = $i;
                break;
            }
        }
        if ($at === null) {
            $bands[] = $pause;
            // Nothing covers 80%+ with a budget → minimum-budget fallback.
            $bands[] = [
                'acos_from' => 50, 'acos_from_op' => '>=', 'acos_to' => 9999, 'acos_to_op' => '<=',
                'spend_from' => 0, 'spend_op' => '>=', 'spend_to' => 9999,
                'sbgt' => 1, 'label' => 'Very Bad', 'color' => '#b91c1c',
            ];
        } else {
            array_splice($bands, $at, 0, [$pause]);
        }

        $rule['bands'] = $bands;
        DB::table('facebook_sbgt_rules')->where('key', 'facebook_all')->update([
            'rule'       => json_encode($rule),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Data migration — the previous stored rule is not kept.
    }
};
