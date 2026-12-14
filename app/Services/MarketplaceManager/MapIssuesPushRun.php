<?php

namespace App\Services\MarketplaceManager;

use App\Console\Commands\PushMissingMappingInventory;
use App\Support\Marketplace\MappingChannelCounts;

/**
 * State of one "Push Shopify inventory" run started from /map-issues.
 *
 * A run walks the channels /map-issues lists with a count, ONE channel at a time (biggest count first), and pushes
 * Shopify qty for exactly the SKUs counted for that channel. The scheduler command mm:run-map-issues-push does the
 * work in-process (no queue worker needed). The state lives in a JSON file so the page can poll it, and the modal can
 * be closed and reopened while the run goes on.
 *
 * run = {id, status, by, created_at, started_at, updated_at, finished_at, now, channels: [channel...]}
 *   status:  queued (waiting for the scheduler) | running | done | cancelled | failed
 *   now:     {slug, label, phase, skus: [...], at}  what is happening this second
 * channel = {slug, mm, label, image, expected, status, note, started_at, finished_at, fixed, failed, skus: [sku...]|null}
 *   status:  waiting | loading | running | done | failed | empty | cancelled
 * sku = {sku, status, message}
 *   status:  waiting | sending | verifying | success | failed | cancelled
 */
final class MapIssuesPushRun
{
    /** A running run that has not been written for this long is treated as dead (its process stopped). */
    public const STALE_SECONDS = 900;

    // The state lives in a small JSON file, not the cache: `php artisan optimize:clear` (or a cache that the
    // web user and the scheduler user cannot both write) used to wipe or hide the run, and the button then
    // sat on "Starting" forever. The file is world-writable so the web process and the scheduler can both update it.
    private static function dir(): string
    {
        $dir = storage_path('app/marketplace/map_issues_push');
        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
            @chmod($dir, 0777);
        }

        return $dir;
    }

    private static function write(string $path, string $contents): void
    {
        $existed = is_file($path);
        if (@file_put_contents($path, $contents, LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write '.$path.' (check that storage/app/marketplace is writable by the web server and by the scheduler user)');
        }
        if (! $existed) {
            @chmod($path, 0666);
        }
    }

    public static function runPath(): string
    {
        return self::dir().'/run.json';
    }

    public static function current(): ?array
    {
        $path = self::runPath();
        if (! is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $run = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($run) && isset($run['id']) ? $run : null;
    }

    public static function get(string $id): ?array
    {
        $run = self::current();

        return $run !== null && (string) $run['id'] === $id ? $run : null;
    }

    public static function save(array $run): void
    {
        $run['updated_at'] = time();
        self::write(self::runPath(), (string) json_encode($run, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Waiting for the scheduler, or working and writing progress. */
    public static function isActive(?array $run): bool
    {
        if ($run === null) {
            return false;
        }
        if (($run['status'] ?? '') === 'queued') {
            return (time() - (int) ($run['created_at'] ?? 0)) < 1800;
        }
        if (($run['status'] ?? '') === 'running') {
            return (time() - (int) ($run['updated_at'] ?? 0)) < self::STALE_SECONDS;
        }

        return false;
    }

    /** The command may take this run: it is waiting, or its earlier process died mid-way. */
    public static function claimable(?array $run): bool
    {
        if ($run === null) {
            return false;
        }
        if (($run['status'] ?? '') === 'queued') {
            return true;
        }

        return ($run['status'] ?? '') === 'running'
            && (time() - (int) ($run['updated_at'] ?? 0)) >= self::STALE_SECONDS;
    }

    public static function requestCancel(string $id): void
    {
        self::write(self::dir().'/cancel.txt', $id);
    }

    public static function cancelRequested(string $id): bool
    {
        $path = self::dir().'/cancel.txt';

        return is_file($path) && trim((string) @file_get_contents($path)) === $id;
    }
    /**
     * Channels /map-issues lists with a count, biggest count first (the order the table shows them).
     *
     * @return list<array<string, mixed>>
     */
    public static function channelsToPush(): array
    {
        $rows = [];
        foreach (MappingChannelCounts::masterRows(true) as $pos => $row) {
            if (! is_array($row) || ! empty($row['not_counted'])) {
                continue;
            }
            $count = (int) ($row['missing_mapping_titas'] ?? 0);
            $slug = (string) ($row['channel_slug'] ?? '');
            $mm = MarketplaceListingQtyMatchService::fromMapIssuesSlug($slug);
            if ($count < 1 || $mm === null || ! in_array($mm, PushMissingMappingInventory::CHANNELS, true)) {
                continue;
            }
            $rows[] = ['pos' => $pos, 'count' => $count, 'channel' => [
                'slug' => $slug,
                'mm' => $mm,
                'label' => (string) ($row['channel'] ?? $slug),
                'image' => $row['image'] ?? null,
                'expected' => $count,
                'status' => 'waiting',
                'note' => '',
                'started_at' => null,
                'finished_at' => null,
                'fixed' => 0,
                'failed' => 0,
                'skus' => null,
            ]];
        }
        usort($rows, static fn ($a, $b) => [$b['count'], $a['pos']] <=> [$a['count'], $b['pos']]);

        return array_values(array_map(static fn ($r) => $r['channel'], $rows));
    }

    /**
     * @param  list<array<string, mixed>>  $channels
     */
    public static function create(array $channels, string $by): array
    {
        $run = [
            'id' => bin2hex(random_bytes(6)),
            'status' => 'queued',
            'by' => $by,
            'created_at' => time(),
            'started_at' => null,
            'updated_at' => time(),
            'finished_at' => null,
            'now' => null,
            'channels' => array_values($channels),
        ];
        self::save($run);

        return $run;
    }
}
