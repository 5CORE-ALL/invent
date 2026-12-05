<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class FacebookSheetTag extends Model
{
    protected $table = 'facebook_sheet_tags';

    protected $fillable = ['name', 'name_key', 'is_default', 'default_key', 'req'];

    protected $casts = [
        'is_default' => 'boolean',
        'req'        => 'integer',
    ];

    /** Default "Req" shown in the Tags filter table. */
    public const DEFAULT_REQ = 10;

    /** Tags that must exist for every Meta ads sheet. Keyed so a rename does not duplicate them. */
    public const DEFAULTS = [
        'drum_throne' => 'Drum Throne',
        'music_store' => 'Music Store',
    ];

    public static function normalizeName(string $raw): string
    {
        return preg_replace('/\s+/u', ' ', trim($raw)) ?? '';
    }

    public static function nameKey(string $name): string
    {
        return mb_strtolower(self::normalizeName($name));
    }

    public static function isValidName(string $name): bool
    {
        if ($name === '' || mb_strlen($name) > 48) {
            return false;
        }

        return preg_match('/^[\p{L}\p{N}][\p{L}\p{N} \-\'&]{0,47}$/u', $name) === 1;
    }

    public static function ensureDefaults(): void
    {
        if (! Schema::hasTable('facebook_sheet_tags')) {
            return;
        }

        foreach (self::DEFAULTS as $key => $name) {
            $byKey = self::query()->where('default_key', $key)->first();
            if ($byKey) {
                continue;
            }

            $byName = self::query()->where('name_key', self::nameKey($name))->first();
            if ($byName) {
                $byName->forceFill([
                    'is_default'  => true,
                    'default_key' => $key,
                ])->save();
                continue;
            }

            self::query()->create([
                'name'        => $name,
                'name_key'    => self::nameKey($name),
                'is_default'  => true,
                'default_key' => $key,
            ]);
        }
    }

    /**
     * @return list<array{id: int, name: string, is_default: bool}>
     */
    public static function catalog(): array
    {
        try {
            if (! Schema::hasTable('facebook_sheet_tags')) {
                return [];
            }
            self::ensureDefaults();

            // `req` column arrives with its own migration — fall back to the default until then.
            $hasReq = Schema::hasColumn('facebook_sheet_tags', 'req');

            // Per-creator Req (own table, own migration): tag_id => [creator => req].
            $creatorReqs = [];
            if (Schema::hasTable('facebook_sheet_tag_creator_reqs')) {
                foreach (\Illuminate\Support\Facades\DB::table('facebook_sheet_tag_creator_reqs')->get(['tag_id', 'creator', 'req']) as $r) {
                    $creatorReqs[(int) $r->tag_id][(string) $r->creator] = (int) $r->req;
                }
            }

            return self::query()
                ->orderBy('name')
                ->get($hasReq ? ['id', 'name', 'is_default', 'req'] : ['id', 'name', 'is_default'])
                ->map(fn ($tag) => [
                    'id'           => (int) $tag->id,
                    'name'         => (string) $tag->name,
                    'is_default'   => (bool) $tag->is_default,
                    'req'          => $hasReq && $tag->req !== null ? (int) $tag->req : self::DEFAULT_REQ,
                    // object (not list) so JS can read creator_reqs['Rahul']
                    'creator_reqs' => (object) ($creatorReqs[(int) $tag->id] ?? []),
                ])
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }
}
