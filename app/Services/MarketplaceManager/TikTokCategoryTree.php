<?php

namespace App\Services\MarketplaceManager;

use App\Services\TikTokShopService;
use Illuminate\Support\Facades\Storage;

/**
 * The leaf categories of a TikTok shop (id => path "A > B > C"), downloaded once and kept in a file for a week.
 * TikTok 1 and TikTok 2 each keep their own file.
 */
class TikTokCategoryTree
{
    private static array $memo = [];

    private static function file(string $shop): string
    {
        return 'tiktok_cache/'.$shop.'_categories.json';
    }

    /**
     * @return array{nodes: array<string, string>, updated_at: string, fresh: bool}  nodes: leaf category id => path
     */
    public static function read(string $shop): array
    {
        if (isset(self::$memo[$shop])) {
            return self::$memo[$shop];
        }
        $out = ['nodes' => [], 'updated_at' => '', 'fresh' => false];
        try {
            $disk = Storage::disk('local');
            if ($disk->exists(self::file($shop))) {
                $json = json_decode((string) $disk->get(self::file($shop)), true);
                if (is_array($json) && is_array($json['nodes'] ?? null)) {
                    $at = (int) ($json['at'] ?? 0);
                    $out = [
                        'nodes' => $json['nodes'],
                        'updated_at' => $at > 0 ? date('Y-m-d H:i', $at) : '',
                        'fresh' => $at > 0 && (now()->timestamp - $at) < 7 * 86400,
                    ];
                }
            }
        } catch (\Throwable $e) {
            // no file
        }

        return self::$memo[$shop] = $out;
    }

    /**
     * Laravel creates the folder private (0700). The list downloaded from the command line (as root) was then invisible to the
     * website user, so the page waited for a list that was already there. Make the folder and file readable and writable
     * for both.
     */
    public static function openAccess(string $shop): void
    {
        try {
            $file = Storage::disk('local')->path(self::file($shop));
            @chmod(dirname($file), 0777);
            @chmod($file, 0666);
        } catch (\Throwable $e) {
            // best effort
        }
    }

    /** True when the list file exists on disk but this process may not read it (wrong owner / mode). */
    public static function unreadable(string $shop): bool
    {
        try {
            $file = Storage::disk('local')->path(self::file($shop));
            if (! file_exists($file)) {
                return is_dir(dirname($file)) && ! is_readable(dirname($file));
            }

            return ! is_readable($file);
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function forget(string $shop): void
    {
        unset(self::$memo[$shop]);
    }

    public static function path(string $shop, string $id): string
    {
        return (string) (self::read($shop)['nodes'][$id] ?? '');
    }

    /**
     * Downloads the category list from TikTok and keeps it.
     *
     * @return array{count: int, error: string}
     */
    public static function download(TikTokShopService $api, string $shop): array
    {
        $leaves = $api->allCategoryLeaves();
        $nodes = [];
        foreach ($leaves as $leaf) {
            $id = trim((string) ($leaf['id'] ?? ''));
            if ($id === '') {
                continue;
            }
            $parts = is_array($leaf['parts'] ?? null) && $leaf['parts'] !== []
                ? $leaf['parts']
                : explode(' - ', (string) ($leaf['path'] ?? $leaf['name'] ?? $id));
            $parts = array_values(array_filter(array_map('trim', array_map('strval', $parts)), static fn ($p) => $p !== ''));
            $nodes[$id] = $parts !== [] ? implode(' > ', $parts) : (string) ($leaf['name'] ?? $id);
        }
        if ($nodes === []) {
            $why = trim($api->lastCategoryTreeError);

            return ['count' => 0, 'error' => 'TikTok returned no categories'.($why !== '' ? ': '.$why : '.')];
        }
        try {
            Storage::disk('local')->put(self::file($shop), json_encode(['at' => now()->timestamp, 'nodes' => $nodes], JSON_UNESCAPED_UNICODE));
        } catch (\Throwable $e) {
            return ['count' => count($nodes), 'error' => 'The category list could not be saved: '.$e->getMessage()];
        }
        self::openAccess($shop);
        self::forget($shop);

        return ['count' => count($nodes), 'error' => ''];
    }
}
