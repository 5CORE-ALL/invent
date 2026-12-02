<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saved tags for the Meta ads sheets (/facebook-all-ads-sheet and the
 * pages that share it). The catalog is global; each campaign keeps its
 * own set of those tags, keyed by Meta campaign id so a sheet sync that
 * replaces rows does not drop the selection.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('facebook_sheet_tags')) {
            Schema::create('facebook_sheet_tags', function (Blueprint $table) {
                $table->id();
                $table->string('name', 48);
                $table->string('name_key', 48)->unique();
                $table->boolean('is_default')->default(false);
                $table->string('default_key', 32)->nullable()->unique();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('facebook_campaign_sheet_tags')) {
            Schema::create('facebook_campaign_sheet_tags', function (Blueprint $table) {
                $table->id();
                $table->string('campaign_id', 64)->index();
                $table->foreignId('tag_id')->constrained('facebook_sheet_tags')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['campaign_id', 'tag_id']);
            });
        }

        $now = now();
        foreach ([
            'drum_throne' => 'Drum Throne',
            'music_store' => 'Music Store',
        ] as $key => $name) {
            $exists = DB::table('facebook_sheet_tags')->where('default_key', $key)->exists()
                || DB::table('facebook_sheet_tags')->where('name_key', mb_strtolower($name))->exists();
            if ($exists) {
                continue;
            }
            DB::table('facebook_sheet_tags')->insert([
                'name'        => $name,
                'name_key'    => mb_strtolower($name),
                'is_default'  => true,
                'default_key' => $key,
                'created_at'  => $now,
                'updated_at'  => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_campaign_sheet_tags');
        Schema::dropIfExists('facebook_sheet_tags');
    }
};
