<?php

namespace App\Models;

use App\Enums\ApplicantStatus;
use App\Enums\ApprovalStatus;
use App\Models\Concerns\HasActivityLogging;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;

/** One stage of an application's hiring workflow, copied from the workflow when the application came in. */
class ApplicantApproval extends Model
{
    use HasActivityLogging;

    protected $fillable = [
        'applicant_id',
        'step',
        'name',
        'applicant_status',
        'is_shortlisted',
        'approver_type',
        'position_id',
        'ministry_id',
        'department_id',
        'unit_id',
        'employer_id',
        'role_id',
        'role_scope',
        'status',
        'action_by_user_id',
        'action_by_employer_id',
        'action_at',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'step' => 'integer',
            'is_shortlisted' => 'boolean',
            'applicant_status' => ApplicantStatus::class,
            'status' => ApprovalStatus::class,
            'action_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('recruitment');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function actionByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'action_by_user_id');
    }

    public function actionByEmployer(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'action_by_employer_id');
    }

    /** @return array<string, mixed> The approver, in the form LeaveApprovalChain works with. */
    public function approverStep(): array
    {
        return [
            'type' => $this->approver_type,
            ...$this->only(['position_id', 'ministry_id', 'department_id', 'unit_id', 'employer_id', 'role_id', 'role_scope']),
        ];
    }

    public function decidedByLabel(): ?string
    {
        return $this->actionByUser?->name ?? $this->actionByEmployer?->getTranslation('full_name', 'en');
    }
}
