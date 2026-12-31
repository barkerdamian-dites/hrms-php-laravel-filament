<?php

namespace App\Models;

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Enums\Gender;
use App\Enums\MaritalStatus;
use App\Enums\PayBasis;
use App\Models\Concerns\BelongsToUnit;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Models\Concerns\HasHeadOfEstimates;
use App\Services\DefaultManagerService;
use App\Services\PositionAccessService;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

class Employer extends Authenticatable implements FilamentUser, HasAvatar, HasName
{
    use BelongsToUnit;
    use HasActivityLogging;
    use HasCreatedUpdatedBy;
    use HasHeadOfEstimates;
    use HasTranslations;
    use Notifiable;

    /** The same rule as headOfEstimatesPlaces(), for searching and sorting. */
    public const HEAD_OF_ESTIMATES_SQL = "coalesce(
        (select nullif(units.head_of_estimates, '') from units where units.id = employers.unit_id),
        (select nullif(departments.head_of_estimates, '') from departments where departments.id = employers.department_id),
        (select nullif(ministries.head_of_estimates, '') from ministries where ministries.id = employers.ministry_id)
    )";

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('employee');
    }

    public array $translatable = ['full_name'];

    protected $hidden = ['password', 'remember_token'];

    protected $fillable = [
        'employee_number',
        'file_reference',
        'career_stream',
        'full_name',
        'profile_picture',
        'genre',
        'email',
        'phone_number_1',
        'phone_number_2',
        'date_of_birth',
        'marital_status',
        'emergency_contact',
        'department_id',
        'unit_id',
        'position_id',
        'manager_id',
        'manager_set_manually',
        'user_id',
        'leave_approval_chain',
        'ministry_id',
        'hire_date',
        'probation_period_start_date',
        'probation_period_end_date',
        'contract_expiry_date',
        'employment_status_id',
        'pay_basis',
        'salary_grade',
        'salary_step',
        'increment_month',
        'last_increment_on',
        'password',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'password' => 'hashed',
        'emergency_contact' => 'array',
        'genre' => Gender::class,
        'marital_status' => MaritalStatus::class,
        'date_of_birth' => 'date',
        'hire_date' => 'date',
        'probation_period_start_date' => 'date',
        'probation_period_end_date' => 'date',
        'contract_expiry_date' => 'date',
        'manager_set_manually' => 'boolean',
        'login_removed' => 'boolean',
        'pay_basis' => PayBasis::class,
        'salary_step' => 'integer',
        'increment_month' => 'integer',
        'last_increment_on' => 'date',
        'leave_approval_chain' => 'array',
    ];

    /** Blank is stored as empty, so employees without an ID yet don't clash with each other. */
    protected function employeeNumber(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => trim((string) $value) ?: null);
    }

    protected function careerStream(): Attribute
    {
        return Attribute::set(fn (?string $value): ?string => strtoupper(trim((string) $value)) ?: null);
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function position()
    {
        return $this->belongsTo(Position::class);
    }

    public function manager()
    {
        return $this->belongsTo(Employer::class, 'manager_id', 'id');
    }

    public function ministry()
    {
        return $this->belongsTo(Ministry::class);
    }

    public function subordinates()
    {
        return $this->hasMany(Employer::class, 'manager_id');
    }

    public function employmentStatus()
    {
        return $this->belongsTo(EmploymentStatus::class);
    }

    public function compensations()
    {
        return $this->hasMany(EmployerCompensation::class);
    }

    /** The salary being paid today, or the next one to start. */
    public function currentCompensation(): ?EmployerCompensation
    {
        return EmployerCompensation::current($this->compensations()->running()->get());
    }

    /** Only where this employee differs from their position; AllowanceService works out what they get. */
    public function allowances(): HasMany
    {
        return $this->hasMany(EmployerAllowance::class);
    }

    public function employmentActions()
    {
        return $this->hasMany(EmploymentAction::class);
    }

    /** Still working, so they can manage others: not suspended, left or yet to start. */
    #[Scope]
    protected function ableToManage(Builder $query): void
    {
        $query->whereDoesntHave('employmentStatus', fn (Builder $query) => $query->whereIn('code', DefaultManagerService::INACTIVE_STATUS_CODES));
    }

    /** @return array<int, Unit|Department|Ministry|null> */
    protected function headOfEstimatesPlaces(): array
    {
        return [$this->unit, $this->department, $this->ministry];
    }

    #[Scope]
    protected function paidFrom(Builder $query, string $headOfEstimates): void
    {
        $query->whereRaw(self::HEAD_OF_ESTIMATES_SQL.' = ?', [$headOfEstimates]);
    }

    /** Where they work, smallest part first, e.g. "Payroll · Finance" or "Ministry of Health office". */
    public function workplace(): ?string
    {
        if ($this->department) {
            return implode(' · ', array_filter([$this->unit?->displayName(), $this->department->displayName()]));
        }

        return match (true) {
            $this->ministry === null => null,
            $this->ministry->is_governor_office => $this->ministry->displayName(),
            default => $this->ministry->displayName().' office',
        };
    }

    protected static function booted(): void
    {
        // A login with the same email address is this employee's, unless one was chosen or removed by hand.
        static::saving(function (Employer $employer): void {
            if ($employer->user_id !== null || ! $employer->isDirty('email') || ($employer->exists && $employer->isDirty('user_id'))) {
                return;
            }

            $employer->user_id = User::query()->withEmail($employer->email)->whereDoesntHave('employer')->value('id');
        });

        // Someone whose login was taken away by hand isn't given a new one automatically.
        static::updating(function (Employer $employer): void {
            if ($employer->isDirty('user_id')) {
                $employer->login_removed = $employer->user_id === null;
            }
        });

        // Someone who moves away no longer heads the unit or department they left.
        static::saved(function (Employer $employer): void {
            if ($employer->wasRecentlyCreated || ! $employer->wasChanged(['unit_id', 'department_id'])) {
                return;
            }

            Unit::query()->where('head_employer_id', $employer->id)->where('id', '!=', $employer->unit_id ?? 0)
                ->get()->each(fn (Unit $unit) => $unit->update(['head_employer_id' => null]));

            Department::query()->where('head_employer_id', $employer->id)
                ->when($employer->unit_id === null, fn (Builder $query) => $query->where('id', '!=', $employer->department_id ?? 0))
                ->get()->each(fn (Department $department) => $department->update(['head_employer_id' => null]));
        });

        static::saved(function (Employer $employer): void {
            if (! $employer->wasRecentlyCreated && ! $employer->wasChanged(['position_id', 'unit_id', 'department_id', 'ministry_id', 'employment_status_id', 'manager_id', 'manager_set_manually'])) {
                return;
            }

            $managers = app(DefaultManagerService::class);
            $managers->sync($employer);

            // Others may report to this post: re-check everyone following a default in the ministries involved.
            if ($employer->wasRecentlyCreated || $employer->wasChanged(['position_id', 'unit_id', 'department_id', 'ministry_id', 'employment_status_id'])) {
                $managers->syncMinistries([$employer->ministry_id, $employer->getOriginal('ministry_id')]);
            }
        });

        static::saved(function (Employer $employer): void {
            if (! $employer->wasChanged(['position_id', 'user_id', 'employment_status_id', 'email']) && ! $employer->wasRecentlyCreated) {
                return;
            }

            $access = app(PositionAccessService::class);
            $access->syncEmployer($employer);

            $previousUserId = $employer->getOriginal('user_id');

            if ($employer->wasChanged('user_id') && $previousUserId && $previousUser = User::find($previousUserId)) {
                $access->syncUser($previousUser);
            }
        });
    }

    /** The admin login of this employee, if they have one. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Employees whose duties this employee currently covers through an acting appointment.
     *
     * @return array<int, int>
     */
    public function coveredEmployerIds(): array
    {
        return EmploymentAction::query()
            ->where('employer_id', $this->id)
            ->where('type', EmploymentActionType::Acting)
            ->where('status', EmploymentActionStatus::InEffect)
            ->whereNotNull('acting_for_employer_id')
            ->pluck('acting_for_employer_id')
            ->unique()
            ->values()
            ->all();
    }

    /** The acting appointment currently in effect, if any. */
    public function activeActing()
    {
        return $this->hasOne(EmploymentAction::class)
            ->where('type', EmploymentActionType::Acting)
            ->where('status', EmploymentActionStatus::InEffect);
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function isOnProbation()
    {
        return $this->probation_period_start_date
            && $this->probation_period_end_date
            && now()->between($this->probation_period_start_date, $this->probation_period_end_date);
    }

    public function isContractExpired()
    {
        return $this->contract_expiry_date && today()->isAfter($this->contract_expiry_date);
    }

    public function employerShifts()
    {
        return $this->hasMany(EmployerShift::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function getFilamentAvatarUrl(): ?string
    {
        if ($this->profile_picture) {
            return '/storage/'.$this->profile_picture;
        }

        return null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function roles()
    {
        return $this->morphToMany(Role::class, 'model', 'model_has_roles', 'model_id', 'role_id');
    }

    public function getFilamentName(): string
    {
        return $this->getTranslation('full_name', app()->getLocale())
            ?: $this->getTranslation('full_name', 'en');
    }

    public function activities()
    {
        return $this->morphMany(Activity::class, 'causer');
    }
}
