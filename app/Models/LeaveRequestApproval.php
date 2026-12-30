<?php

namespace App\Models;

use App\Enums\ApprovalRole;
use App\Enums\ApprovalStatus;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Services\LeaveApprovalService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Support\LogOptions;

class LeaveRequestApproval extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('leave');
    }

    protected static function booted(): void
    {
        static::saving(function (LeaveRequestApproval $approval) {
            $original = $approval->getOriginal('status');
            $new = $approval->status;

            if ($original === $new) {
                return;
            }

            $decided = in_array($new instanceof ApprovalStatus ? $new : ApprovalStatus::tryFrom((string) $new), [ApprovalStatus::Approved, ApprovalStatus::Rejected, ApprovalStatus::Skipped], true);

            if ($decided && ! $approval->action_by_user_id && ! $approval->action_by_employer_id) {
                $approval->action_by_user_id = Auth::guard('web')->id();
            }

            if ($decided && ! $approval->action_at) {
                $approval->action_at = now();
            }
        });
    }

    protected $fillable = [
        'leave_request_id',
        'step',
        'name',
        'role',
        'approver_type',
        'position_id',
        'department_id',
        'unit_id',
        'ministry_id',
        'role_id',
        'role_scope',
        'assigned_to_user_id',
        'manager_employer_id',
        'action_by_user_id',
        'action_by_employer_id',
        'action_at',
        'status',
        'comment',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'role' => ApprovalRole::class,
        'status' => ApprovalStatus::class,
        'action_at' => 'datetime',
    ];

    public function leaveRequest()
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function assignedToUser()
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    public function actionByUser()
    {
        return $this->belongsTo(User::class, 'action_by_user_id');
    }

    /** The manager a manager step waits on. */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'manager_employer_id');
    }

    public function actionByEmployer(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'action_by_employer_id');
    }

    /** Who decides this step, in words. */
    public function approverLabel(): string
    {
        return app(LeaveApprovalService::class)->approverLabel($this);
    }
}
