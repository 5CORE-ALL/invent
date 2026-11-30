<?php

namespace App\Services\MarketplaceManager;

use App\Models\MarketplaceSyncSettings;
use Illuminate\Bus\UniqueLock;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/**
 * Shared Shopify import dispatch helpers for Marketplace Manager channels.
 */
class MarketplaceShopifyImportQueue
{
    /** Shared floor for auto-import when a channel has no older dedicated cutoff. */
    public const DEFAULT_IMPORT_CUTOFF_DATE = '2026-07-07';

    /**
     * Rows the dispatcher may queue. skipped_closed / skipped_unpaid are included
     * so widening eligibility can pick up rows skipped under the old rules.
     *
     * @var list<string>
     */
    public const DISPATCHABLE_IMPORT_STATUSES = ['ready', 'import_failed', 'failed', 'skipped_closed', 'skipped_unpaid'];

    public static function defaultImportCutoff(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(self::DEFAULT_IMPORT_CUTOFF_DATE, 'America/Los_Angeles')->startOfDay();
    }

    public static function shouldDispatchImports(string $slug, bool $requested = false): bool
    {
        return $requested || MarketplaceSyncSettings::canAutoImportToShopify($slug);
    }

    /**
     * Unique locks / crashed workers can leave import_status=queued with no jobs
     * row and no shopify_order_id. Reset those rows when this order's import job
     * is not actually sitting on the dedicated mm-{slug} queue.
     *
     * Do not require the whole queue to be empty — Amazon order-sync / tracking
     * jobs share mm-amazon and would otherwise freeze Shopify imports forever.
     *
     * @param  class-string  $modelClass
     * @param  callable(Builder):void|null  $constrain
     */
    public static function releaseStuckQueued(string $modelClass, string $queue, ?callable $constrain = null): int
    {
        $table = (new $modelClass)->getTable();
        if (! Schema::hasColumn($table, 'import_status')) {
            return 0;
        }

        $query = $modelClass::query()
            ->where('import_status', 'queued')
            ->where(function ($q) {
                $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
            });

        if ($constrain) {
            $constrain($query);
        }

        $ids = $query->limit(4000)->pluck('id')
            ->map(static fn ($id) => (int) $id)
            ->filter(static fn ($id) => $id > 0)
            ->values()
            ->all();

        if ($ids === []) {
            return 0;
        }

        // One pass over the waiting payloads collecting every id they mention (was ids x payloads,
        // which stalled the dispatcher once the queue held thousands of jobs).
        $referencedIds = [];
        $queues = array_values(array_unique(array_merge(
            [$queue],
            self::companionImportQueues($queue)
        )));
        foreach (DB::table('jobs')->whereIn('queue', $queues)->orderBy('id')->pluck('payload') as $payload) {
            $blob = (string) $payload;
            if (preg_match_all('/;i:(\d+);|;s:\d+:"(\d+)";|import[-:](\d+)/', $blob, $m) > 0) {
                foreach ([1, 2, 3] as $g) {
                    foreach ($m[$g] as $found) {
                        if ($found !== '') {
                            $referencedIds[(int) $found] = true;
                        }
                    }
                }
            }
        }

        $stuck = [];
        foreach ($ids as $id) {
            if (! isset($referencedIds[$id])) {
                $stuck[] = $id;
            }
        }

        if ($stuck === []) {
            return 0;
        }

        $updated = 0;
        foreach (array_chunk($stuck, 500) as $chunk) {
            $updated += (int) $modelClass::query()
                ->whereIn('id', $chunk)
                ->where('import_status', 'queued')
                ->where(function ($q) {
                    $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
                })
                ->update(['import_status' => 'ready']);
        }

        return $updated;
    }

    /**
     * Other queues that can hold import jobs for the same channel as $queue
     * (a split channel keeps its imports on mm-{slug}-import).
     *
     * @return list<string>
     */
    protected static function companionImportQueues(string $queue): array
    {
        $out = [];
        foreach (MarketplaceManagerRegistry::SPLIT_ORDER_QUEUE_SLUGS as $slug) {
            if ($queue === MarketplaceManagerRegistry::queueFor($slug) || $queue === MarketplaceManagerRegistry::importQueueFor($slug)) {
                $out[] = MarketplaceManagerRegistry::queueFor($slug);
                $out[] = MarketplaceManagerRegistry::importQueueFor($slug);
            }
        }

        return $out;
    }

