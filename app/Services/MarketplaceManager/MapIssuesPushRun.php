<?php

namespace App\Services\MarketplaceManager;

use App\Console\Commands\PushMissingMappingInventory;
use App\Support\Marketplace\MappingChannelCounts;
use Illuminate\Support\Facades\Cache;

/**
 * State of one "Push Shopify inventory" run started from /map-issues.
 *
 * A run walks the channels /map-issues lists with a count, ONE channel at a time (biggest count first), and pushes
 * Shopify qty for exactly the SKUs counted for that channel. The scheduler command mm:run-map-issues-push does the
 * work in-process (no queue worker needed). The state lives in the cache so the page can poll it, and the modal can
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
    private const RUN_KEY = 'mm_push_all:run:';

    private const CURRENT_KEY = 'mm_push_all:current';

    private const CANCEL_KEY = 'mm_push_all:cancel:';

    /** A running run that has not been written for this long is treated as dead (its process stopped). */
    public const STALE_SECONDS = 900;

    public static function current(): ?array
    {
        try {
            $id = Cache::get(self::CURRENT_KEY);
            if (! is_string($id) || $id === '') {
                return null;
            }

            return self::get($id);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function get(string $id): ?array
    {
        try {
            $run = Cache::get(self::RUN_KEY.$id);

            return is_array($run) ? $run : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function save(array $run): void
    {
        $run['updated_at'] = time();
        Cache::put(self::RUN_KEY.$run['id'], $run, now()->addDay());
        Cache::put(self::CURRENT_KEY, $run['id'], now()->addDay());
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
        Cache::put(self::CANCEL_KEY.$id, 1, now()->addDay());
    }

    public static function cancelRequested(string $id): bool
    {
        try {
            return (bool) Cache::get(self::CANCEL_KEY.$id, false);
        } catch (\Throwable $e) {
            return false;
        }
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
