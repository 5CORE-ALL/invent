<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Undo "Claim Recd" dots that were switched from received (green) to not received (red) by mistake.
 *
 * Reads the All Issues activity log (dispatch_issue_activity), which keeps the old and new value of every
 * Claim Recd click, so the claim goes back to exactly what it was, including the received date.
 * Without --apply it only lists what it would restore.
 */
class RestoreClaimReceived extends Command
{
    protected $signature = 'carrier-claims:restore-received
        {--days=3 : Look at Claim Recd clicks from the last N days}
        {--user= : Only clicks made by this user name (partial match)}
        {--issue=* : Only these issue ids}
        {--history : Use the per-revision history table instead of the click log (finds claims that lost Recd by any route)}\n        {--apply : Actually restore (default is a dry run)}';

    protected $description = 'List / restore Claim Recd dots that were turned off by mistake (from the activity log)';

    private const ISSUES = 'dispatch_issue_issues';

    private const LOG = 'dispatch_issue_activity';

    public function handle(): int
    {
        if (! Schema::hasTable(self::LOG) || ! Schema::hasColumn(self::ISSUES, 'claim_received')) {
            $this->error('Activity log or claim_received column is missing.');

            return 1;
        }

        $since = now()->subDays(max(1, (int) $this->option('days')));
        if ($this->option('history')) {
            return $this->fromHistory($since, array_filter(array_map('intval', (array) $this->option('issue'))));
        }
        $q = DB::table(self::LOG)
            ->where('action', 'list.patch.claim.received')
            ->where('created_at', '>=', $since)
            ->orderBy('id');
        if ($this->option('user')) {
            $q->where('user_name', 'like', '%'.$this->option('user').'%');
        }
        $issueFilter = array_filter(array_map('intval', (array) $this->option('issue')));
        if ($issueFilter !== []) {
            $q->whereIn('issue_id', $issueFilter);
        }

        // Per issue, the first click in the window holds the state it had before: that is what to go back to.
        $first = [];
        $latest = [];
        foreach ($q->get() as $r) {
            $id = (int) $r->issue_id;
            if ($id <= 0) {
                continue;
            }
            $first[$id] ??= $r;
            $latest[$id] = $r;
        }

        $restore = [];
        $this->line('Claim Recd clicks since '.$since->toDateTimeString().': '.count($first).' claim(s)');
        foreach ($first as $id => $firstEvent) {
            $before = $this->change($firstEvent, 'claim_received', 'old');
            $nowOn = DB::table(self::ISSUES)->where('id', $id)->value('claim_received');
            $wasOn = $this->truthy($before);
            $this->line(sprintf(
                '  #%d %s | order %s | %s | before: %s | now: %s | by %s at %s',
                $id,
                (string) $firstEvent->sku,
                (string) $firstEvent->order_number,
                (string) $firstEvent->department,
                $wasOn ? 'RECEIVED' : 'not received',
                $this->truthy($nowOn) ? 'RECEIVED' : 'not received',
                (string) $latest[$id]->user_name,
                (string) $latest[$id]->created_at
            ));
            if ($wasOn && ! $this->truthy($nowOn)) {
                $restore[$id] = $firstEvent;
            }
        }

        if ($restore === []) {
            $this->info('Nothing to restore (no claim went from received to not received in this window).');

            return 0;
        }

        $this->info(count($restore).' claim(s) were switched off and can be restored.');
        if (! $this->option('apply')) {
            $this->warn('Dry run. Re-run with --apply to restore them.');

            return 0;
        }

        $hasAt = Schema::hasColumn(self::ISSUES, 'claim_received_at');
        foreach ($restore as $id => $event) {
            $updates = ['claim_received' => true, 'updated_at' => now()];
            if ($hasAt) {
                $at = $this->change($event, 'claim_received_at', 'old') ?: $this->receivedAtFromHistory($id);
                $updates['claim_received_at'] = $at ?: now();
            }
            DB::table(self::ISSUES)->where('id', $id)->update($updates);
            $this->line("  restored #{$id}");
        }
        $this->info('Done. Reload the Carrier & Claim page.');

        return 0;
    }

