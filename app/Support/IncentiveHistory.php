<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserIncentive;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Month-by-month incentive history.
 *
 * Every incentive row is kept (inactive rows are never hidden here), and every change
 * (created / amount or cutoff changed / paid / closed by cutoff / ended / transferred / deleted)
 * is written to `user_incentive_logs`, so "what happened to my incentive?" always has an answer.
 */
class IncentiveHistory
{
    public const TABLE = 'user_incentive_logs';

    private static ?bool $logReady = null;

    public static function logReady(): bool
    {
        if (self::$logReady === null) {
            try {
                self::$logReady = Schema::hasTable(self::TABLE);
            } catch (\Throwable $e) {
                self::$logReady = false;
            }
        }

        return self::$logReady;
    }

    /**
     * Write one history line. Never throws: history must not break the incentive flow.
     */
    public static function log(?UserIncentive $row, string $event, string $detail = '', ?float $amount = null, ?int $userId = null): void
    {
        try {
            if (! self::logReady()) {
                return;
            }
            $actor = Auth::id();
            DB::table(self::TABLE)->insert([
                'user_incentive_id' => $row?->id,
                'user_id' => (int) ($userId ?? $row?->user_id ?? 0),
                'event' => mb_substr($event, 0, 24),
                'title' => $row ? mb_substr((string) $row->title, 0, 200) : null,
                'amount' => $amount ?? ($row && is_numeric($row->amount) ? (float) $row->amount : null),
                'cutoff' => $row ? mb_substr((string) ($row->additional_condition ?? ''), 0, 32) : null,
                'detail' => $detail !== '' ? mb_substr($detail, 0, 500) : null,
                'actor_user_id' => $actor ? (int) $actor : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // ignore
        }
    }

    /**
     * Model hook: describe what changed on an updated row.
     */
    public static function logUpdate(UserIncentive $row): void
    {
        $changes = $row->getChanges();
        $parts = [];
        $event = 'changed';
        $money = static fn ($v) => is_numeric($v) ? '₹'.number_format((float) $v, 0) : '—';

        if (array_key_exists('user_id', $changes)) {
            $event = 'transferred';
            $to = User::query()->where('id', (int) $row->user_id)->value('name');
            $parts[] = 'moved to '.($to ?: 'user #'.$row->user_id);
        }
        if (array_key_exists('amount', $changes)) {
            $parts[] = 'amount '.$money($row->getOriginal('amount')).' → '.$money($row->amount);
        }
        if (array_key_exists('additional_condition', $changes)) {
            $parts[] = 'cutoff '.(trim((string) $row->getOriginal('additional_condition')) ?: '—').' → '.(trim((string) $row->additional_condition) ?: '—');
        }
        if (array_key_exists('title', $changes)) {
            $parts[] = 'target "'.mb_substr((string) $row->getOriginal('title'), 0, 60).'" → "'.mb_substr((string) $row->title, 0, 60).'"';
        }
        if (array_key_exists('is_active', $changes)) {
            if ($row->is_active) {
                $event = $event === 'changed' ? 'reopened' : $event;
                $parts[] = 'turned active again';
            } else {
                $reason = (string) ($row->inactive_reason ?? '');
                $event = $event === 'changed' ? 'closed' : $event;
                $parts[] = 'made inactive'.($reason !== '' ? ' ('.$reason.')' : '');
            }
        }
        if (array_key_exists('achieved_at', $changes)) {
            $parts[] = $row->achieved_at ? 'marked achieved' : 'achieved mark removed';
        }

        if ($parts === []) {
            return;
        }

        self::log($row, $event, implode('; ', $parts));
    }

    /**
     * @return array{months: list<array<string, mixed>>, totals: array<string, float|int>}
     */
    public static function forUser(int $userId): array
    {
        $rows = UserIncentive::query()
            ->where('user_id', $userId)
            ->orderBy('id')
            ->get();

        $logs = collect();
        if (self::logReady()) {
            $logs = DB::table(self::TABLE)
                ->where('user_id', $userId)
                ->orWhereIn('user_incentive_id', $rows->pluck('id')->all() ?: [0])
                ->orderBy('created_at')
                ->orderBy('id')
                ->get();
        }
        $actors = User::query()
            ->whereIn('id', $logs->pluck('actor_user_id')->filter()->unique()->all() ?: [0])
            ->pluck('name', 'id');
        $byIncentive = $logs->groupBy('user_incentive_id');

        $eventLabel = [
            'created' => 'Added',
            'changed' => 'Edited',
            'paid' => 'Paid',
            'closed' => 'Closed',
            'ended' => 'Ended',
            'reopened' => 'Re-opened',
            'transferred' => 'Transferred',
            'deleted' => 'Deleted',
        ];
        $mapEvents = function ($list) use ($actors, $eventLabel) {
            return collect($list)->map(fn ($l) => [
                'event' => (string) $l->event,
                'label' => $eventLabel[$l->event] ?? ucfirst((string) $l->event),
                'detail' => (string) ($l->detail ?? ''),
                'amount' => $l->amount !== null ? (float) $l->amount : null,
                'at' => $l->created_at ? Carbon::parse($l->created_at)->format('j M Y, g:i A') : '',
                'by' => $l->actor_user_id ? (string) ($actors[(int) $l->actor_user_id] ?? '') : '',
            ])->values()->all();
        };

        // Requests the person made (claim / extend / end / help) and whether they were accepted or rejected.
        $requestsByIncentive = collect();
        if (Schema::hasTable('user_incentive_extend_requests') && $rows->isNotEmpty()) {
            $reqs = \App\Models\UserIncentiveExtendRequest::query()
                ->whereIn('user_incentive_id', $rows->pluck('id')->all())
                ->orderBy('id')
                ->get();
            $reviewers = User::query()
                ->whereIn('id', $reqs->pluck('reviewed_by_user_id')->filter()->unique()->all() ?: [0])
                ->pluck('name', 'id');
            $typeLabel = ['claim' => 'Claim', 'extend' => 'Extend cutoff', 'end' => 'End incentive', 'help' => 'Need help'];
            $requestsByIncentive = $reqs->map(function ($r) use ($reviewers, $typeLabel) {
                $type = (string) ($r->request_type ?: 'extend');
                $status = (string) $r->status;
                $outcome = match ($status) {
                    'approved' => 'Accepted',
                    'denied' => 'Rejected',
                    default => 'Pending',
                };
                $requested = $r->requested_cutoff ? $r->requested_cutoff->format('j M Y') : '';

                return [
                    'incentive_id' => (int) $r->user_incentive_id,
                    'type' => $type,
                    'type_label' => $typeLabel[$type] ?? ucfirst($type),
                    'outcome' => $outcome,
                    'outcome_key' => $status === 'approved' ? 'accepted' : ($status === 'denied' ? 'rejected' : 'pending'),
                    'requested_on' => $r->created_at ? $r->created_at->format('j M Y, g:i A') : '',
                    'reviewed_on' => $r->reviewed_at ? $r->reviewed_at->format('j M Y, g:i A') : '',
                    'reviewed_by' => $r->reviewed_by_user_id ? (string) ($reviewers[(int) $r->reviewed_by_user_id] ?? '') : '',
                    'reason' => trim((string) $r->reason),
                    'note' => trim((string) $r->review_note),
                    'requested_cutoff' => $type === 'extend' ? $requested : '',
                ];
            })->groupBy('incentive_id');
        }

        $items = [];
        $knownIds = [];
        foreach ($rows as $row) {
            $knownIds[(int) $row->id] = true;
            $events = $byIncentive->get((int) $row->id, collect());
            $paidLog = $events->where('event', 'paid')->last();
            $reason = (string) ($row->inactive_reason ?? '');

            if ($row->is_active) {
                $statusKey = $row->achieved_at ? 'achieved' : 'active';
                $status = $row->achieved_at ? 'Achieved · waiting to be claimed' : 'Active';
            } else {
                [$statusKey, $status] = match ($reason) {
                    'paid' => ['paid', 'Paid'],
                    'cutoff' => ['cutoff', 'Closed · cutoff date passed'],
                    'ended' => ['ended', 'Ended'],
                    'manual' => ['off', 'Turned off'],
                    default => ['off', 'Inactive'],
                };
            }

            $cutoffIso = self::isoDate((string) ($row->additional_condition ?? ''));
            $monthSource = $cutoffIso !== '' ? Carbon::parse($cutoffIso) : ($row->created_at ?? now());
            $amount = is_numeric($row->amount) ? (float) $row->amount : null;
            $paidAmount = null;
            if ($statusKey === 'paid') {
                $paidAmount = $paidLog && $paidLog->amount !== null ? (float) $paidLog->amount : $amount;
            }

            $items[] = [
                'id' => (int) $row->id,
                'title' => (string) $row->title,
                'amount' => $amount,
                'paid_amount' => $paidAmount,
                'cutoff' => $cutoffIso,
                'cutoff_label' => $cutoffIso !== '' ? Carbon::parse($cutoffIso)->format('j M Y') : '—',
                'status_key' => $statusKey,
                'status' => $status,
                'deleted' => false,
                'month_key' => $monthSource->format('Y-m'),
                'month_label' => $monthSource->format('F Y'),
                'created_at' => $row->created_at?->format('j M Y'),
                'updated_at' => $row->updated_at?->format('j M Y, g:i A'),
                'events' => $mapEvents($events),
                'requests' => $requestsByIncentive->get((int) $row->id, collect())->values()->all(),
                'claim' => self::latestClaim($requestsByIncentive->get((int) $row->id, collect())),
            ];
        }

        // Rows that were deleted: rebuild them from their log lines so they are not lost from the history.
        foreach ($byIncentive as $incentiveId => $list) {
            $incentiveId = (int) $incentiveId;
            if ($incentiveId <= 0 || isset($knownIds[$incentiveId]) || ! $list->contains('event', 'deleted')) {
                continue;
            }
            $last = $list->last();
            $deletedAt = $list->where('event', 'deleted')->last();
            $cutoffIso = self::isoDate((string) ($last->cutoff ?? ''));
            $monthSource = $cutoffIso !== '' ? Carbon::parse($cutoffIso) : Carbon::parse($deletedAt->created_at ?? now());
            $items[] = [
                'id' => $incentiveId,
                'title' => (string) ($last->title ?? ''),
                'amount' => $last->amount !== null ? (float) $last->amount : null,
                'paid_amount' => null,
                'cutoff' => $cutoffIso,
                'cutoff_label' => $cutoffIso !== '' ? Carbon::parse($cutoffIso)->format('j M Y') : '—',
                'status_key' => 'deleted',
                'status' => 'Deleted',
                'deleted' => true,
                'month_key' => $monthSource->format('Y-m'),
                'month_label' => $monthSource->format('F Y'),
                'created_at' => null,
                'updated_at' => null,
                'events' => $mapEvents($list),
                'requests' => [],
                'claim' => null,
            ];
        }

        $months = [];
        foreach (collect($items)->sortByDesc('id')->groupBy('month_key')->sortKeysDesc() as $key => $list) {
            $list = $list->values();
            $live = $list->where('deleted', false);
            $months[] = [
                'key' => (string) $key,
                'label' => (string) $list->first()['month_label'],
                'count' => $list->count(),
                'set_amount' => (float) $live->sum(fn ($i) => (float) ($i['amount'] ?? 0)),
                'paid_amount' => (float) $list->sum(fn ($i) => (float) ($i['paid_amount'] ?? 0)),
                'missed_amount' => (float) $list->whereIn('status_key', ['cutoff'])->sum(fn ($i) => (float) ($i['amount'] ?? 0)),
                'accepted' => (int) $list->sum(fn ($i) => collect($i['requests'] ?? [])->where('outcome_key', 'accepted')->count()),
                'rejected' => (int) $list->sum(fn ($i) => collect($i['requests'] ?? [])->where('outcome_key', 'rejected')->count()),
                'items' => $list->all(),
            ];
        }

        return [
            'months' => $months,
            'totals' => [
                'paid' => (float) collect($months)->sum('paid_amount'),
                'count' => count($items),
            ],
        ];
    }

    /**
     * Latest claim request of an incentive: Accepted / Rejected / Pending (+ how long it has waited).
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $requests
     * @return array<string, mixed>|null
     */
    private static function latestClaim($requests): ?array
    {
        $claim = collect($requests)->where('type', 'claim')->last();
        if (! $claim) {
            return null;
        }
        $waitingDays = null;
        if (($claim['outcome_key'] ?? '') === 'pending' && ! empty($claim['requested_on'])) {
            try {
                $waitingDays = (int) Carbon::parse($claim['requested_on'])->startOfDay()->diffInDays(now()->startOfDay());
            } catch (\Throwable $e) {
                $waitingDays = null;
            }
        }

        return [
            'outcome' => $claim['outcome'],
            'outcome_key' => $claim['outcome_key'],
            'on' => $claim['reviewed_on'] !== '' ? $claim['reviewed_on'] : $claim['requested_on'],
            'by' => $claim['reviewed_by'],
            'waiting_days' => $waitingDays,
        ];
    }

    private static function isoDate(string $value): string
    {
        return preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($value), $m) ? $m[1] : '';
    }
}
