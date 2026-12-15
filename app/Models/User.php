<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'avatar',
        'avatar_position_x',
        'avatar_position_y',
        'avatar_zoom',
        'password',
        'google_id',
        'role',
        'designation',
        'org_level',
        'shift_start',
        'shift_end',
        'date_of_joining',
        'is_active',
        'show_in_salary',
        'salary_region',
        'resume_path',
        'resume_original_name',
        'deactivated_at',
        'logined',
        'stay_logged_in',
        'resource_department_id',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'is_active' => 'boolean',
        'show_in_salary' => 'boolean',
        'stay_logged_in' => 'boolean',
        'date_of_joining' => 'date',
        'deactivated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Active accounts only (is_active = 1). Soft-deleted users are already excluded by
     * SoftDeletes. This is the same rule as the Team Management "active" list and the
     * login check, so "N/A" (null) and inactive users never appear in people pickers.
     */
    public function scopeActive($query)
    {
        return $query->where($this->qualifyColumn('is_active'), 1);
    }

    /**
     * Active users, plus the given user ids even when inactive. Use on edit forms so the
     * person already saved on a record stays selectable instead of silently disappearing.
     *
     * @param  array<int, int|string|null>  $keepIds
     */
    public function scopeActiveOrIds($query, array $keepIds = [])
    {
        $keepIds = array_values(array_filter(array_map('intval', $keepIds)));

        return $query->where(function ($q) use ($keepIds) {
            $q->where($this->qualifyColumn('is_active'), 1);
            if ($keepIds !== []) {
                $q->orWhereIn($this->qualifyColumn('id'), $keepIds);
            }
        });
    }

    /**
     * Whether this user is exempt from scheduled auto-logout.
     */
    public function staysLoggedIn(): bool
    {
        return (bool) ($this->stay_logged_in ?? false);
    }

    /**
     * Normalized salary country: india | china | usa (default India).
     */
    public function salaryRegion(): string
    {
        $region = strtolower(trim((string) ($this->salary_region ?? 'india')));
        if (in_array($region, ['china', 'usa'], true)) {
            return $region;
        }

        // Legacy seed: configured China emails still map to China when unset/india.
        $email = strtolower(trim((string) ($this->email ?? '')));
        if ($email !== '' && in_array($email, array_map('strtolower', config('payroll.china_emails', [])), true)) {
            return 'china';
        }

        return 'india';
    }

    /** Whether this user belongs on the Salary → China tab. */
    public function isChinaSalaryRegion(): bool
    {
        return $this->salaryRegion() === 'china';
    }

    /** Whether this user belongs on the Salary → USA tab. */
    public function isUsaSalaryRegion(): bool
    {
        return $this->salaryRegion() === 'usa';
    }

    /** China / USA candidates may appear without TeamLogger hours. */
    public function isOverseasSalaryRegion(): bool
    {
        return in_array($this->salaryRegion(), ['china', 'usa'], true);
    }

    public function permission()
    {
        return $this->hasOne(Permission::class);
    }

    /**
     * Get the user's Role & Responsibility.
     */
    public function userRR()
    {
        return $this->hasOne(UserRR::class);
    }

    /**
     * Documents (links and files) attached to the user.
     */
    public function docs()
    {
        return $this->hasMany(UserDoc::class)->latest();
    }

    /**
     * Get the user's salary information.
     */
    public function userSalary()
    {
        return $this->hasOne(UserSalary::class);
    }

    /**
     * R&R portfolio document assignments (shared file may apply to many users).
     */
    public function rrPortfolioAssignments()
    {
        return $this->hasMany(RrPortfolioUser::class);
    }

    /**
     * Whether the user is a 5Core team member (internal support agent access).
     */
    public function is5CoreMember(): bool
    {
        return str_ends_with(strtolower($this->email ?? ''), '@5core.com');
    }

    public function isDirector(): bool
    {
        return strtolower((string) ($this->org_level ?? '')) === 'director';
    }

    /**
     * Get performance reviews where this user is the employee
     */
    public function performanceReviews()
    {
        return $this->hasMany(PerformanceReview::class, 'employee_id');
    }

    /**
     * Get performance reviews where this user is the reviewer
     */
    public function reviewedPerformanceReviews()
    {
        return $this->hasMany(PerformanceReview::class, 'reviewer_id');
    }

    /**
     * Get the user's designation model (if designation field matches)
     */
    public function designationModel()
    {
        return $this->belongsTo(Designation::class, 'designation', 'name');
    }

    public function resourceDepartment()
    {
        return $this->belongsTo(ResourceDepartment::class, 'resource_department_id');
    }
}