    /**
     * Queue an import job. A unique job whose lock is held (same marketplace order already
     * queued or running) is not queued again — releasing that lock here used to put two
     * imports of one order on the queue. Returns false when skipped for that reason.
     */
    public static function push(object $job, string $queue): bool
    {
        $queue = MarketplaceManagerRegistry::routeImportQueue($queue, $job);

        if ($job instanceof ShouldBeUnique) {
            // The lock must outlive the time a job can wait in a backlog. A lock that expires
            // while the job is still queued lets the dispatcher add a second copy every cycle.
            if (property_exists($job, 'uniqueFor') && (int) $job->uniqueFor < 21600) {
                $job->uniqueFor = 21600;
            }
            try {
                if (! (new UniqueLock(app('cache.store')))->acquire($job)) {
                    return false;
                }
            } catch (\Throwable $e) {
                Log::debug('MarketplaceShopifyImportQueue: unique lock check skipped', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Queue::connection('database')->pushOn($queue, $job);

        return true;
    }

    /**
     * Network / Shopify 5xx / rate-limit / duplicate-check API failures should
     * retry instead of permanently marking import_failed.
     */
    public static function isRetryableShopifyFailure(?int $status, ?string $reason): bool
    {
        if ($status === 429 || ($status !== null && $status >= 500)) {
            return true;
        }

        $reason = (string) $reason;
        if ($reason === '') {
            return false;
        }

        return stripos($reason, 'cURL error') !== false
            || stripos($reason, 'timed out') !== false
            || stripos($reason, 'Connection refused') !== false
            || stripos($reason, 'SSL certificate') !== false
            || stripos($reason, 'duplicate check') !== false
            || stripos($reason, 'Push blocked to avoid duplicates') !== false;
    }

    /**
     * Rows already linked to Shopify should show imported, not ready/queued/failed.
     *
     * @param  class-string  $modelClass
     * @param  callable(\Illuminate\Database\Eloquent\Builder):void|null  $constrain
     */
    public static function markLinkedAsImported(string $modelClass, ?callable $constrain = null): int
    {
        $table = (new $modelClass)->getTable();
        if (! Schema::hasColumn($table, 'shopify_order_id') || ! Schema::hasColumn($table, 'import_status')) {
            return 0;
        }

        $query = $modelClass::query()
            ->whereNotNull('shopify_order_id')
            ->where('shopify_order_id', '!=', '')
            ->where(function ($q) {
                $q->whereNull('import_status')
                    ->orWhereNotIn('import_status', ['imported']);
            });

        if ($constrain) {
            $constrain($query);
        }

        return (int) $query->limit(4000)->update(['import_status' => 'imported']);
    }

    /**
     * @param  class-string  $modelClass
     * @param  callable(\Illuminate\Database\Eloquent\Builder):void|null  $constrain
     */
    public static function prepareForDispatch(string $modelClass, string $queue, ?callable $constrain = null): int
    {
        self::markLinkedAsImported($modelClass, $constrain);
        $released = self::releaseStuckQueued($modelClass, $queue, $constrain);
        // Only age rows out after the unique-lock window (6 h). A shorter age-out flipped rows that
        // still had a waiting job back to "ready" and the dispatcher queued them again, forever.
        $released += self::releaseStaleQueuedByAge($modelClass, 360, $constrain);

        return $released;
    }

    /**
     * Workers that die mid-job leave import_status=queued with a reserved
     * payload that never completes. Age-out those rows so the next pass
     * can re-queue without waiting for the jobs table to go empty.
     *
     * @param  class-string  $modelClass
     * @param  callable(Builder):void|null  $constrain
     */
    public static function releaseStaleQueuedByAge(string $modelClass, int $minutes = 20, ?callable $constrain = null): int
    {
        $table = (new $modelClass)->getTable();
        if (! Schema::hasColumn($table, 'import_status') || ! Schema::hasColumn($table, 'updated_at')) {
            return 0;
        }

        $query = $modelClass::query()
            ->where('import_status', 'queued')
            ->where(function ($q) {
                $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
            })
            ->where('updated_at', '<', now()->subMinutes(max(5, $minutes)));

        if ($constrain) {
            $constrain($query);
        }

        return (int) $query->limit(4000)->update(['import_status' => 'ready']);
    }

    /**
     * Queue one Shopify import per marketplace order, newest first.
     * Sibling line rows that already have a Shopify id are linked instead of
     * creating a second order.
     *
     * @param  class-string  $modelClass
     * @param  callable(int):object  $makeJob
     * @param  callable(Builder):void|null  $constrain
     */
    public static function dispatchLatestUnpushed(
        string $slug,
        string $modelClass,
        callable $makeJob,
        string $orderIdColumn = 'order_id',
        ?callable $constrain = null,
        int $scanLimit = 400,
        int $dispatchLimit = 200
    ): int {
        if (! MarketplaceSyncSettings::canAutoImportToShopify($slug)) {
            return 0;
        }

        $queue = MarketplaceManagerRegistry::queueFor($slug);
        self::prepareForDispatch($modelClass, $queue, $constrain);

        $paidOnly = MarketplaceSyncSettings::importPaidOrdersOnly($slug);
        $table = (new $modelClass)->getTable();
        $hasOrderDate = Schema::hasColumn($table, 'order_date');
        $hasImportStatus = Schema::hasColumn($table, 'import_status');

        $query = $modelClass::query()
            ->where(function ($q) {
                $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
            })
            ->where(function ($q) {
                $q->whereNull('import_status')
                    ->orWhereIn('import_status', self::DISPATCHABLE_IMPORT_STATUSES);
            });
        if ($constrain) {
            $constrain($query);
        }
        if ($hasOrderDate) {
            $query->orderByDesc('order_date');
        }
        $query->orderByDesc('id')->limit(max(1, $scanLimit));

        $seen = [];
        $dispatched = 0;
        foreach ($query->get() as $order) {
            $orderId = trim((string) ($order->{$orderIdColumn} ?? ''));
            if ($orderId === '' || isset($seen[$orderId])) {
                continue;
            }
            $seen[$orderId] = true;

            $alreadyImported = $modelClass::query()
                ->where($orderIdColumn, $orderId)
                ->whereNotNull('shopify_order_id')
                ->where('shopify_order_id', '!=', '')
                ->value('shopify_order_id');
            if ($alreadyImported) {
                $modelClass::query()
                    ->where($orderIdColumn, $orderId)
                    ->where(function ($q) {
                        $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
                    })
                    ->update([
                        'shopify_order_id' => (string) $alreadyImported,
                        'import_status' => 'imported',
                    ]);
                continue;
            }

            if ($paidOnly && ! MarketplaceOrderPaidFilter::isPaid($slug, $order)) {
                if ($hasImportStatus) {
                    $modelClass::query()
                        ->where($orderIdColumn, $orderId)
                        ->where(function ($q) {
                            $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
                        })
                        ->update(['import_status' => 'skipped_unpaid']);
                }
                continue;
            }

            try {
                self::push($makeJob((int) $order->id), $queue);
                $modelClass::query()
                    ->where($orderIdColumn, $orderId)
                    ->where(function ($q) {
                        $q->whereNull('shopify_order_id')->orWhere('shopify_order_id', '');
                    })
                    ->update(['import_status' => 'queued']);
                $dispatched++;
                if ($dispatched >= $dispatchLimit) {
                    break;
                }
            } catch (\Throwable $e) {
                Log::warning('MarketplaceShopifyImportQueue: failed to queue import', [
                    'slug' => $slug,
                    'id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $dispatched;
    }

    /**
     * True when a database-queue payload still holds this model/job id
     * (PHP-serialized constructor ints, JSON ids, uniqueId suffixes).
     */
    protected static function payloadReferencesId(string $blob, int $id): bool
    {
        if ($blob === '' || $id <= 0) {
            return false;
        }

        $idStr = (string) $id;

        return str_contains($blob, ';i:'.$idStr.';')
            || str_contains($blob, ';s:'.strlen($idStr).':"'.$idStr.'";')
            || (bool) preg_match('/import[-:]'.$idStr.'(?!\d)/', $blob);
    }
}
