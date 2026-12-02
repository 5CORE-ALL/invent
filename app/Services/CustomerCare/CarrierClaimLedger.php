<?php

namespace App\Services\CustomerCare;

use App\Support\CustomerCareDepartments;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permanent record of Carrier Claims "Claim Recd" and of the incentive earned on them.
 *
 * One row per issue:
 *   pending  - somebody clicked the Recd dot; waiting for the president to approve
 *   received - approved: counts in Claims Recd and Incentive, with who claimed it and the amount
 *   rejected - the president refused the request (it can be requested again)
 *   reverted - a received claim was switched off by the president (kept as history, not counted)
 *
 * The rows are never deleted and do not depend on the issue's created date, archive flag or filters, so a claim
 * stays in the history and the incentive total does not fall back to zero when the table filters change.
 */
class CarrierClaimLedger
{
    public const TABLE = 'carrier_claim_ledger';

    public const ISSUES = 'dispatch_issue_issues';

    /** Only this account approves a Recd request and can switch a received claim off again. */
    public const PRESIDENT_EMAIL = 'president@5core.com';

    private static bool $checked = false;

    public static function isPresident(?object $user): bool
    {
        return $user !== null && strtolower(trim((string) ($user->email ?? ''))) === self::PRESIDENT_EMAIL;
    }

    /** The table is created the first time it is used (a deploy is git pull + optimize:clear). */
    public static function ensureTable(): void
    {
        if (self::$checked) {
            return;
        }
        self::$checked = true;
        if (Schema::hasTable(self::TABLE)) {
            return;
        }
        Schema::create(self::TABLE, function ($table) {
            $table->id();
            $table->unsignedBigInteger('issue_id')->unique();
            $table->string('status', 16)->default('pending')->index();
            $table->string('department', 120)->nullable();
            $table->string('sku', 191)->nullable();
            $table->string('order_number', 191)->nullable();
            $table->string('marketplace', 120)->nullable();
            $table->string('carrier', 60)->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->decimal('incentive', 12, 2)->default(0);
            $table->string('issue_created_by', 191)->nullable();
            $table->timestamp('issue_created_at')->nullable();
            $table->unsignedBigInteger('claimed_by_id')->nullable();
            $table->string('claimed_by_name', 191)->nullable();
            $table->string('claimed_by_email', 191)->nullable();
            $table->timestamp('requested_at')->nullable();
            $table->unsignedBigInteger('decided_by_id')->nullable();
            $table->string('decided_by_name', 191)->nullable();
            $table->string('decided_by_email', 191)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('received_at')->nullable()->index();
            $table->string('note', 500)->nullable();
            $table->timestamps();
        });
    }

    public static function parseAmount(mixed $raw): float
    {
        $s = preg_replace('/[^0-9.\-]/', '', trim((string) ($raw ?? ''))) ?? '';
        if ($s === '' || $s === '.' || $s === '-') {
            return 0.0;
        }
        $v = (float) $s;

        return is_finite($v) ? round($v, 2) : 0.0;
    }

    /** @return array<string, mixed> columns copied from the issue onto its ledger row */
    private static function issueSnapshot(object $issue): array
    {
        $carrier = trim((string) ($issue->issue_carrier ?? ''));

        return [
            'department' => trim((string) ($issue->department ?? '')) ?: null,
            'sku' => trim((string) ($issue->sku ?? '')) ?: null,
            'order_number' => trim((string) ($issue->order_number ?? '')) ?: null,
            'marketplace' => trim((string) ($issue->marketplace_1 ?? '')) ?: null,
            'carrier' => $carrier !== '' ? strtoupper($carrier) : null,
            'issue_created_by' => trim((string) ($issue->created_by ?? '')) ?: null,
            'issue_created_at' => $issue->created_at ?? null,
        ];
    }

    private static function receivedAmount(object $issue): float
    {
        // Same figure as the Claims Recd box: the amount actually received (Amt Rec).
        return self::parseAmount($issue->amt_rec ?? null);
    }

    /** @return array<string, mixed>|null */
    public static function find(int $issueId): ?array
    {
        self::ensureTable();
        $row = DB::table(self::TABLE)->where('issue_id', $issueId)->first();

        return $row ? (array) $row : null;
    }

