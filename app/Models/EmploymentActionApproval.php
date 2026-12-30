<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\ApproverType;
use App\Enums\RoleScope;
use App\Models\Concerns\HasActivityLogging;
use App\Services\RoleApprovers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role;

class EmploymentActionApproval extends Model
{
    use HasActivityLogging;

    protected $fillable = [
        'employment_action_id',
        'step',
        'name',
        'approver_type',
        'role_id',
        'role_scope',
        'ministry_id',
        'department_id',
        'user_id',
        'manager_employer_id',
        'status',
        'action_by_user_id',
        'action_by_employer_id',
        'action_at',
        'comment',
    ];

    protected function casts(): array
    {
        return [
            'approver_type' => ApproverType::class,
            'status' => ApprovalStatus::class,
            'action_at' => 'datetime',
            'role_scope' => RoleScope::class,
            'step' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('employment');
    }

    public function employmentAction(): BelongsTo
    {
        return $this->belongsTo(EmploymentAction::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'manager_employer_id');
    }

    public function actionByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'action_by_user_id');
    }

    public function actionByEmployer(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'action_by_employer_id');
    }

    /** Who this step is waiting on, in words. */
    public function approverLabel(): string
    {
        return match ($this->approver_type) {
            ApproverType::DirectManager => 'Direct manager'.($this->manager ? ': '.$this->manager->getTranslation('full_name', 'en') : ''),
            ApproverType::Role => 'Role: '.($this->role?->name ?? 'deleted role').$this->rolePlaceLabel(),
            ApproverType::User => 'User: '.($this->user?->name ?? 'deleted user'),
        };
    }

    /** @return array<string, mixed> The role approver, in the form RoleApprovers works with. */
    public function roleStep(): array
    {
        return $this->only(['role_id', 'role_scope', 'ministry_id', 'department_id']);
    }

    /** Where the role holder must work, and a warning when nobody there has the role. */
    private function rolePlaceLabel(): string
    {
        $approvers = app(RoleApprovers::class);
        $place = $approvers->placeName($this->roleStep());

        if ($place === null) {
            return '';
        }

        $nobody = $this->status === ApprovalStatus::Pending && $approvers->usersFor($this->roleStep())->isEmpty();

        return ' · '.$place.($nobody ? ' (nobody there has this role; a super admin can decide)' : '');
    }

    public function decidedByLabel(): ?string
    {
        return $this->actionByUser?->name ?? $this->actionByEmployer?->getTranslation('full_name', 'en');
    }
}
