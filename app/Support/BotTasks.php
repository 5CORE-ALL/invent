<?php

namespace App\Support;

use App\Models\Task;
use App\Models\User;
use App\Support\Marketplace\ListingChannelCounts;
use App\Support\Marketplace\MasterListingDetails;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Tasks the app creates by itself that are not an Automated Task template and not an ATE rule.
 * They land in the normal task list, so the Automated Tasks page shows them on the Bot Task tab.
 */
class BotTasks
{
    /** @var list<string> */
    public const MANAGE_EMAILS = ['president@5core.com', 'tech-support@5core.com'];

    /**
     * link8 prefixes written by the creators, => short source name.
     *
     * @var array<string, string>
     */
    private const LINK_PREFIXES = [
        'listing-nf-' => 'Listing not found',
        'page-attendance-' => 'Page attendance',
        'temu1_ad_reject_' => 'Temu ad reject',
        'sku_delete_' => 'SKU delete',
        'dc-delist-' => 'DC delist',
    ];

    public static function canManage(?User $user): bool
    {
        $email = strtolower(trim((string) ($user->email ?? '')));

        return $email !== '' && in_array($email, self::MANAGE_EMAILS, true);
    }

    public static function isBotTask(Task $task): bool
    {
        if ((int) ($task->is_automate_task ?? 0) === 1 || ! empty($task->automate_task_id)) {
            return false;
        }

        $link = (string) ($task->link8 ?? '');
        foreach (array_keys(self::LINK_PREFIXES) as $prefix) {
            if ($link !== '' && str_starts_with($link, $prefix)) {
                return true;
            }
        }

        $description = (string) ($task->description ?? '');

        return str_starts_with($description, 'Auto-created when container')
            || str_contains($description, 'Auto-created by dynamic task rule')
            || str_starts_with($description, 'Created from 5Core Chat')
            || str_contains($description, 'Generated from meeting');
    }

    public static function source(Task $task): string
    {
        $link = (string) ($task->link8 ?? '');
        foreach (self::LINK_PREFIXES as $prefix => $name) {
            if ($link !== '' && str_starts_with($link, $prefix)) {
                return $name;
            }
        }
        $description = (string) ($task->description ?? '');
        if (str_starts_with($description, 'Auto-created when container')) {
            return 'Container arrived';
        }
        if (str_contains($description, 'Auto-created by dynamic task rule')) {
            return 'Dynamic task rule';
        }
        if (str_starts_with($description, 'Created from 5Core Chat')) {
            return 'Chat';
        }
        if (str_contains($description, 'Generated from meeting')) {
            return 'Meeting';
        }

        return 'Bot';
    }

    public static function query(): Builder
    {
        $q = Task::query()->where(function ($q) {
            $q->whereNull('is_automate_task')->orWhere('is_automate_task', 0);
        });
        if (Schema::hasColumn('tasks', 'automate_task_id')) {
            $q->whereNull('automate_task_id');
        }
        $q->where(function ($q) {
            foreach (array_keys(self::LINK_PREFIXES) as $prefix) {
                $q->orWhere('link8', 'like', $prefix.'%');
            }
            $q->orWhere('description', 'like', 'Auto-created when container%')
                ->orWhere('description', 'like', '%Auto-created by dynamic task rule%')
                ->orWhere('description', 'like', 'Created from 5Core Chat%')
                ->orWhere('description', 'like', '%Generated from meeting%');
        });

        return $q;
    }

    /**
     * The SKU is already on /missing-listing for this channel, and an open Missing Listing task
     * already covers it, so a separate "Listing not found" task would be the same work twice.
     */
    public static function coveredByMissingListingTask(string $sku, string $channel): bool
    {
        $sku = strtoupper(trim($sku));
        if ($sku === '' || $channel === '' || ! Schema::hasTable('tasks')) {
            return false;
        }
        if (! self::skuIsOnMissingListing($sku, $channel)) {
            return false;
        }

        $like = '%'.addcslashes($sku, '%_\\').'%';

        return Task::query()
            ->where(function ($q) {
                $q->whereNull('status')->orWhereNotIn('status', ['Done', 'Archived']);
            })
            ->where(function ($q) {
                $q->where('group', 'Missing Listing')
                    ->orWhere('link8', MissingListingDailyAutomatedTask::MARKER)
                    ->orWhere('title', 'like', 'Missing Listing%');
            })
            ->where(function ($q) use ($like) {
                // The daily task has no SKU in it and covers every SKU on the page.
                // A per-SKU task only covers the SKU it names.
                $q->where('title', 'like', 'Missing Listing%')
                    ->orWhere('link8', MissingListingDailyAutomatedTask::MARKER)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->exists();
    }

    private static function skuIsOnMissingListing(string $sku, string $channel): bool
    {
        try {
            $key = ListingChannelCounts::normalize($channel);
            if ($key === '') {
                return false;
            }
            $set = Cache::remember('bot-task-missing-skus:'.$key, now()->addMinutes(10), function () use ($channel) {
                $skus = [];
                foreach (MasterListingDetails::missingSkus($channel) as $row) {
                    $name = strtoupper(trim((string) ($row['sku'] ?? '')));
                    if ($name !== '') {
                        $skus[$name] = true;
                    }
                }

                return $skus;
            });

            return isset($set[$sku]);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
