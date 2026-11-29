<?php

namespace App\Support;

/**
 * "Progress" column on /promotions: how many SKUs are pushed to the channel out of the SKUs whose slab has a discount.
 * Written by the slab jobs (promo:slab-apply, temu:lightning-slab) while they run and when they finish;
 * one small JSON file per channel (storage/app/promo-progress/<channel>.json), so nothing heavy is read on page load.
 */
class PromoProgress
{
    private static function path(string $channel): string
    {
        return storage_path('app/promo-progress/'.preg_replace('/[^a-z0-9_]/', '', strtolower($channel)).'.json');
    }

    /**
     * @param  array{pushed:int,total:int,state?:string,skipped?:int,failed?:int,note?:string}  $data
     */
    public static function write(string $channel, array $data): void
    {
        try {
            $path = self::path($channel);
            if (! is_dir(dirname($path))) {
                @mkdir(dirname($path), 0775, true);
            }
            $data['state'] = $data['state'] ?? 'done';
            $data['updated_at'] = date('c');
            @file_put_contents($path, json_encode($data), LOCK_EX);
        } catch (\Throwable) {
            // progress is informational only
        }
    }

    /**
     * Fingerprint of a channel's Dil vs PRMT slabs. A run stores it with its progress; when the slabs are edited afterwards
     * the fingerprints differ and the column shows "not applied yet" instead of numbers that belong to the old slabs.
     *
     * @param  list<array<string, mixed>>  $rules
     */
    public static function fingerprint(array $rules): string
    {
        $parts = [];
        foreach ($rules as $r) {
            $parts[] = [
                (string) ($r['key'] ?? ''),
                round((float) ($r['prmt'] ?? 0), 2),
                isset($r['min']) ? round((float) $r['min'], 2) : null,
                isset($r['max']) ? round((float) $r['max'], 2) : null,
                ! empty($r['deleted']),
            ];
        }
        usort($parts, static fn ($a, $b) => strcmp((string) $a[0], (string) $b[0]));

        return md5(json_encode($parts));
    }

    /** @return array<string, mixed>|null */
    public static function read(string $channel): ?array
    {
        $path = self::path($channel);
        if (! is_file($path)) {
            return null;
        }
        $d = json_decode((string) @file_get_contents($path), true);
        if (! is_array($d)) {
            return null;
        }
        // A run that died leaves "running" behind: show it as finished after 2 hours.
        if (($d['state'] ?? '') === 'running' && isset($d['updated_at']) && strtotime((string) $d['updated_at']) < time() - 7200) {
            $d['state'] = 'done';
        }

        return $d;
    }
}
