<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Take a one-time snapshot of the settings previously used by both grids.
        $rules = Schema::hasTable('amazon_ads_rules')
            ? DB::table('amazon_ads_rules')->whereIn('key', ['acos', 'cvr', 'dil'])->pluck('rule', 'key')->all()
            : [];
        if (Schema::hasTable('amazon_ads_sbid_rule_settings')) {
            $rules['sbid'] = DB::table('amazon_ads_sbid_rule_settings')->orderBy('id')->value('rule');
        }

        $rows = [];
        foreach ($rules as $key => $json) {
            $rule = json_decode($json ?? '', true);
            if (is_string($rule)) {
                $rule = json_decode($rule, true);
            }
            if (! is_array($rule) || $rule === []) {
                continue;
            }
            foreach (['ebay1', 'ebay2'] as $account) {
                $rows[] = [
                    'account' => $account,
                    'key' => $key,
                    'rule' => json_encode($rule, JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        Schema::create('ebay_kw_promoted_rules', function (Blueprint $table) {
            $table->string('account', 16);
            $table->string('key', 16);
            $table->json('rule');
            $table->timestamps();
            $table->primary(['account', 'key']);
        });
        if ($rows) {
            DB::table('ebay_kw_promoted_rules')->insert($rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ebay_kw_promoted_rules');
    }
};
