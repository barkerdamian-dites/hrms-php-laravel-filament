<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\EmploymentActionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An acting appointment, promotion, demotion, transfer, suspension or termination,
 * approved through an {@see ApprovalWorkflow} and then applied on its start date.
 */
class EmploymentAction extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<EmploymentActionFactory> */
    use HasFactory;

    protected $fillable = [
        'employer_id',
        'type',
        'status',
        'reference_no',
        'effective_from',
        'effective_to',
        'reason',
        'to_ministry_id',
        'to_department_id',
        'to_unit_id',
        'to_position_id',
        'acting_for_employer_id',
        'salary_structure_id',
        'currency_code',
        'basic_salary',
        'pay_percentage',
        'salary_grade',
        'salary_step',
        'from_ministry_id',
        'from_department_id',
        'from_unit_id',
        'from_position_id',
        'from_employment_status_id',
        'previous_compensation_id',
        'decided_at',
        'applied_at',
        'reverted_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => EmploymentActionType::class,
            'status' => EmploymentActionStatus::class,
            'effective_from' => 'date',
            'effective_to' => 'date',
            'basic_salary' => 'decimal:2',
            'pay_percentage' => 'integer',
            'salary_step' => 'integer',
            'decided_at' => 'datetime',
            'applied_at' => 'datetime',
            'reverted_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('employment');
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(EmploymentActionApproval::class)->orderBy('step');
    }

    public function toMinistry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class, 'to_ministry_id');
    }

    public function toDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'to_department_id');
    }

    public function toUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'to_unit_id');
    }

    public function toPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'to_position_id');
    }

    /** Whose duties an acting appointment covers: approvals sent to them can also be decided by the acting employee. */
    public function actingFor(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'acting_for_employer_id');
    }

    public function fromMinistry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class, 'from_ministry_id');
    }

    public function fromDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'from_department_id');
    }

    public function fromUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'from_unit_id');
    }

    public function fromPosition(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'from_position_id');
    }

    /** What the employee was paid when the action started. */
    public function previousCompensation(): BelongsTo
    {
        return $this->belongsTo(EmployerCompensation::class, 'previous_compensation_id');
    }

    public function salaryStructure(): BelongsTo
    {
        return $this->belongsTo(SalaryStructure::class);
    }

    /** The step waiting for a decision, if the action is still awaiting approval. */
    public function currentApproval(): ?EmploymentActionApproval
    {
        if ($this->status !== EmploymentActionStatus::Pending) {
            return null;
        }

        return $this->approvals->firstWhere('status', ApprovalStatus::Pending);
    }

    public function summary(): string
    {
        return $this->type->label().' · '.$this->employer?->getTranslation('full_name', 'en');
    }
}
