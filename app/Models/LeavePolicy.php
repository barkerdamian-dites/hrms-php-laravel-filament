<?php

namespace App\Models;

use App\Enums\LeaveAccrualStartRule;
use App\Enums\LeaveAccrualUnit;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Spatie\Activitylog\Support\LogOptions;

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
