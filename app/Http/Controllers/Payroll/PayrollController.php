<?php

namespace App\Http\Controllers\Payroll;

use App\Http\Controllers\Controller;
use App\Models\PayrollArrear;
use App\Models\PayrollEmployeeSalary;
use App\Models\PayrollMonth;
use App\Models\PayrollPaymentDeduction;
use App\Models\PayrollPayslip;
use App\Models\PayrollPreviousRecord;
use App\Models\PayrollSalaryComponent;
use App\Models\PayrollSettlement;
use App\Models\User;
use App\Services\PayrollFxRateService;
use App\Services\PayrollService;
use App\Support\SuperAdminAccess;
use App\Support\UserAccountStatus;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayrollController extends Controller
{
    public function __construct(
        protected PayrollService $payroll,
        protected PayrollFxRateService $fxRates
    ) {}

    protected function authorizeManage(): void
    {
        abort_unless(Gate::allows('payroll.manage'), 403, 'You do not have permission to manage payroll.');
    }

    protected function authorizeSheetAdmin(): void
    {
        $user = auth()->user();

        $allowed = SuperAdminAccess::is($user)
            || Gate::allows('payroll.sheet-admin')
            || Gate::allows('payroll.manage');

        abort_unless($allowed, 403, 'You do not have permission to use this function.');
    }

    /** Directors are omitted from the bank payout sheet download. */
    protected function isDirectorForPayoutSheet(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (strtolower((string) ($user->org_level ?? '')) === 'director') {
            return true;
        }

        $email = strtolower(trim((string) ($user->email ?? '')));
        $excludeEmails = array_map('strtolower', config('payroll.payout_sheet_exclude_emails', []));
        if ($email !== '' && in_array($email, $excludeEmails, true)) {
            return true;
        }

        $name = strtolower(trim((string) ($user->name ?? '')));
        $excludeNames = array_map('strtolower', config('payroll.payout_sheet_exclude_names', []));
        if ($name !== '' && in_array($name, $excludeNames, true)) {
            return true;
        }

        $first = explode(' ', $name)[0] ?? '';

        return $first !== '' && in_array($first, $excludeNames, true);
    }

    protected function ensureUnlocked(?PayrollMonth $month): void
    {
        if ($month && $month->is_locked) {
            abort(422, 'Payroll month is locked. Unlock it to make changes.');
        }
    }

    protected function arrearMonthLabel(PayrollArrear $arrear): string
    {
        if ($arrear->period_from) {
            $from = $arrear->period_from->format('F Y');
            if ($arrear->period_to && ! $arrear->period_from->isSameMonth($arrear->period_to)) {
                return $from.' – '.$arrear->period_to->format('F Y');
            }

            return $from;
        }

        return $arrear->payrollMonth?->month_label ?? '—';
    }

    public function index(): View
    {
        $canManage = Gate::allows('payroll.manage');
        $months = PayrollMonth::orderByDesc('id')->get();

        $defaultLabel = $this->payroll->defaultMonthLabel();
        $activeMonth = $months->firstWhere('month_label', $defaultLabel) ?? $months->first();
        $users = User::query()
            ->where('is_active', true)
            ->where('show_in_salary', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('payroll.index', [
            'canManage' => $canManage,
            'months' => $months,
            'activeMonth' => $activeMonth,
            'users' => $users,
            'payslipFormats' => config('payroll.payslip_formats', []),
            'monthStatuses' => config('payroll.month_statuses', []),
            'defaultMonthLabel' => $this->payroll->defaultMonthLabel(),
        ]);
    }

    public function monthData(PayrollMonth $payrollMonth): JsonResponse
    {
        if (! $payrollMonth->is_locked) {
            $this->payroll->removeIneligibleEmployees($payrollMonth);
            $this->payroll->ensureSheetPopulated($payrollMonth);
            $this->payroll->syncCarryForwardSalaries($payrollMonth);
            $this->payroll->syncBankDetails($payrollMonth);
            $this->payroll->refreshLiveHours($payrollMonth);
            // Penalty hours can change any time (Penalty window), so keep the open month's amounts current.
            $this->payroll->recalculateMonth($payrollMonth);
        }

        // Always drop zero-hour rows (including locked months / inactive leavers).
        $this->payroll->removeEmployeesWithoutHours($payrollMonth);

        // Pull Current INR Rate (USD + CNY) once for this month sheet (1st-of-month).
        $payrollMonth = $this->fxRates->ensureRatesForMonth($payrollMonth);

        $payrollMonth->loadCount([
            'employeeSalaries',
            'salaryComponents',
            'paymentDeductions',
            'payslips',
        ]);

        $salaryRows = PayrollEmployeeSalary::with('user')
            ->where('payroll_month_id', $payrollMonth->id)
            ->orderBy('id')
            ->get();

        $newLoggerByUser = $this->payroll->loggerSplitHoursByUser(
            $payrollMonth,
            $salaryRows->pluck('user')->filter()
        );

        $employees = $salaryRows->map(fn ($r) => $this->employeeRowPayload($r, $newLoggerByUser));

        $salaryByUser = PayrollEmployeeSalary::where('payroll_month_id', $payrollMonth->id)
            ->get()
            ->keyBy('user_id');

        return response()->json([
            'month' => $payrollMonth,
            'employees' => $employees,
            'components' => PayrollSalaryComponent::with('user')->where('payroll_month_id', $payrollMonth->id)->get(),
            'payments' => PayrollPaymentDeduction::with('user')->where('payroll_month_id', $payrollMonth->id)->get(),
            'payslips' => PayrollPayslip::with('user')
                ->where('payroll_month_id', $payrollMonth->id)
                ->orderBy('id')
                ->get()
                ->map(function (PayrollPayslip $p) use ($salaryByUser) {
                    $row = $salaryByUser->get($p->user_id);

                    return [
                        'id' => $p->id,
                        'user_id' => $p->user_id,
                        'format' => $p->format,
                        'released_at' => $p->released_at,
                        'user' => $p->user,
                        'net' => $row ? (float) $row->net_amount : (float) ($p->data['net'] ?? 0),
                        'amount_lm' => $row ? (float) $row->gross_amount : null,
                        'hours_worked' => $row ? (float) $row->hours_worked : null,
                    ];
                }),
            'arrears' => PayrollArrear::with(['user', 'payrollMonth'])
                ->where('payroll_month_id', $payrollMonth->id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (PayrollArrear $a) => [
                    'id' => $a->id,
                    'user_id' => $a->user_id,
                    'amount' => $a->amount,
                    'adjustment_type' => $a->adjustment_type ?? 'add',
                    'signed_amount' => $a->signedAmount(),
                    'description' => $a->description,
                    'status' => $a->status,
                    'applied_at' => $a->applied_at,
                    'period_from' => $a->period_from?->format('Y-m-d'),
                    'period_to' => $a->period_to?->format('Y-m-d'),
                    'month_label' => $a->payrollMonth?->month_label,
                    'arrear_for' => $this->arrearMonthLabel($a),
                    'user' => $a->user,
                    'payroll_month' => $a->payrollMonth,
                ]),
        ]);
    }

    /** Public URL of a user's profile image, or null when they have none (UI falls back to initials). */
    protected function incrementAvatarUrl(?User $user): ?string
    {
        $avatar = trim((string) ($user?->avatar ?? ''));
        if ($avatar === '') {
            return null;
        }

        if (str_starts_with($avatar, 'http://') || str_starts_with($avatar, 'https://') || str_starts_with($avatar, '/')) {
            return $avatar;
        }

        return asset('storage/'.$avatar);
    }

    /**
     * Shared by the Increment tab and its Excel export: every payroll month (newest first)
     * with the full employee list shown on the Salary tab for that month. Employees with no
     * increment carry 0. Unlocked months also list active salary users who have no sheet row
     * yet (row_id null) so an increment can be added for them.
     *
     * @return array{months: \Illuminate\Support\Collection, salary_users: \Illuminate\Support\Collection}
     */
    protected function incrementMonths(?int $onlyMonthId = null): array
    {
        // Oldest first: a month's base salary is the previous month's (PP + Increment), so the
        // chain has to be walked in order even when only one month is requested.
        $allMonths = PayrollMonth::orderBy('period_start')->orderBy('id')->get();

        $salaryRows = PayrollEmployeeSalary::with('user')
            ->whereIn('payroll_month_id', $allMonths->pluck('id'))
            ->get()
            ->filter(fn ($r) => $r->user?->name)
            ->groupBy('payroll_month_id');

        // Everyone who appears on the Salary tab (active + shown in salary).
        $salaryUsers = User::query()
            ->where('is_active', true)
            ->where('show_in_salary', true)
            ->with('userSalary')
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'user_id' => $u->id,
                'name' => $u->name,
                'region' => $u->salaryRegion(),
                'avatar_url' => $this->incrementAvatarUrl($u),
                // Stored salary (PP + Incr) used when the month has no sheet row for this user yet.
                'current_salary' => $u->userSalary
                    ? round((float) $u->userSalary->salary_pp + (float) $u->userSalary->increment, 2)
                    : null,
            ])
            ->values();

        // user_id => salary (PP + Incr) the user ended the previous month on.
        $carry = [];

        $monthsByLabel = $allMonths->keyBy('month_label');

        // Target (future) salary the company set for each employee (floating Salary icon).
        $targetSalaries = \App\Models\SalaryProjection::query()
            ->pluck('future_salary', 'user_id')
            ->map(fn ($v) => $v === null ? null : round((float) $v, 2));

        $months = $allMonths->map(function (PayrollMonth $m) use ($salaryRows, $salaryUsers, $monthsByLabel, $targetSalaries, &$carry) {
            $employees = $salaryRows->get($m->id, collect())
                ->map(function ($r) use ($m, $carry) {
                    // Same carry-forward the Salary tab applies: base pay = previous month's
                    // (PP + Incr) unless the PP was manually overridden or the month is locked.
                    $base = (float) $r->salary_pp;
                    if (! $m->is_locked && ! $r->salary_pp_overridden && isset($carry[$r->user_id])) {
                        $base = $carry[$r->user_id];
                    }

                    return [
                        'row_id' => $r->id,
                        'user_id' => $r->user_id,
                        'name' => $r->user->name,
                        'region' => $r->user->salaryRegion(),
                        'avatar_url' => $this->incrementAvatarUrl($r->user),
                        'increment' => round((float) $r->increment, 2),
                        // Salary of this month = Salary PP + Incr (same as the Salary page / My Salary window).
                        'current_salary' => round($base + (float) $r->increment, 2),
                    ];
                })
                ->keyBy('user_id');

            if (! $m->is_locked) {
                foreach ($salaryUsers as $u) {
                    if (! $employees->has($u['user_id'])) {
                        $employees->put($u['user_id'], [
                            'row_id' => null,
                            'user_id' => $u['user_id'],
                            'name' => $u['name'],
                            'region' => $u['region'],
                            'avatar_url' => $u['avatar_url'],
                            'increment' => 0.0,
                            // No sheet row yet: start from last month's total, else the stored salary.
                            'current_salary' => isset($carry[$u['user_id']])
                                ? round($carry[$u['user_id']], 2)
                                : $u['current_salary'],
                        ]);
                    }
                }
            }

            $carry = $employees
                ->filter(fn ($e) => $e['current_salary'] !== null)
                ->map(fn ($e) => (float) $e['current_salary'])
                ->all();

            // The Increment column of month M is the raise that takes effect NEXT month, i.e. what
            // is stored on month M+1's sheet (e.g. December filter shows January's increment).
            $nextSheet = $this->nextSheetFor($m, $monthsByLabel);
            $nextRows = $nextSheet ? $salaryRows->get($nextSheet->id, collect())->keyBy('user_id') : collect();
            $employees = $employees->map(function ($e) use ($nextRows, $targetSalaries) {
                $e['target_salary'] = $targetSalaries->get($e['user_id']);
                $nextRow = $nextRows->get($e['user_id']);
                $e['row_id'] = $nextRow?->id;
                $e['increment'] = $nextRow ? round((float) $nextRow->increment, 2) : 0.0;

                return $e;
            });

            $employees = $employees
                ->sortBy(fn ($e) => mb_strtolower($e['name']))
                ->values();

            $totals = [];
            $count = 0;
            foreach ($employees as $e) {
                if ($e['increment'] != 0) {
                    $totals[$e['region']] = ($totals[$e['region']] ?? 0) + $e['increment'];
                    $count++;
                }
            }

            return [
                'month_id' => $m->id,
                'month_label' => $m->month_label,
                // Edits land on the next month's sheet, so its lock decides whether they are allowed.
                'is_locked' => (bool) ($nextSheet ? $nextSheet->is_locked : false),
                'next_month_label' => $this->nextMonthLabel($m),
                'users' => $employees,
                'employees' => $employees,
                'increment_count' => $count,
                'totals' => $totals,
            ];
        })
            ->reverse() // newest first
            ->when($onlyMonthId, fn ($c) => $c->filter(fn ($m) => $m['month_id'] === (int) $onlyMonthId))
            ->values();

        return ['months' => $months, 'salary_users' => $salaryUsers];
    }

    /**
     * Increment tab data. Totals are kept per currency region (india / china / usa)
     * because they are not interchangeable.
     */
    public function incrementsList(): JsonResponse
    {
        if (Gate::allows('payroll.manage')) {
            try {
                $this->autofillIncrementsFromPreviousMonth();
            } catch (\Throwable $e) {
                \Log::warning('Payroll increment autofill failed', ['error' => $e->getMessage()]);
            }
        }

        ['months' => $months, 'salary_users' => $salaryUsers] = $this->incrementMonths();

        $defaultLabel = $this->payroll->defaultMonthLabel();
        $defaultMonth = $months->firstWhere('month_label', $defaultLabel) ?? $months->first();

        $grandTotals = [];
        $grandCount = 0;
        foreach ($months as $m) {
            $grandCount += $m['increment_count'];
            foreach ($m['totals'] as $region => $amount) {
                $grandTotals[$region] = ($grandTotals[$region] ?? 0) + $amount;
            }
        }

        return response()->json([
            'months' => $months->map(fn ($m) => array_merge($m, ['totals' => (object) $m['totals']]))->values(),
            'salary_users' => $salaryUsers,
            'default_month_id' => $defaultMonth['month_id'] ?? null,
            'grand_totals' => (object) $grandTotals,
            'grand_count' => $grandCount,
        ]);
    }

    /** "December 2026" -> "January 2027". */
    protected function nextMonthLabel(PayrollMonth $month): ?string
    {
        try {
            return Carbon::parse('first day of '.$month->month_label)->addMonth()->format('F Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /** The sheet (month) that follows $month, from a label-keyed collection; null when it doesn't exist yet. */
    protected function nextSheetFor(PayrollMonth $month, $monthsByLabel): ?PayrollMonth
    {
        $label = $this->nextMonthLabel($month);

        return $label ? $monthsByLabel->get($label) : null;
    }

    /**
     * The sheet an Increment-tab entry for $month is saved on: the following month.
     * Created (as a draft, like Payroll → Add Month) when it doesn't exist and $create is true.
     */
    protected function incrementTargetSheet(PayrollMonth $month, bool $create): ?PayrollMonth
    {
        $label = $this->nextMonthLabel($month);
        if (! $label) {
            return null;
        }

        $sheet = PayrollMonth::where('month_label', $label)->first();
        if ($sheet || ! $create) {
            return $sheet;
        }

        [$start, $end] = $this->payroll->periodDatesFromLabel($label);

        return PayrollMonth::create([
            'month_label' => $label,
            'period_start' => $start,
            'period_end' => $end,
            'status' => 'draft',
            'payslip_format' => $month->payslip_format ?: 'standard',
            'created_by' => auth()->id(),
        ]);
    }

    /**
     * Autofill: every open month up to next calendar month inherits the previous month's
     * increment for employees who have none yet. Walks oldest -> newest so the amount rolls
     * forward. Skips locked months and any employee whose increment was already set/cleared
     * by hand (edited_at is stamped), so a deliberate 0 is never refilled.
     */
    protected function autofillIncrementsFromPreviousMonth(): void
    {
        $limit = now()->addMonth()->endOfMonth()->toDateString();
        $months = PayrollMonth::orderBy('period_start')->orderBy('id')->get();
        $editor = 'Auto (previous month)';

        // The newest month has no following sheet yet (e.g. December -> January). Create it
        // (draft, within the limit) when the newest month carries increments, so they can roll over.
        $newest = $months->last();
        if ($newest && $this->nextSheetFor($newest, $months->keyBy('month_label')) === null) {
            $nextLabel = $this->nextMonthLabel($newest);
            [$nextStart] = $nextLabel ? $this->payroll->periodDatesFromLabel($nextLabel) : [null];
            $hasIncrements = PayrollEmployeeSalary::where('payroll_month_id', $newest->id)
                ->where('increment', '!=', 0)
                ->exists();

            if ($nextStart && $nextStart <= $limit && $hasIncrements) {
                $created = $this->incrementTargetSheet($newest, true);
                if ($created) {
                    $months->push($created);
                }
            }
        }

        foreach ($months as $i => $month) {
            if ($i === 0 || $month->is_locked) {
                continue;
            }
            if ($month->period_start && $month->period_start->toDateString() > $limit) {
                continue;
            }

            $previous = $months[$i - 1];

            $sources = PayrollEmployeeSalary::where('payroll_month_id', $previous->id)
                ->where('increment', '!=', 0)
                ->whereHas('user', fn ($q) => $q->where('is_active', true)->where('show_in_salary', true))
                ->get();
            if ($sources->isEmpty()) {
                continue;
            }

            $existing = PayrollEmployeeSalary::where('payroll_month_id', $month->id)
                ->get()
                ->keyBy('user_id');

            $filled = 0;
            foreach ($sources as $src) {
                $current = $existing->get($src->user_id);
                if ($current && ((float) $current->increment !== 0.0 || $current->edited_at !== null)) {
                    continue;
                }

                if ($this->applyIncrement($month, (int) $src->user_id, (float) $src->increment, $editor)) {
                    $filled++;
                }
            }

            if ($filled > 0) {
                $this->payroll->recalculateMonth($month);
                $this->propagateCarryForward($month);
            }
        }
    }

    /**
     * An increment raises every later month's base pay (PP = previous PP + Incr). Push the
     * new total into the following open months so their stored Salary PP stays current.
     */
    protected function propagateCarryForward(PayrollMonth $month): void
    {
        $later = PayrollMonth::query()
            ->when(
                $month->period_start,
                fn ($q) => $q->where('period_start', '>', $month->period_start),
                fn ($q) => $q->where('id', '>', $month->id)
            )
            ->where('is_locked', false)
            ->orderBy('period_start')
            ->orderBy('id')
            ->get();

        foreach ($later as $next) {
            $this->payroll->syncCarryForwardSalaries($next);
        }
    }

    /**
     * Set a user's increment on a month's sheet WITHOUT recalculating the month (callers
     * recalculate once). Creates the row when missing: a normal row when hours are already
     * recorded, otherwise a 0-hour row that picks up hours (and counts the increment in
     * salary) as soon as they start being recorded.
     *
     * @return PayrollEmployeeSalary|null null when nothing was stored (e.g. 0 and no row)
     */
    protected function applyIncrement(PayrollMonth $month, int $userId, float $amount, ?string $editor): ?PayrollEmployeeSalary
    {
        $find = fn () => PayrollEmployeeSalary::where('payroll_month_id', $month->id)
            ->where('user_id', $userId)
            ->first();

        $row = $find();

        if (! $row) {
            // Nothing to clear when the user has no row and the amount is 0.
            if ($amount === 0.0) {
                return null;
            }

            $this->payroll->syncEmployeesFromUsers($month, [$userId]);
            $row = $find();
        }

        if (! $row) {
            $user = User::withTrashed()->find($userId);
            $row = $user ? $this->payroll->createZeroHourRow($month, $user) : null;
        }

        if (! $row) {
            return null;
        }

        $row->update([
            'increment' => $amount,
            'edited_by' => $editor,
            'edited_at' => now(),
        ]);

        return $row;
    }

    /**
     * Set (add / replace / clear) a user's increment for a payroll month.
     */
    public function storeIncrement(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'payroll_month_id' => 'required|integer|exists:payroll_months,id',
            'user_id' => 'required|integer|exists:users,id',
            'increment' => 'required|numeric|min:0',
        ]);

        $month = PayrollMonth::findOrFail($validated['payroll_month_id']);
        $amount = (float) $validated['increment'];

        // The increment shown for a month is saved on the following month's sheet.
        $month = $this->incrementTargetSheet($month, $amount !== 0.0);
        if (! $month) {
            return response()->json(['success' => true]);
        }
        $this->ensureUnlocked($month);

        $row = $this->applyIncrement($month, (int) $validated['user_id'], $amount, $request->user()?->name);

        if (! $row) {
            if ($amount === 0.0) {
                return response()->json(['success' => true]);
            }

            return response()->json([
                'success' => false,
                'message' => 'Could not add this employee to the payroll month.',
            ], 422);
        }

        $this->payroll->recalculateMonth($month);
        $this->propagateCarryForward($month);

        return response()->json([
            'success' => true,
            'row' => $this->employeeRowPayload($row->fresh()->load('user')),
        ]);
    }

    /**
     * Bulk edit: give the same increment amount to every selected employee for one month.
     */
    public function bulkSetIncrements(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'payroll_month_id' => 'required|integer|exists:payroll_months,id',
            'user_ids' => 'required|array|min:1',
            'user_ids.*' => 'integer|exists:users,id',
            'increment' => 'required|numeric|min:0',
        ]);

        $month = PayrollMonth::findOrFail($validated['payroll_month_id']);

        $amount = (float) $validated['increment'];

        // The increment shown for a month is saved on the following month's sheet.
        $displayLabel = $month->month_label;
        $month = $this->incrementTargetSheet($month, $amount !== 0.0);
        if (! $month) {
            return response()->json([
                'success' => true,
                'message' => "Increment cleared for {$displayLabel}.",
                'updated' => 0,
                'failed' => 0,
            ]);
        }
        $this->ensureUnlocked($month);

        $editor = $request->user()?->name;
        $updated = 0;
        $failed = 0;

        foreach (array_unique($validated['user_ids']) as $userId) {
            $row = $this->applyIncrement($month, (int) $userId, $amount, $editor);
            if ($row) {
                $updated++;
            } elseif ($amount !== 0.0) {
                $failed++;
            }
        }

        if ($updated > 0) {
            $this->payroll->recalculateMonth($month);
            $this->propagateCarryForward($month);
        }

        $message = "Increment saved for {$updated} employee(s) in {$displayLabel}.";
        if ($failed > 0) {
            $message .= " {$failed} could not be added.";
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'updated' => $updated,
            'failed' => $failed,
        ]);
    }

    /**
     * Bulk: copy the increments of one month to another (e.g. "same increment for next
     * month"). user_ids limits it to chosen employees (an empty list copies nobody); omit it
     * entirely to copy everyone who has an increment in the source month. Existing target increments are kept unless overwrite=1.
     */
    public function copyIncrements(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'from_month_id' => 'required|integer|exists:payroll_months,id',
            'to_month_id' => 'required|integer|exists:payroll_months,id|different:from_month_id',
            'user_ids' => 'nullable|array',
            'user_ids.*' => 'integer',
            'overwrite' => 'nullable|boolean',
        ]);

        $from = PayrollMonth::findOrFail($validated['from_month_id']);
        $toDisplay = PayrollMonth::findOrFail($validated['to_month_id']);

        // Increments shown for a month live on the following month's sheet (source and target).
        $from = $this->incrementTargetSheet($from, false);
        $to = $this->incrementTargetSheet($toDisplay, true);
        if (! $from) {
            return response()->json([
                'success' => true,
                'message' => "0 increment(s) copied to {$toDisplay->month_label}.",
                'copied' => 0,
                'skipped' => 0,
                'failed' => 0,
            ]);
        }
        $this->ensureUnlocked($to);

        $overwrite = (bool) ($validated['overwrite'] ?? false);

        $sources = PayrollEmployeeSalary::where('payroll_month_id', $from->id)
            ->where('increment', '!=', 0)
            // When user_ids is sent, ONLY those employees are copied (an empty list copies nobody).
            ->when(array_key_exists('user_ids', $validated), fn ($q) => $q->whereIn('user_id', $validated['user_ids'] ?? []))
            ->get();

        $existing = PayrollEmployeeSalary::where('payroll_month_id', $to->id)
            ->get()
            ->keyBy('user_id');

        $editor = $request->user()?->name;
        $copied = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($sources as $src) {
            $current = $existing->get($src->user_id);
            if (! $overwrite && $current && (float) $current->increment !== 0.0) {
                $skipped++;

                continue;
            }

            $row = $this->applyIncrement($to, (int) $src->user_id, (float) $src->increment, $editor);
            $row ? $copied++ : $failed++;
        }

        if ($copied > 0) {
            $this->payroll->recalculateMonth($to);
            $this->propagateCarryForward($to);
        }

        $message = "{$copied} increment(s) copied to {$toDisplay->month_label}.";
        if ($skipped > 0) {
            $message .= " {$skipped} skipped (already had an increment).";
        }
        if ($failed > 0) {
            $message .= " {$failed} could not be added.";
        }

        return response()->json([
            'success' => true,
            'message' => $message,
            'copied' => $copied,
            'skipped' => $skipped,
            'failed' => $failed,
        ]);
    }

    public function storeMonth(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'month_label' => 'required|string|max:32|unique:payroll_months,month_label',
            'notes' => 'nullable|string|max:2000',
            'payslip_format' => 'nullable|string|in:standard,detailed,compact',
        ]);

        [$start, $end] = $this->payroll->periodDatesFromLabel($validated['month_label']);

        $month = PayrollMonth::create([
            'month_label' => $validated['month_label'],
            'period_start' => $start,
            'period_end' => $end,
            'status' => 'draft',
            'payslip_format' => $validated['payslip_format'] ?? 'standard',
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        $synced = $this->payroll->syncEmployeesFromUsers($month);
        // Back-fill inactive staff who still have recorded hours for this month.
        $synced += $this->payroll->ensureSheetPopulated($month);
        $this->payroll->removeEmployeesWithoutHours($month);
        $this->payroll->recalculateMonth($month);

        return response()->json([
            'success' => true,
            'message' => "Payroll month created. {$synced} employee(s) added.",
            'month' => $month->fresh(),
        ]);
    }

    public function syncEmployees(Request $request, PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeSheetAdmin();
        $this->ensureUnlocked($payrollMonth);

        // Only refresh login hours — leave salary and other fields as-is.
        // From September 2026 those hours come from the new attendance system.
        $this->payroll->ensureSheetPopulated($payrollMonth);
        $stats = $this->payroll->refreshLiveHours($payrollMonth, freshFromApi: true);
        $this->payroll->removeEmployeesWithoutHours($payrollMonth);

        return response()->json([
            'success' => true,
            'message' => $this->syncHoursMessage($stats, $payrollMonth->month_label),
            'stats' => $stats,
        ]);
    }

    public function syncFinalHours(Request $request, PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeSheetAdmin();
        $this->ensureUnlocked($payrollMonth);

        $stats = $this->payroll->syncFinalHoursToHoursLm(
            $payrollMonth,
            $request->user()?->name ?: 'Final Hour sync'
        );

        $updated = (int) ($stats['updated'] ?? 0);
        $unchanged = (int) ($stats['unchanged'] ?? 0);
        $skipped = (int) ($stats['skipped_no_data'] ?? 0);
        $parts = ["{$updated} employee Hours LM row(s) updated from Final Hour."];
        if ($unchanged > 0) {
            $parts[] = "{$unchanged} already matched.";
        }
        if ($skipped > 0) {
            $parts[] = "{$skipped} had no Final Hour data.";
        }

        return response()->json([
            'success' => true,
            'message' => implode(' ', $parts),
            'stats' => $stats,
        ]);
    }

    /** @param  array<string, int|bool|string>  $stats */
    protected function syncHoursMessage(array $stats, string $monthLabel): string
    {
        if (! empty($stats['locked'])) {
            return 'Payroll month is locked. Unlock it to sync hours.';
        }

        if (($stats['teamlogger_users'] ?? 0) === 0) {
            if (($stats['hours_source'] ?? '') === 'both') {
                return "No TeamLogger or new attendance hours found for {$monthLabel}.";
            }

            return "No TeamLogger data returned for {$monthLabel}. Check TEAM_LOGGER_API_TOKEN and try again.";
        }

        $updated = (int) ($stats['updated'] ?? 0);
        $unchanged = (int) ($stats['unchanged'] ?? 0);
        $skippedOverride = (int) ($stats['skipped_overridden'] ?? 0);
        $skippedNoData = (int) ($stats['skipped_no_data'] ?? 0);
        $fromBoth = ($stats['hours_source'] ?? '') === 'both';
        $source = $fromBoth ? 'the larger of TeamLogger and the new attendance system' : 'TeamLogger';

        if ($updated === 0 && $unchanged === 0 && $skippedNoData > 0 && ! $fromBoth) {
            return "TeamLogger has {$stats['teamlogger_users']} user(s) for {$monthLabel}, but none matched payroll employees. Check email mapping.";
        }

        $parts = ["{$updated} employee hour row(s) updated from {$source}."];
        if ($unchanged > 0) {
            $parts[] = "{$unchanged} already up to date.";
        }
        if ($skippedOverride > 0) {
            $parts[] = "{$skippedOverride} skipped (manually edited — use Sync Hours to overwrite).";
        }
        if ($skippedNoData > 0) {
            $parts[] = $fromBoth
                ? "{$skippedNoData} had no TeamLogger or new attendance match."
                : "{$skippedNoData} had no TeamLogger match.";
        }

        return implode(' ', $parts);
    }

    public function updateEmployeeSalary(Request $request, PayrollEmployeeSalary $payrollEmployeeSalary): JsonResponse
    {
        $this->authorizeManage();
        $month = $payrollEmployeeSalary->payrollMonth;
        $this->ensureUnlocked($month);

        $validated = $request->validate([
            'salary_pp' => 'nullable|numeric|min:0',
            'increment' => 'nullable|numeric|min:0',
            'other' => 'nullable|numeric|min:0',
            'adv_inc_other' => 'nullable|numeric|min:0',
            'incentive' => 'nullable|numeric|min:0',
            'deduction' => 'nullable|numeric|min:0',
            'deduction_reason' => 'nullable|string|max:500',
            'hours_worked' => 'nullable|numeric|min:0',
            'bank_1' => 'nullable|string|max:255',
            'bank_2' => 'nullable|string|max:255',
            'upi_id' => 'nullable|string|max:255',
            'is_new_hire' => 'nullable|boolean',
            'account_status' => 'nullable|string|in:active,inactive,deleted,na',
            'salary_region' => 'nullable|string|in:india,china,usa',
        ]);

        $accountStatus = $validated['account_status'] ?? null;
        unset($validated['account_status']);

        $salaryRegion = $validated['salary_region'] ?? null;
        unset($validated['salary_region']);

        // Empty numeric inputs come through as null; treat a blank as 0 so the
        // sheet never stores nulls and recalculation has real numbers to work with.
        foreach (['salary_pp', 'increment', 'other', 'adv_inc_other', 'incentive', 'deduction', 'hours_worked'] as $numericField) {
            if (array_key_exists($numericField, $validated)) {
                $validated[$numericField] = $validated[$numericField] ?? 0;
            }
        }

        // A deduction must always say why it was taken; clearing it clears the note too.
        if (array_key_exists('deduction', $validated) || array_key_exists('deduction_reason', $validated)) {
            $deductionAmount = array_key_exists('deduction', $validated)
                ? (float) $validated['deduction']
                : (float) $payrollEmployeeSalary->deduction;
            $reason = trim((string) (array_key_exists('deduction_reason', $validated)
                ? $validated['deduction_reason']
                : $payrollEmployeeSalary->deduction_reason));

            if ($deductionAmount > 0 && $reason === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Please enter the reason for the deduction.',
                    'errors' => ['deduction_reason' => ['Reason is required when a deduction is entered.']],
                ], 422);
            }

            $validated['deduction_reason'] = $deductionAmount > 0 ? $reason : null;
        }

        // A manually edited Salary PP is locked in: flag it so the month-over-month
        // carry-forward stops overwriting it and the edited value always shows.
        if (array_key_exists('salary_pp', $validated)) {
            $validated['salary_pp_overridden'] = true;
        }

        // A manually edited Hours value is locked in too: flag it so the live
        // TeamLogger refresh stops overwriting it and the edited value persists.
        // Only an actual change counts as an edit.
        if (array_key_exists('hours_worked', $validated)) {
            $hoursChanged = (float) $payrollEmployeeSalary->hours_worked !== (float) $validated['hours_worked'];

            if ($hoursChanged) {
                $validated['hours_overridden'] = true;
            } else {
                // No real change — don't touch the value or flip the override flag.
                unset($validated['hours_worked']);
            }
        }

        $user = User::withTrashed()->find($payrollEmployeeSalary->user_id);

        // Persist Country flag on users table; drives India / China / USA tabs.
        if ($salaryRegion && $user) {
            $user->salary_region = $salaryRegion;
            $user->save();
        }

        // Persist Active-column status on users table (same source as /users/add).
        if ($accountStatus && $user) {
            UserAccountStatus::apply($user, $accountStatus);
        }

        // Country-only updates should not rewrite payroll edit history or recalculate.
        if ($validated !== []) {
            $validated['edited_by'] = $request->user()?->name;
            $validated['edited_at'] = now();

            $payrollEmployeeSalary->update($validated);
            $this->payroll->recalculateMonth($month);
        }

        return response()->json([
            'success' => true,
            'row' => $this->employeeRowPayload($payrollEmployeeSalary->fresh()->load('user')),
        ]);
    }

    public function uploadEmployeeDocument(Request $request, PayrollEmployeeSalary $payrollEmployeeSalary): JsonResponse
    {
        $this->authorizeManage();
        $this->ensureUnlocked($payrollEmployeeSalary->payrollMonth);

        $validated = $request->validate([
            'type' => 'required|in:incentive,bill',
            'file' => 'required|file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx',
        ]);

        $type = $validated['type'];
        $pathColumn = $type.'_document_path';
        $nameColumn = $type.'_document_name';

        $this->deleteStoredPayrollDocument($payrollEmployeeSalary, $type);

        $file = $request->file('file');
        $extension = $file->getClientOriginalExtension() ?: 'bin';
        $storedPath = $file->storeAs(
            'payroll/'.$payrollEmployeeSalary->payroll_month_id.'/'.$payrollEmployeeSalary->user_id,
            $type.'_'.now()->format('YmdHis').'.'.$extension,
            'local'
        );

        $payrollEmployeeSalary->update([
            $pathColumn => $storedPath,
            $nameColumn => $file->getClientOriginalName(),
        ]);

        return response()->json([
            'success' => true,
            'message' => ucfirst($type).' document uploaded.',
            'row' => $this->employeeRowPayload($payrollEmployeeSalary->fresh()->load('user')),
        ]);
    }

    public function downloadEmployeeDocument(PayrollEmployeeSalary $payrollEmployeeSalary, string $type): StreamedResponse
    {
        $this->authorizeManage();

        if (! in_array($type, ['incentive', 'bill'], true)) {
            abort(404);
        }

        $path = $payrollEmployeeSalary->{$type.'_document_path'};
        $name = $payrollEmployeeSalary->{$type.'_document_name'} ?: ($type.'-document');

        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404, 'Document not found.');
        }

        return Storage::disk('local')->download($path, $name);
    }

    public function deleteEmployeeDocument(PayrollEmployeeSalary $payrollEmployeeSalary, string $type): JsonResponse
    {
        $this->authorizeManage();
        $this->ensureUnlocked($payrollEmployeeSalary->payrollMonth);

        if (! in_array($type, ['incentive', 'bill'], true)) {
            abort(404);
        }

        $this->deleteStoredPayrollDocument($payrollEmployeeSalary, $type);

        $payrollEmployeeSalary->update([
            $type.'_document_path' => null,
            $type.'_document_name' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => ucfirst($type).' document removed.',
            'row' => $this->employeeRowPayload($payrollEmployeeSalary->fresh()->load('user')),
        ]);
    }

    protected function deleteStoredPayrollDocument(PayrollEmployeeSalary $row, string $type): void
    {
        $path = $row->{$type.'_document_path'};
        if ($path && Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    /** @var array<string, array<int, float>> payroll month id => (user id => penalty hours) */
    protected array $penaltyHoursByMonth = [];

    /** Penalty hours of one user for a payroll month (from the Penalty window's monthly totals). */
    protected function penaltyHoursFor(int $monthId, int $userId): float
    {
        if (! isset($this->penaltyHoursByMonth[$monthId])) {
            $this->penaltyHoursByMonth[$monthId] = [];
            try {
                $month = PayrollMonth::find($monthId);
                if ($month) {
                    $ym = $month->period_start?->format('Y-m')
                        ?? \Carbon\Carbon::parse('first day of '.$month->month_label)->format('Y-m');
                    $this->penaltyHoursByMonth[$monthId] = \App\Support\Penalty::monthHoursByUser($ym);
                }
            } catch (\Throwable) {
            }
        }

        return (float) ($this->penaltyHoursByMonth[$monthId][$userId] ?? 0);
    }

    /**
     * @param  array<int, array{hours: float, days: int, team_hours?: float, final_hours?: float, team_from?: string, team_to?: string, new_from?: ?string, new_to?: string}>  $newLoggerByUser
     * @return array<string, mixed>
     */
    protected function employeeRowPayload(PayrollEmployeeSalary $r, array $newLoggerByUser = []): array
    {
        if (! array_key_exists($r->user_id, $newLoggerByUser)) {
            $month = $r->payrollMonth;
            if ($month) {
                $newLoggerByUser = $this->payroll->loggerSplitHoursByUser($month, array_filter([$r->user]));
            }
        }
        $logger = $newLoggerByUser[$r->user_id] ?? [
            'hours' => 0.0,
            'days' => 0,
            'team_hours' => 0.0,
            'final_hours' => 0.0,
        ];
        $teamHours = (float) ($logger['team_hours'] ?? 0);
        $newHours = (float) ($logger['hours'] ?? 0);
        $secondHours = (float) ($logger['second_hours'] ?? $newHours);
        $finalHours = (float) ($logger['final_hours'] ?? ($teamHours + $secondHours));

        return [
            'id' => $r->id,
            'user_id' => $r->user_id,
            'name' => $r->user?->name,
            'avatar_url' => $this->incrementAvatarUrl($r->user),
            'email' => $r->user?->email,
            'is_active' => $r->user ? (bool) $r->user->is_active : null,
            'account_status' => UserAccountStatus::for($r->user),
            'is_deleted' => $r->user ? $r->user->trashed() : false,
            'salary_region' => $r->user ? $r->user->salaryRegion() : 'india',
            'salary_pp' => $r->salary_pp,
            'increment' => $r->increment,
            'other' => $r->other,
            'adv_inc_other' => $r->adv_inc_other,
            'incentive' => $r->incentive,
            'deduction' => $r->deduction,
            'deduction_reason' => $r->deduction_reason,
            'penalty_hours' => $this->penaltyHoursFor((int) $r->payroll_month_id, (int) $r->user_id),
            'incentive_document_path' => $r->incentive_document_path,
            'incentive_document_name' => $r->incentive_document_name,
            'bill_document_path' => $r->bill_document_path,
            'bill_document_name' => $r->bill_document_name,
            'salary_lm' => (float) $r->salary_pp + (float) $r->increment,
            'hours_worked' => $r->hours_worked,
            'hours_overridden' => (bool) $r->hours_overridden,
            'team_logger_hours' => (float) ($logger['team_logger_month_hours'] ?? 0),
            'team_logger_from' => $logger['team_logger_month_from'] ?? null,
            'team_logger_to' => $logger['team_logger_month_to'] ?? null,
            'new_logger_hours' => $newHours,
            'new_logger_days' => $logger['days'] ?? 0,
            'team_logger_split_hours' => $teamHours,
            'team_logger_15_hours' => $teamHours,
            'final_second_hours' => $secondHours,
            'final_hours' => $finalHours,
            'attendance_only' => (bool) ($logger['attendance_only'] ?? false),
            'logger_team_from' => $logger['team_from'] ?? null,
            'logger_team_to' => $logger['team_to'] ?? null,
            'logger_new_from' => $logger['new_from'] ?? null,
            'logger_new_to' => $logger['new_to'] ?? null,
            'amount_lm' => $r->gross_amount,
            'amount_p' => $r->net_amount,
            'gross_amount' => $r->gross_amount,
            'net_amount' => $r->net_amount,
            'is_new_hire' => $r->is_new_hire,
            'bank_1' => $r->bank_1,
            'bank_2' => $r->bank_2,
            'upi_id' => $r->upi_id,
            'edited_by' => $r->edited_by,
            'edited_at' => $r->edited_at?->toIso8601String(),
        ];
    }

    public function storeComponent(Request $request, PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();
        $this->ensureUnlocked($payrollMonth);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'type' => 'required|in:earning,deduction',
            'label' => 'required|string|max:120',
            'amount' => 'required|numeric|min:0',
            'is_one_time' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $component = PayrollSalaryComponent::create(array_merge($validated, [
            'payroll_month_id' => $payrollMonth->id,
            'is_one_time' => $request->boolean('is_one_time', true),
        ]));

        $this->payroll->recalculateMonth($payrollMonth);

        return response()->json(['success' => true, 'component' => $component->load('user')]);
    }

    public function updateComponent(Request $request, PayrollSalaryComponent $payrollSalaryComponent): JsonResponse
    {
        $this->authorizeManage();
        $this->ensureUnlocked($payrollSalaryComponent->payrollMonth);

        $validated = $request->validate([
            'label' => 'sometimes|string|max:120',
            'amount' => 'sometimes|numeric|min:0',
            'type' => 'sometimes|in:earning,deduction',
            'notes' => 'nullable|string|max:500',
        ]);

        $payrollSalaryComponent->update($validated);
        $this->payroll->recalculateMonth($payrollSalaryComponent->payrollMonth);

        return response()->json(['success' => true, 'component' => $payrollSalaryComponent->fresh()]);
    }

    public function destroyComponent(PayrollSalaryComponent $payrollSalaryComponent): JsonResponse
    {
        $this->authorizeManage();
        $month = $payrollSalaryComponent->payrollMonth;
        $this->ensureUnlocked($month);
        $payrollSalaryComponent->delete();
        $this->payroll->recalculateMonth($month);

        return response()->json(['success' => true]);
    }

    public function storePaymentDeduction(Request $request, PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();
        $this->ensureUnlocked($payrollMonth);

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'entry_type' => 'required|in:payment,deduction',
            'label' => 'required|string|max:120',
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $row = PayrollPaymentDeduction::create(array_merge($validated, [
            'payroll_month_id' => $payrollMonth->id,
        ]));

        $this->payroll->recalculateMonth($payrollMonth);

        return response()->json(['success' => true, 'row' => $row->load('user')]);
    }

    public function destroyPaymentDeduction(PayrollPaymentDeduction $payrollPaymentDeduction): JsonResponse
    {
        $this->authorizeManage();
        $month = $payrollPaymentDeduction->payrollMonth;
        $this->ensureUnlocked($month);
        $payrollPaymentDeduction->delete();
        $this->payroll->recalculateMonth($month);

        return response()->json(['success' => true]);
    }

    public function toggleLock(PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();
        $payrollMonth->update(['is_locked' => ! $payrollMonth->is_locked]);

        return response()->json([
            'success' => true,
            'is_locked' => $payrollMonth->is_locked,
            'message' => $payrollMonth->is_locked ? 'Payroll inputs locked.' : 'Payroll inputs unlocked.',
        ]);
    }

    public function updateMonth(Request $request, PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'status' => 'sometimes|string|in:draft,processing,processed,released',
            'payslip_format' => 'sometimes|string|in:standard,detailed,compact',
            'notes' => 'nullable|string|max:2000',
        ]);

        if (! $payrollMonth->is_locked) {
            $payrollMonth->update($validated);
        } else {
            $payrollMonth->update(array_intersect_key($validated, array_flip(['payslip_format', 'notes'])));
        }

        return response()->json(['success' => true, 'month' => $payrollMonth->fresh()]);
    }

    public function recalculate(PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();
        $this->payroll->recalculateMonth($payrollMonth);
        $payrollMonth->update(['status' => 'processed']);

        return response()->json(['success' => true, 'message' => 'Payroll recalculated for all employees.']);
    }

    public function generatePayslips(PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();
        $this->payroll->recalculateMonth($payrollMonth);
        $count = $this->payroll->generatePayslips($payrollMonth);

        return response()->json([
            'success' => true,
            'message' => "{$count} payslip(s) generated.",
        ]);
    }

    public function releasePayslips(PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();

        $this->payroll->generatePayslips($payrollMonth);
        PayrollPayslip::where('payroll_month_id', $payrollMonth->id)
            ->update(['released_at' => now()]);

        $payrollMonth->update([
            'payslips_released_at' => now(),
            'status' => 'released',
        ]);

        return response()->json(['success' => true, 'message' => 'Payslips released to employees.']);
    }

    public function releaseItStatements(PayrollMonth $payrollMonth): JsonResponse
    {
        $this->authorizeManage();
        $payrollMonth->update(['it_statements_released_at' => now()]);

        return response()->json(['success' => true, 'message' => 'IT statements marked as released.']);
    }

    /**
     * @return array{payslip: PayrollPayslip, data: array<string, mixed>, company: array<string, mixed>}
     */
    protected function payslipViewPayload(PayrollPayslip $payrollPayslip): array
    {
        $payrollPayslip->load(['user', 'payrollMonth']);

        $data = $payrollPayslip->data ?? [];
        $user = $payrollPayslip->user;
        $month = $payrollPayslip->payrollMonth;

        if ($user) {
            $data['employee'] = $data['employee'] ?? $user->name;
            $data['email'] = $data['email'] ?? $user->email;
            $data['designation'] = $data['designation'] ?? $user->designation;
            $data['employee_id'] = $data['employee_id'] ?? 'EMP-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT);
        }
        if ($month) {
            $row = PayrollEmployeeSalary::where('payroll_month_id', $month->id)
                ->where('user_id', $payrollPayslip->user_id)
                ->first();

            if ($row) {
                $data = $this->payroll->buildPayslipData($month, $row, $payrollPayslip->format);
                $data['payslip_no'] = $data['payslip_no'] ?? ('PS-'.$payrollPayslip->id);
            } else {
                $data['month'] = $data['month'] ?? $month->month_label;
                $data['period_start'] = $data['period_start'] ?? $month->period_start?->format('d M Y');
                $data['period_end'] = $data['period_end'] ?? $month->period_end?->format('d M Y');
                $data['salary_lm'] = $data['salary_lm'] ?? ((float) ($data['salary_pp'] ?? 0) + (float) ($data['increment'] ?? 0));
            }
        }

        return [
            'payslip' => $payrollPayslip,
            'data' => $data,
            'company' => config('payroll.company', []),
        ];
    }

    public function viewPayslip(PayrollPayslip $payrollPayslip): View
    {
        return view('payroll.payslip', $this->payslipViewPayload($payrollPayslip));
    }

    public function viewPayslipPrint(Request $request, PayrollPayslip $payrollPayslip): View
    {
        return view('payroll.payslip-print', array_merge(
            $this->payslipViewPayload($payrollPayslip),
            ['autoPrint' => $request->boolean('print', true)]
        ));
    }

    /**
     * Download (print-to-PDF) a single employee's salary slip for a month, built
     * live from their current salary row. Works even when payslips have not been
     * formally generated/released yet, so the Salary Slip tab can offer a download
     * for every employee on the sheet.
     */
    public function downloadSalarySlip(Request $request, PayrollMonth $payrollMonth, User $user): View
    {
        $this->authorizeManage();

        $row = PayrollEmployeeSalary::with('user')
            ->where('payroll_month_id', $payrollMonth->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $format = $payrollMonth->payslip_format ?: 'standard';
        $data = $this->payroll->buildPayslipData($payrollMonth, $row, $format);

        // Give the print partial a payslip stub so its property fallbacks resolve
        // without a stored payslip record.
        $payslipStub = new PayrollPayslip([
            'payroll_month_id' => $payrollMonth->id,
            'user_id' => $user->id,
            'format' => $format,
        ]);
        $payslipStub->setRelation('user', $row->user);
        $payslipStub->setRelation('payrollMonth', $payrollMonth);

        return view('payroll.payslip-print', [
            'payslip' => $payslipStub,
            'data' => $data,
            'company' => config('payroll.company', []),
            'autoPrint' => $request->boolean('print', true),
        ]);
    }

    public function storeArrear(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'payroll_month_id' => 'nullable|exists:payroll_months,id',
            'amount' => 'required|numeric|min:0',
            'adjustment_type' => 'nullable|in:add,deduct',
            'arrear_for_month' => 'nullable|string|max:32',
            'period_from' => 'nullable|date',
            'period_to' => 'nullable|date',
            'description' => 'nullable|string|max:500',
        ]);

        if (! empty($validated['arrear_for_month']) && empty($validated['period_from'])) {
            try {
                $validated['period_from'] = Carbon::parse('first day of '.$validated['arrear_for_month'])->toDateString();
            } catch (\Throwable) {
                // ignore invalid month text
            }
        }
        unset($validated['arrear_for_month']);

        $arrear = PayrollArrear::create(array_merge($validated, [
            'status' => 'pending',
            'adjustment_type' => $validated['adjustment_type'] ?? 'add',
        ]));

        return response()->json([
            'success' => true,
            'arrear' => $arrear->load(['user', 'payrollMonth']),
        ]);
    }

    public function applyArrear(PayrollArrear $payrollArrear): JsonResponse
    {
        $this->authorizeManage();

        if ($payrollArrear->payroll_month_id) {
            $month = PayrollMonth::find($payrollArrear->payroll_month_id);
            $this->ensureUnlocked($month);
        }

        $payrollArrear->update(['status' => 'applied', 'applied_at' => now()]);

        if ($payrollArrear->payroll_month_id) {
            $this->payroll->recalculateMonth(PayrollMonth::find($payrollArrear->payroll_month_id));
        }

        return response()->json(['success' => true, 'arrear' => $payrollArrear->fresh()]);
    }

    public function destroyArrear(PayrollArrear $payrollArrear): JsonResponse
    {
        $this->authorizeManage();

        $monthId = $payrollArrear->payroll_month_id;
        if ($monthId) {
            $month = PayrollMonth::find($monthId);
            $this->ensureUnlocked($month);
        }

        $payrollArrear->delete();

        if ($monthId) {
            $this->payroll->recalculateMonth(PayrollMonth::find($monthId));
        }

        return response()->json([
            'success' => true,
            'message' => 'Arrear removed. Final salary recalculated.',
        ]);
    }

    public function arrearsList(): JsonResponse
    {
        return response()->json([
            'arrears' => PayrollArrear::with(['user', 'payrollMonth'])->orderByDesc('id')->get(),
        ]);
    }

    public function storeSettlement(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'last_working_date' => 'nullable|date',
            'settlement_date' => 'nullable|date',
            'earnings' => 'nullable|array',
            'deductions' => 'nullable|array',
            'notes' => 'nullable|string|max:2000',
        ]);

        $earnings = collect($validated['earnings'] ?? [])->sum(fn ($v) => (float) ($v['amount'] ?? $v ?? 0));
        $deductions = collect($validated['deductions'] ?? [])->sum(fn ($v) => (float) ($v['amount'] ?? $v ?? 0));
        $net = $earnings - $deductions;

        $settlement = PayrollSettlement::create([
            'user_id' => $validated['user_id'],
            'last_working_date' => $validated['last_working_date'] ?? null,
            'settlement_date' => $validated['settlement_date'] ?? now()->toDateString(),
            'earnings' => $validated['earnings'] ?? [],
            'deductions' => $validated['deductions'] ?? [],
            'net_settlement' => $net,
            'notes' => $validated['notes'] ?? null,
            'status' => 'draft',
        ]);

        return response()->json(['success' => true, 'settlement' => $settlement->load('user')]);
    }

    public function processSettlement(PayrollSettlement $payrollSettlement): JsonResponse
    {
        $this->authorizeManage();
        $payrollSettlement->update([
            'status' => 'processed',
            'processed_by' => auth()->id(),
        ]);

        return response()->json(['success' => true, 'settlement' => $payrollSettlement->fresh()->load('user')]);
    }

    public function settlementsList(): JsonResponse
    {
        return response()->json([
            'settlements' => PayrollSettlement::with('user')->orderByDesc('id')->get(),
        ]);
    }

    public function previousRecords(): JsonResponse
    {
        return response()->json([
            'records' => PayrollPreviousRecord::with(['user', 'importer'])
                ->orderByDesc('month_label')
                ->get(),
        ]);
    }

    public function storePreviousRecord(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'user_id' => 'required|exists:users,id',
            'month_label' => 'required|string|max:32',
            'gross_amount' => 'nullable|numeric|min:0',
            'deductions_total' => 'nullable|numeric|min:0',
            'net_amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:2000',
        ]);

        $record = PayrollPreviousRecord::updateOrCreate(
            ['user_id' => $validated['user_id'], 'month_label' => $validated['month_label']],
            array_merge($validated, [
                'imported_by' => auth()->id(),
                'imported_at' => now(),
            ])
        );

        return response()->json(['success' => true, 'record' => $record->load('user')]);
    }

    public function importPreviousCsv(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $request->validate(['file' => 'required|file|mimes:csv,txt|max:5120']);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        $header = fgetcsv($handle);
        $imported = 0;
        $errors = [];

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 3) {
                continue;
            }
            $nameOrEmail = trim($row[0] ?? '');
            $monthLabel = trim($row[1] ?? '');
            $net = (float) ($row[2] ?? 0);
            $gross = (float) ($row[3] ?? $net);
            $deductions = (float) ($row[4] ?? 0);

            $user = User::where('email', $nameOrEmail)
                ->orWhere('name', $nameOrEmail)
                ->first();

            if (! $user) {
                $errors[] = $nameOrEmail;

                continue;
            }

            PayrollPreviousRecord::updateOrCreate(
                ['user_id' => $user->id, 'month_label' => $monthLabel],
                [
                    'gross_amount' => $gross,
                    'deductions_total' => $deductions,
                    'net_amount' => $net,
                    'imported_by' => auth()->id(),
                    'imported_at' => now(),
                    'imported_data' => ['source' => 'csv', 'row' => $row],
                ]
            );
            $imported++;
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'message' => "Imported {$imported} previous payroll record(s).",
            'not_found' => array_slice($errors, 0, 10),
        ]);
    }

    public function exportMonth(PayrollMonth $payrollMonth)
    {
        $this->authorizeManage();

        if (! $payrollMonth->is_locked) {
            $this->payroll->syncBankDetails($payrollMonth);
        }

        $this->payroll->removeEmployeesWithoutHours($payrollMonth);

        $rows = PayrollEmployeeSalary::with('user')
            ->where('payroll_month_id', $payrollMonth->id)
            ->where('hours_worked', '>', 0)
            ->get();

        $csv = '"Name","Hours","Gross","Net","B1","B2","UPI"'."\n";
        foreach ($rows as $r) {
            $csv .= '"'.str_replace('"', '""', $r->user?->name ?? '').'"';
            $csv .= ',"'.($r->hours_worked).'h"';
            $csv .= ',"'.$r->gross_amount.'"';
            $csv .= ',"'.$r->net_amount.'"';
            $csv .= ',"'.($r->bank_1 ?? '').'"';
            $csv .= ',"'.($r->bank_2 ?? '').'"';
            $csv .= ',"'.($r->upi_id ?? '').'"'."\n";
        }

        $filename = 'payroll_'.$payrollMonth->month_label.'_'.now()->format('Y-m-d').'.csv';

        return response($csv, 200)
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    /**
     * Bank payout sheet for a month as a styled Excel workbook, in the columns the
     * accounts team uses: Name, Amount P (net pay), B1 (bank account 1), B2 (bank
     * account 2), UPI — with a yellow header row and a green Amount P column.
     */
    public function exportPayoutSheet(Request $request, PayrollMonth $payrollMonth)
    {
        $this->authorizeSheetAdmin();

        $region = strtolower((string) $request->query('region', 'india'));
        if ($region === 'default') {
            $region = 'india';
        }
        if (! in_array($region, ['india', 'china', 'usa'], true)) {
            $region = 'india';
        }

        if (! $payrollMonth->is_locked) {
            $this->payroll->removeIneligibleEmployees($payrollMonth);
            $this->payroll->ensureSheetPopulated($payrollMonth);
            $this->payroll->syncCarryForwardSalaries($payrollMonth);
            $this->payroll->syncBankDetails($payrollMonth);
            $this->payroll->refreshLiveHours($payrollMonth);
        }

        // Zero-hour rows out of the download even when the month is locked.
        $this->payroll->removeEmployeesWithoutHours($payrollMonth);
        $payrollMonth = $this->fxRates->ensureRatesForMonth($payrollMonth);

        $rows = PayrollEmployeeSalary::with('user')
            ->where('payroll_month_id', $payrollMonth->id)
            ->get()
            ->reject(fn ($r) => $this->isDirectorForPayoutSheet($r->user))
            ->filter(function ($r) use ($region) {
                $rowRegion = $r->user ? $r->user->salaryRegion() : 'india';

                return $rowRegion === $region;
            })
            ->reject(function ($r) use ($region) {
                // Overseas tabs may include zero-hour candidates; India still requires hours.
                if (in_array($region, ['china', 'usa'], true)) {
                    return false;
                }

                return (float) $r->hours_worked <= 0;
            })
            ->sortBy(fn ($r) => $r->user?->name)
            ->values();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($payrollMonth->month_label, 0, 31));

        $netInr = (float) $rows->sum(fn ($r) => (float) $r->net_amount);
        $employeeCount = $rows->count();
        $headerRow = 1;

        // USA / China sheets: badge summary (Employees, Current INR Rate, converted amount).
        if (in_array($region, ['usa', 'china'], true)) {
            $rate = $region === 'usa'
                ? (float) ($payrollMonth->inr_usd_rate ?? 0)
                : (float) ($payrollMonth->inr_cny_rate ?? 0);
            $converted = $rate > 0 ? round($netInr / $rate, 2) : 0.0;
            $convertedLabel = $region === 'usa' ? 'USD Amount' : 'RMB Amount';
            $rateLabel = 'Current INR Rate';

            $sheet->setCellValue('A1', 'Employees');
            $sheet->setCellValue('B1', $employeeCount);
            $sheet->setCellValue('A2', $rateLabel);
            $sheet->setCellValue('B2', $rate > 0 ? $rate : '—');
            $sheet->setCellValue('A3', $convertedLabel);
            $sheet->setCellValue('B3', $converted);

            $sheet->getStyle('A1:A3')->getFont()->setBold(true);
            $sheet->getStyle('B1:B3')->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DCEEFF']],
            ]);
            if ($rate > 0) {
                $sheet->getStyle('B2')->getNumberFormat()->setFormatCode('#,##0.0000');
            }
            $sheet->getStyle('B3')->getNumberFormat()->setFormatCode($region === 'usa' ? '"US $"#,##0.00' : '"RMB "#,##0.00');

            $headerRow = 5;
        }

        $headers = ['Name', 'Amount P', 'B1', 'B2', 'UPI'];
        $sheet->fromArray($headers, null, 'A'.$headerRow);

        $r = $headerRow + 1;
        foreach ($rows as $row) {
            $sheet->setCellValue('A'.$r, $row->user?->name ?? '');
            $sheet->setCellValue('B'.$r, (float) $row->net_amount);
            $sheet->setCellValueExplicit('C'.$r, (string) ($row->bank_1 ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('D'.$r, (string) ($row->bank_2 ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValueExplicit('E'.$r, (string) ($row->upi_id ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $r++;
        }
        $lastRow = max($headerRow, $r - 1);
        $dataStart = $headerRow + 1;

        // Header row: bold black text on yellow, centered.
        $sheet->getStyle('A'.$headerRow.':E'.$headerRow)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFFF00']],
        ]);

        // Amount P column (B): green fill, centered, formatted as number.
        if ($lastRow >= $dataStart) {
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)->applyFromArray([
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '00E000']],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->getStyle('B'.$dataStart.':B'.$lastRow)->getNumberFormat()->setFormatCode('#,##0');
        }

        // Borders + wrap for bank detail columns on the whole table.
        $sheet->getStyle('A'.$headerRow.':E'.$lastRow)->getBorders()->getAllBorders()
            ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN);
        $sheet->getStyle('A'.$headerRow.':A'.$lastRow)->getAlignment()->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
        if ($lastRow >= $dataStart) {
            $sheet->getStyle('C'.$dataStart.':E'.$lastRow)->getAlignment()->setWrapText(true);
        }

        $sheet->getColumnDimension('A')->setWidth(20);
        $sheet->getColumnDimension('B')->setWidth(14);
        $sheet->getColumnDimension('C')->setWidth(45);
        $sheet->getColumnDimension('D')->setWidth(45);
        $sheet->getColumnDimension('E')->setWidth(28);

        $suffix = match ($region) {
            'china' => '_China',
            'usa' => '_USA',
            default => '',
        };
        $filename = 'payout_'.str_replace(' ', '_', $payrollMonth->month_label).$suffix.'.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Excel download of increments: one worksheet per payroll month (e.g. "October 2026"),
     * coloured header row. ?month=all (default) exports every month that has increments;
     * ?month={id} exports only that month.
     */
    public function exportIncrements(Request $request)
    {
        $this->authorizeManage();

        $monthParam = (string) $request->query('month', 'all');
        $onlyId = ($monthParam !== 'all' && ctype_digit($monthParam)) ? (int) $monthParam : null;

        $months = $this->incrementMonths($onlyId)['months'];

        $singleMonth = $onlyId !== null && $months->count() === 1;
        if (! $singleMonth) {
            // All Months: only months that actually have an increment.
            $months = $months->filter(fn ($m) => $m['increment_count'] > 0)->values();
        }

        $regionMeta = [
            'india' => ['label' => 'India', 'currency' => 'INR', 'format' => '"₹"#,##0.00'],
            'china' => ['label' => 'China', 'currency' => 'RMB', 'format' => '"RMB "#,##0.00'],
            'usa' => ['label' => 'USA', 'currency' => 'USD', 'format' => '"US $"#,##0.00'],
        ];

        $fill = \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID;
        $thin = \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN;
        $center = \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER;

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        $usedTitles = [];
        $headers = ['#', 'Employee', 'Country', 'Currency', 'Increment'];

        foreach ($months as $month) {
            $title = trim(str_replace(['\\', '/', '?', '*', '[', ']', ':'], ' ', (string) $month['month_label'])) ?: 'Month '.$month['month_id'];
            $title = mb_substr($title, 0, 31);
            $base = $title;
            for ($n = 2; in_array(mb_strtolower($title), $usedTitles, true); $n++) {
                $title = mb_substr($base, 0, 28).' '.$n;
            }
            $usedTitles[] = mb_strtolower($title);

            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($title);
            // Increment column is named after the month it takes effect (the next month).
            $monthHeaders = $headers;
            if (! empty($month['next_month_label'])) {
                $monthHeaders[4] = 'Increment ('.$month['next_month_label'].')';
            }
            $sheet->fromArray($monthHeaders, null, 'A1');

            // Coloured header row: white bold text on deep blue.
            $sheet->getStyle('A1:E1')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 11],
                'alignment' => [
                    'horizontal' => $center,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                ],
                'fill' => ['fillType' => $fill, 'startColor' => ['rgb' => '1F4E78']],
            ]);
            $sheet->getRowDimension(1)->setRowHeight(24);

            $rows = $month['employees'];

            $r = 2;
            $totals = [];
            foreach ($rows as $i => $row) {
                $region = $row['region'];
                $meta = $regionMeta[$region] ?? $regionMeta['india'];
                $amount = (float) $row['increment'];
                $totals[$region] = ($totals[$region] ?? 0) + $amount;

                $sheet->setCellValue('A'.$r, $i + 1);
                $sheet->setCellValue('B'.$r, $row['name']);
                $sheet->setCellValue('C'.$r, $meta['label']);
                $sheet->setCellValue('D'.$r, $meta['currency']);
                $sheet->setCellValue('E'.$r, $amount);
                $sheet->getStyle('E'.$r)->getNumberFormat()->setFormatCode($meta['format']);

                // Zebra striping for readability; employees with no increment are greyed out.
                if ($i % 2 === 1) {
                    $sheet->getStyle('A'.$r.':E'.$r)->getFill()->setFillType($fill)->getStartColor()->setRGB('EAF1FB');
                }
                if ($amount == 0.0) {
                    $sheet->getStyle('B'.$r.':E'.$r)->getFont()->getColor()->setRGB('9CA3AF');
                }
                $r++;
            }

            if ($rows->isEmpty()) {
                $sheet->setCellValue('A2', 'No employees in this month.');
                $sheet->mergeCells('A2:E2');
                $sheet->getStyle('A2')->getFont()->setItalic(true);
                $r = 3;
            } else {
                // One total row per currency (amounts of different currencies are never mixed).
                foreach ($regionMeta as $region => $meta) {
                    if (! isset($totals[$region])) {
                        continue;
                    }
                    $sheet->setCellValue('B'.$r, 'Total');
                    $sheet->setCellValue('D'.$r, $meta['currency']);
                    $sheet->setCellValue('E'.$r, $totals[$region]);
                    $sheet->getStyle('E'.$r)->getNumberFormat()->setFormatCode($meta['format']);
                    $sheet->getStyle('A'.$r.':E'.$r)->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => $fill, 'startColor' => ['rgb' => 'C6EFCE']],
                    ]);
                    $r++;
                }
            }

            $lastRow = $r - 1;
            $sheet->getStyle('A1:E'.$lastRow)->getBorders()->getAllBorders()->setBorderStyle($thin);
            $sheet->getStyle('A2:A'.$lastRow)->getAlignment()->setHorizontal($center);
            $sheet->getStyle('C2:D'.$lastRow)->getAlignment()->setHorizontal($center);
            $sheet->getStyle('E2:E'.$lastRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

            $sheet->getColumnDimension('A')->setWidth(6);
            $sheet->getColumnDimension('B')->setWidth(30);
            $sheet->getColumnDimension('C')->setWidth(12);
            $sheet->getColumnDimension('D')->setWidth(12);
            $sheet->getColumnDimension('E')->setWidth(18);
            $sheet->freezePane('A2');
        }

        // Nothing to export at all: still return a valid workbook.
        if ($spreadsheet->getSheetCount() === 0) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle('Increments');
            $sheet->fromArray($headers, null, 'A1');
            $sheet->getStyle('A1:E1')->applyFromArray([
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => $fill, 'startColor' => ['rgb' => '1F4E78']],
            ]);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = $singleMonth
            ? 'increments_'.str_replace(' ', '_', (string) $months->first()['month_label']).'.xlsx'
            : 'increments_all_months.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
