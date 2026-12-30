<?php

namespace Tests\Feature;

use App\Http\Controllers\SalaryFabController;
use App\Models\PayrollEmployeeSalary;
use App\Models\PayrollMonth;
use App\Models\User;
use App\Services\PayrollService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PayrollActiveZeroHourTest extends TestCase
{
    private PayrollService $payroll;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array', 'payroll.software_logger_from' => '2026-10-18']);
        DB::purge('sqlite');
        $migrations = array_merge(
            ['2014_10_12_000000_create_users_table'],
            array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/2026_05_05_*team_logger_hours*.php'))),
            [
                '2026_05_26_300000_create_payroll_tables',
                '2026_06_02_000000_add_salary_pp_overridden_to_payroll_employee_salaries',
                '2026_06_02_000001_add_hours_overridden_to_payroll_employee_salaries',
                '2026_06_02_010000_add_incentive_to_payroll_employee_salaries',
                '2026_06_02_020000_add_edit_history_to_payroll_employee_salaries',
                '2026_06_24_070000_create_team_logger_daily_hours_table',
                '2026_06_30_100000_create_attendance_monitoring_tables',
                '2026_10_30_220000_add_deduction_to_payroll_employee_salaries',
            ],
        );
        foreach ($migrations as $migration) {
            Artisan::call('migrate', ['--path' => "database/migrations/{$migration}.php", '--force' => true]);
        }
        Schema::table('users', function ($table) {
            $table->boolean('is_active')->nullable()->default(true);
            $table->boolean('show_in_salary')->default(true);
            $table->date('date_of_joining')->nullable();
            $table->softDeletes();
        });
        Schema::create('user_salaries', function ($table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            foreach (['salary_pp', 'increment', 'other', 'adv_inc_other'] as $column) {
                $table->decimal($column, 12, 2)->nullable();
            }
            foreach (['bank_1', 'bank_2', 'upi_id'] as $column) {
                $table->string($column)->nullable();
            }
            $table->timestamps();
        });
        $this->payroll = app(PayrollService::class);
    }

    private function user(string $name, array $extra = []): User
    {
        return User::forceCreate($extra + ['name' => $name, 'email' => strtolower($name).'@example.com', 'password' => 'x']);
    }

    private function month(string $label, string $start, bool $locked = false): PayrollMonth
    {
        return PayrollMonth::create(['month_label' => $label, 'period_start' => $start,
            'period_end' => date('Y-m-t', strtotime($start)), 'status' => 'draft', 'is_locked' => $locked])->fresh();
    }

    private function ids(PayrollMonth $month): array
    {
        return PayrollEmployeeSalary::where('payroll_month_id', $month->id)->orderBy('user_id')->pluck('user_id')->all();
    }

    public function test_active_users_show_with_zero_hours(): void
    {
        $active = $this->user('Active');
        $inactive = $this->user('Inactive', ['is_active' => false]);
        $this->user('Hidden', ['show_in_salary' => false]);
        $this->user('Later', ['date_of_joining' => '2027-02-01']);
        $month = $this->month('December 2026', '2026-12-01');

        $this->assertSame(1, $this->payroll->ensureSheetPopulated($month));
        PayrollEmployeeSalary::create(['payroll_month_id' => $month->id, 'user_id' => $inactive->id, 'hours_worked' => 0]);

        $this->payroll->refreshLiveHours($month);
        $this->assertSame(1, $this->payroll->removeEmployeesWithoutHours($month));
        $this->assertSame([$active->id], $this->ids($month));
        $this->assertSame(0, $this->payroll->generatePayslips($month));

        // Locking the month keeps the row; locked months get no new rows.
        $month->update(['is_locked' => true]);
        $this->user('Another');
        $this->assertSame(0, $this->payroll->ensureSheetPopulated($month));
        $this->assertSame(0, $this->payroll->removeEmployeesWithoutHours($month));
    }

    public function test_empty_zero_hour_row_keeps_last_salary_in_widget(): void
    {
        $this->travelTo('2026-12-15');
        $user = $this->user('Active');
        $august = $this->month('August 2026', '2026-08-01', true);
        $this->month('November 2026', '2026-11-01', true);
        $december = $this->month('December 2026', '2026-12-01');
        PayrollEmployeeSalary::create(['payroll_month_id' => $august->id, 'user_id' => $user->id, 'salary_pp' => 45000, 'hours_worked' => 17]);
        $this->payroll->ensureSheetPopulated($december);

        $method = new \ReflectionMethod(SalaryFabController::class, 'latestRows');
        $method->setAccessible(true);
        $latest = $method->invoke(app(SalaryFabController::class), [$user->id]);

        $this->assertSame(45000.0, (float) $latest[$user->id]->salary_pp);
    }
}