    /**
     * Claims that are not received now but had Claim Recd on in an earlier saved revision.
     * Shows which revision turned it off, when and by whom (any route: click, edit form, CSV import).
     *
     * @param  list<int>  $only
     */
    private function fromHistory($since, array $only): int
    {
        $h = 'dispatch_issue_issue_histories';
        if (! Schema::hasTable($h) || ! Schema::hasColumn($h, 'claim_received')) {
            $this->error('History table has no claim_received column.');

            return 1;
        }
        $hasAt = Schema::hasColumn(self::ISSUES, 'claim_received_at');
        $histAt = Schema::hasColumn($h, 'claim_received_at');

        $off = DB::table(self::ISSUES)
            ->where(function ($q) {
                $q->whereNull('is_archived')->orWhere('is_archived', false);
            })
            ->where(function ($q) {
                $q->whereNull('claim_received')->orWhere('claim_received', false);
            })
            ->when($only !== [], fn ($q) => $q->whereIn('id', $only))
            ->pluck('id');

        $rows = [];
        foreach ($off->chunk(500) as $chunk) {
            $on = DB::table($h)
                ->whereIn('orders_on_hold_issue_id', $chunk->all())
                ->where('claim_received', true)
                ->selectRaw('orders_on_hold_issue_id AS iid, MAX(revision_no) AS rev')
                ->groupBy('orders_on_hold_issue_id')
                ->get();
            foreach ($on as $o) {
                $next = DB::table($h)
                    ->where('orders_on_hold_issue_id', $o->iid)
                    ->where('revision_no', '>', $o->rev)
                    ->orderBy('revision_no')
                    ->first();
                $when = $next->logged_at ?? $next->created_at ?? null;
                if ($when && (string) $when < $since->toDateTimeString()) {
                    continue;
                }
                $last = DB::table($h)->where('orders_on_hold_issue_id', $o->iid)->where('revision_no', $o->rev)->first();
                $rows[(int) $o->iid] = [$last, $next, $when];
            }
        }

        $this->line('Claims with Claim Recd turned off since '.$since->toDateTimeString().': '.count($rows));
        foreach ($rows as $id => [$last, $next, $when]) {
            $issue = DB::table(self::ISSUES)->where('id', $id)->first(['sku', 'order_number', 'amp_usd', 'created_at']);
            $this->line(sprintf(
                '  #%d %s | order %s | amt %s | created %s | was received (rev %d) | turned off by "%s" via %s at %s',
                $id,
                (string) ($issue->sku ?? ''),
                (string) ($issue->order_number ?? ''),
                (string) ($issue->amp_usd ?? ''),
                (string) ($issue->created_at ?? ''),
                (int) $last->revision_no,
                (string) ($next->created_by ?? '?'),
                (string) ($next->event_type ?? '?'),
                (string) ($when ?? '?')
            ));
        }
        if ($rows === []) {
            $this->info('No claim lost Claim Recd in this window.');

            return 0;
        }
        if (! $this->option('apply')) {
            $this->warn('Dry run. Re-run with --apply (optionally --issue=ID ...) to turn Claim Recd back on for these.');

            return 0;
        }
        foreach ($rows as $id => [$last]) {
            $u = ['claim_received' => true, 'updated_at' => now()];
            if ($hasAt) {
                $u['claim_received_at'] = ($histAt ? ($last->claim_received_at ?? null) : null) ?: now();
            }
            DB::table(self::ISSUES)->where('id', $id)->update($u);
            $this->line("  restored #{$id}");
        }
        $this->info('Done. Reload the Carrier & Claim page.');

        return 0;
    }
    private function change(object $event, string $col, string $side): mixed
    {
        $decoded = json_decode((string) $event->changes, true);

        return is_array($decoded) ? ($decoded[$col][$side] ?? null) : null;
    }

    private function truthy(mixed $v): bool
    {
        return $v === true || $v === 1 || $v === '1' || strtolower((string) $v) === 'true';
    }

    private function receivedAtFromHistory(int $issueId): ?string
    {
        $table = 'dispatch_issue_issue_histories';
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'claim_received_at')) {
            return null;
        }
        $at = DB::table($table)
            ->where('orders_on_hold_issue_id', $issueId)
            ->where('claim_received', true)
            ->whereNotNull('claim_received_at')
            ->orderByDesc('revision_no')
            ->value('claim_received_at');

        return $at ? (string) $at : null;
    }
}