    /** Somebody clicked the Recd dot: waiting for the president. */
    public static function request(object $issue, object $user): void
    {
        self::ensureTable();
        $now = now();
        DB::table(self::TABLE)->updateOrInsert(
            ['issue_id' => (int) $issue->id],
            self::issueSnapshot($issue) + [
                'status' => 'pending',
                'claimed_by_id' => $user->id ?? null,
                'claimed_by_name' => trim((string) ($user->name ?? '')) ?: null,
                'claimed_by_email' => trim((string) ($user->email ?? '')) ?: null,
                'requested_at' => $now,
                'decided_by_id' => null,
                'decided_by_name' => null,
                'decided_by_email' => null,
                'decided_at' => null,
                'received_at' => null,
                'amount' => 0,
                'incentive' => 0,
                'note' => null,
                'updated_at' => $now,
                'created_at' => $now,
            ]
        );
    }

    /** The president approved (or marked it received himself): the claim counts from now on. */
    public static function approve(object $issue, object $approver): void
    {
        self::ensureTable();
        $now = now();
        $existing = self::find((int) $issue->id);
        $amount = self::receivedAmount($issue);
        $claimedBy = $existing && ($existing['status'] ?? '') === 'pending' && ! empty($existing['claimed_by_name'])
            ? [
                'claimed_by_id' => $existing['claimed_by_id'],
                'claimed_by_name' => $existing['claimed_by_name'],
                'claimed_by_email' => $existing['claimed_by_email'],
                'requested_at' => $existing['requested_at'],
            ]
            : [
                'claimed_by_id' => $approver->id ?? null,
                'claimed_by_name' => trim((string) ($approver->name ?? '')) ?: null,
                'claimed_by_email' => trim((string) ($approver->email ?? '')) ?: null,
                'requested_at' => $now,
            ];
        DB::table(self::TABLE)->updateOrInsert(
            ['issue_id' => (int) $issue->id],
            self::issueSnapshot($issue) + $claimedBy + [
                'status' => 'received',
                'amount' => $amount,
                'incentive' => round($amount * CarrierClaimIncentive::RATE, 2),
                'decided_by_id' => $approver->id ?? null,
                'decided_by_name' => trim((string) ($approver->name ?? '')) ?: null,
                'decided_by_email' => trim((string) ($approver->email ?? '')) ?: null,
                'decided_at' => $now,
                'received_at' => $now,
                'note' => null,
                'updated_at' => $now,
                'created_at' => $existing['created_at'] ?? $now,
            ]
        );
    }

