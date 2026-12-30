<?php

namespace App\Models;

use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Enums\RoleScope;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Services\RoleApprovers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role;

class LeavePolicy extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('leave');
    }

    protected $fillable = [
        'ministry_id',
        'leave_type_id',
        'accrual_enabled',
        'accrual_rate',
        'accrual_unit',
        'accrual_start_rule',
        'accrual_start_month_day',
        'annual_cap',
        'carryover_enabled',
        'carryover_cap',
        'carryover_expiry_date',
        'allow_hourly',
        'allow_half_day',
        'min_request_unit_minutes',
        'requires_approval',
        'final_approver',
        'final_role_id',
        'final_role_scope',
        'final_position_id',
        'final_ministry_id',
        'final_department_id',
        'final_unit_id',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'accrual_enabled' => 'boolean',
        'carryover_enabled' => 'boolean',
        'allow_hourly' => 'boolean',
        'allow_half_day' => 'boolean',
        'requires_approval' => 'boolean',
        // carryover_expiry_date is stored as "MM-DD" string, not a full date
        'accrual_unit' => LeaveAccrualUnit::class,
        'accrual_start_rule' => LeaveAccrualStartRule::class,
    ];

    /**
     * Policies that apply to employees of a ministry: its own policy for a leave type when it has one,
     * otherwise the government-wide policy.
     *
     * @return Collection<int, LeavePolicy>
     */
    public static function forMinistry(?int $ministryId): Collection
    {
        return static::query()
            ->where(fn ($query) => $query->whereNull('ministry_id')->when($ministryId, fn ($query) => $query->orWhere('ministry_id', $ministryId)))
            ->orderByRaw('ministry_id is null')
            ->get()
            ->unique('leave_type_id')
            ->values();
    }

    /** The chain stops at the head of the employee's department, or ministry when they have none. */
    public const FINAL_UNIT_HEAD = 'unit_head';

    /** Anyone with a role gives final approval. */
    public const FINAL_ROLE = 'role';

    /** Whoever holds a position gives final approval: in the employee's own ministry, or in a named ministry, department or unit. */
    public const FINAL_POSITION = 'position';

    /** The policy for one leave type that applies to an employee of the ministry. */
    public static function resolveFor(?int $ministryId, int $leaveTypeId): ?LeavePolicy
    {
        return static::query()
            ->where('leave_type_id', $leaveTypeId)
            ->where(fn ($query) => $query->whereNull('ministry_id')->when($ministryId, fn ($query) => $query->orWhere('ministry_id', $ministryId)))
            ->orderByRaw('ministry_id is null')
            ->first();
    }

    /** Whether this policy applies to all of government rather than one ministry. */
    public function isGovernmentWide(): bool
    {
        return $this->ministry_id === null;
    }

    /**
     * The final approval step for an employee's request, after their own chain, or null when the chain
     * stops at the head of their department or ministry.
     *
     * @return array<string, mixed>|null
     */
    public function finalStepFor(Employer $employee): ?array
    {
        return match ($this->final_approver) {
            self::FINAL_ROLE => $this->final_role_id ? app(RoleApprovers::class)->place([
                'type' => 'role',
                'role_id' => $this->final_role_id,
                ...($this->finalRoleScope() === RoleScope::Anyone ? [] : ['role_scope' => $this->finalRoleScope()->value]),
            ], $employee->ministry_id, $employee->department_id) : null,
            self::FINAL_POSITION => $this->final_position_id ? [
                'type' => 'position',
                'position_id' => $this->final_position_id,
                'unit_id' => $this->final_ministry_id && $this->final_department_id ? $this->final_unit_id : null,
                'department_id' => $this->final_ministry_id ? $this->final_department_id : null,
                'ministry_id' => $this->final_ministry_id ?? $employee->ministry_id,
            ] : null,
            default => null,
        };
    }

    private function finalRoleScope(): RoleScope
    {
        return RoleScope::of($this->final_role_scope);
    }

    /** Who gives final approval, in words. */
    public function finalApproverLabel(): string
    {
        return match ($this->final_approver) {
            self::FINAL_ROLE => $this->finalRole ? Str::headline($this->finalRole->name).match ($this->finalRoleScope()) {
                RoleScope::Ministry => ' · employee\'s ministry',
                RoleScope::Department => ' · employee\'s department',
                default => '',
            } : 'Role not chosen',
            self::FINAL_POSITION => ($this->finalPosition?->getTranslation('name', 'en') ?? 'Position not chosen')
                .' · '.($this->finalUnit?->displayName() ?? $this->finalDepartment?->displayName() ?? $this->finalMinistry?->displayName() ?? 'employee\'s ministry'),
            default => 'Head of department',
        };
    }

    public function finalRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'final_role_id');
    }

    public function finalPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'final_position_id');
    }

    public function finalMinistry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class, 'final_ministry_id');
    }

    public function finalDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'final_department_id');
    }

    public function finalUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'final_unit_id');
    }

    public function ministry()
    {
        return $this->belongsTo(Ministry::class);
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function accuralUnits()
    {
        return LeaveAccrualUnit::labels();
    }

    public function accuralStartRules()
    {
        return LeaveAccrualStartRule::labels();
    }
}
