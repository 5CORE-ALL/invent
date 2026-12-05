<?php

namespace App\Models;

use App\Support\SchemaMemo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * NAR (No Ads Run) switch of /amazon-ads/all. A row here means the campaign is switched ON: its ads must never run.
 * Every path that turns a campaign on checks {@see self::narAmong()} / {@see self::excluding()}, and
 * `amazon:ads-enforce-nar` pauses any NAR campaign that is live on Amazon anyway.
 */
class AmazonAdsNar extends Model
{
    protected $table = 'amazon_ads_nar';

    protected $fillable = [
        'channel',
        'campaign_id',
        'campaign_name',
    ];

    /** @var array<string, string>|null campaign_id => channel, memoised per process */
    private static ?array $memo = null;

    public static function ensureTable(): void
    {
        if (SchemaMemo::hasTable('amazon_ads_nar')) {
            return;
        }
        try {
            Schema::create('amazon_ads_nar', function (Blueprint $table) {
                $table->id();
                $table->string('channel', 8)->default('sp');
                $table->string('campaign_id', 64)->unique();
                $table->string('campaign_name')->nullable();
                $table->timestamps();
            });
        } catch (\Throwable $e) {
            Log::error('amazon_ads_nar create failed', ['error' => $e->getMessage()]);
            throw new \RuntimeException('Could not create amazon_ads_nar: '.$e->getMessage(), 0, $e);
        }
    }

    public static function normalizeId(mixed $id): string
    {
        return trim((string) $id);
    }

    /**
     * Every campaign whose NAR switch is ON.
     *
     * @return array<string, string> campaign_id => channel (sp|sb|sd)
     */
    public static function idMap(bool $fresh = false): array
    {
        if (! $fresh && self::$memo !== null) {
            return self::$memo;
        }
        $out = [];
        try {
            self::ensureTable();
            foreach (self::query()->get(['campaign_id', 'channel']) as $row) {
                $cid = self::normalizeId($row->campaign_id);
                if ($cid !== '') {
                    $out[$cid] = (string) ($row->channel ?: 'sp');
                }
            }
        } catch (\Throwable $e) {
            Log::warning('amazon_ads_nar read failed', ['error' => $e->getMessage()]);

            return [];
        }

        return self::$memo = $out;
    }

    public static function isOn(mixed $campaignId): bool
    {
        $cid = self::normalizeId($campaignId);

        return $cid !== '' && isset(self::idMap()[$cid]);
    }

    /**
     * The NAR campaign ids among the given ones.
     *
     * @param  iterable<mixed>  $campaignIds
     * @return list<string>
     */
    public static function narAmong(iterable $campaignIds): array
    {
        $map = self::idMap();
        if ($map === []) {
            return [];
        }
        $out = [];
        foreach ($campaignIds as $id) {
            $cid = self::normalizeId($id);
            if ($cid !== '' && isset($map[$cid])) {
                $out[$cid] = $cid;
            }
        }

        return array_values($out);
    }

    /**
     * The given ids without the NAR campaigns (order kept).
     *
     * @param  list<mixed>  $campaignIds
     * @return list<mixed>
     */
    public static function excluding(array $campaignIds): array
    {
        $map = self::idMap();
        if ($map === []) {
            return array_values($campaignIds);
        }

        return array_values(array_filter(
            $campaignIds,
            static fn ($id): bool => ! isset($map[self::normalizeId($id)])
        ));
    }

    public static function set(string $channel, string $campaignId, ?string $campaignName, bool $on): void
    {
        self::ensureTable();
        $cid = self::normalizeId($campaignId);
        if ($cid === '') {
            return;
        }
        if ($on) {
            self::query()->updateOrCreate(
                ['campaign_id' => $cid],
                ['channel' => in_array($channel, ['sp', 'sb', 'sd'], true) ? $channel : 'sp', 'campaign_name' => $campaignName]
            );
        } else {
            self::query()->where('campaign_id', $cid)->delete();
        }
        self::$memo = null;
    }

    public static function forgetMemo(): void
    {
        self::$memo = null;
    }
}