    public static function reject(int $issueId, object $by): void
    {
        self::ensureTable();
        DB::table(self::TABLE)->where('issue_id', $issueId)->where('status', 'pending')->update([
            'status' => 'rejected',
            'decided_by_id' => $by->id ?? null,
            'decided_by_name' => trim((string) ($by->name ?? '')) ?: null,
            'decided_by_email' => trim((string) ($by->email ?? '')) ?: null,
            'decided_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** A received claim switched off: it stays in the history, it just stops counting. */
    public static function revert(int $issueId, object $by): void
    {
        self::ensureTable();
        DB::table(self::TABLE)->where('issue_id', $issueId)->where('status', 'received')->update([
            'status' => 'reverted',
            'decided_by_id' => $by->id ?? null,
            'decided_by_name' => trim((string) ($by->name ?? '')) ?: null,
            'decided_by_email' => trim((string) ($by->email ?? '')) ?: null,
            'decided_at' => now(),
            'note' => 'Switched off by '.trim((string) ($by->name ?? $by->email ?? 'president')),
            'updated_at' => now(),
        ]);
    }

    /** Amt Rec was edited: keep the amount of an approved claim (and its incentive) in step. */
    public static function syncAmount(int $issueId, mixed $amtRec): void
    {
        self::ensureTable();
        $amount = self::parseAmount($amtRec);
        DB::table(self::TABLE)->where('issue_id', $issueId)->where('status', 'received')->update([
            'amount' => $amount,
            'incentive' => round($amount * CarrierClaimIncentive::RATE, 2),
            'updated_at' => now(),
        ]);
    }

    /**
     * Claims that are already received on the board (before this record existed, or set by a CSV import) get their
     * ledger row, so nothing already claimed is missing from the history. Safe to run again.
     */
    public static function backfill(): int
    {
        self::ensureTable();
        if (! Schema::hasColumn(self::ISSUES, 'claim_received')) {
            return 0;
        }
        $hasAt = Schema::hasColumn(self::ISSUES, 'claim_received_at');
        $hasAmt = Schema::hasColumn(self::ISSUES, 'amt_rec');
        $have = DB::table(self::TABLE)->pluck('issue_id')->all();
        $query = DB::table(self::ISSUES)->where('claim_received', true);
        if ($have !== []) {
            $query->whereNotIn('id', $have);
        }
        $added = 0;
        foreach ($query->get() as $issue) {
            $at = $hasAt && ! empty($issue->claim_received_at) ? $issue->claim_received_at : ($issue->updated_at ?? now());
            $amount = $hasAmt ? self::receivedAmount($issue) : 0.0;
            DB::table(self::TABLE)->insert(self::issueSnapshot($issue) + [
                'issue_id' => (int) $issue->id,
                'status' => 'received',
                'amount' => $amount,
                'incentive' => round($amount * CarrierClaimIncentive::RATE, 2),
                'claimed_by_name' => trim((string) ($issue->created_by ?? '')) ?: null,
                'requested_at' => $at,
                'decided_by_name' => 'Before approval was required',
                'decided_at' => $at,
                'received_at' => $at,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $added++;
        }

        return $added;
    }

    /** @return array<int, array<string, mixed>> pending requests by issue id */
    public static function pendingByIssue(): array
    {
        self::ensureTable();
        $out = [];
        foreach (DB::table(self::TABLE)->where('status', 'pending')->get() as $r) {
            $out[(int) $r->issue_id] = (array) $r;
        }

        return $out;
    }

    /**
     * History of received claims and the incentive, between two dates (by the day the claim was received).
     *
     * @return array{entries: list<array<string, mixed>>, pending: list<array<string, mixed>>, totals: array<string, mixed>}
     */
    public static function report(string $department, ?string $from, ?string $to, ?string $carrier): array
    {
        self::backfill();

        $base = function () use ($department, $carrier) {
            $q = DB::table(self::TABLE);
            CustomerCareDepartments::applyWhereDepartmentMatches($q, 'department', $department);
            if ($carrier !== null && $carrier !== '') {
                if ($carrier === '__empty__') {
                    $q->where(function ($w) {
                        $w->whereNull('carrier')->orWhere('carrier', '');
                    });
                } else {
                    $q->where('carrier', strtoupper($carrier));
                }
            }

            return $q;
        };

        $entriesQ = $base()->where('status', 'received');
        $tz = config('app.timezone');
        if ($from) {
            $entriesQ->where('received_at', '>=', Carbon::parse($from, $tz)->startOfDay()->toDateTimeString());
        }
        if ($to) {
            $entriesQ->where('received_at', '<=', Carbon::parse($to, $tz)->endOfDay()->toDateTimeString());
        }
        $rows = $entriesQ->orderByDesc('received_at')->orderByDesc('id')->limit(5000)->get();

        $entries = [];
        $byUser = [];
        $count = 0;
        $amount = 0.0;
        $incentive = 0.0;
        foreach ($rows as $r) {
            $count++;
            $amount += (float) $r->amount;
            $incentive += (float) $r->incentive;
            $who = trim((string) ($r->claimed_by_name ?: $r->claimed_by_email ?: 'Unknown'));
            $byUser[$who] ??= ['name' => $who, 'count' => 0, 'amount' => 0.0, 'incentive' => 0.0];
            $byUser[$who]['count']++;
            $byUser[$who]['amount'] += (float) $r->amount;
            $byUser[$who]['incentive'] += (float) $r->incentive;
            $entries[] = self::present($r);
        }
        usort($byUser, static fn ($a, $b) => $b['incentive'] <=> $a['incentive']);
        foreach ($byUser as &$u) {
            $u['amount'] = round($u['amount'], 2);
            $u['incentive'] = round($u['incentive'], 2);
        }
        unset($u);

        $pending = [];
        foreach ($base()->where('status', 'pending')->orderBy('requested_at')->get() as $r) {
            $pending[] = self::present($r);
        }

        return [
            'entries' => $entries,
            'pending' => $pending,
            'totals' => [
                'count' => $count,
                'amount' => round($amount, 2),
                'incentive' => round($incentive, 2),
                'by_user' => array_values($byUser),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function present(object $r): array
    {
        $fmt = static function ($v): ?string {
            if (empty($v)) {
                return null;
            }
            try {
                return Carbon::parse($v)->format('d-m-Y H:i');
            } catch (\Throwable) {
                return null;
            }
        };

        return [
            'issue_id' => (int) $r->issue_id,
            'status' => (string) $r->status,
            'sku' => $r->sku,
            'order_number' => $r->order_number,
            'marketplace' => $r->marketplace,
            'carrier' => $r->carrier,
            'amount' => (float) $r->amount,
            'incentive' => (float) $r->incentive,
            'claimed_by' => $r->claimed_by_name ?: $r->claimed_by_email,
            'approved_by' => $r->decided_by_name ?: $r->decided_by_email,
            'issue_created_by' => $r->issue_created_by,
            'requested_at' => $fmt($r->requested_at),
            'received_at' => $fmt($r->received_at),
            'received_ymd' => $r->received_at
                ? Carbon::parse($r->received_at)->toDateString()
                : null,
            'note' => $r->note,
        ];
    }
}
