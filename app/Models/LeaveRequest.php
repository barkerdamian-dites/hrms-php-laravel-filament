<?php

namespace App\Models;

use App\Enums\ApprovalStatus;
use App\Enums\LeaveRequestDayPart;
use App\Enums\LeaveRequestStatus;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Services\LeaveBalanceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Support\LogOptions;

class LeaveRequest extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('leave');
    }

    protected static function booted(): void
    {
        static::creating(function (LeaveRequest $request) {
            $request->status ??= LeaveRequestStatus::Draft->value;
        });

        static::deleting(function (LeaveRequest $request) {
            if ($request->status === LeaveRequestStatus::FinalApproved->value) {
                app(LeaveBalanceService::class)->reverseForRequest($request);
            }
        });

        static::saving(function (LeaveRequest $request) {
            if ($request->start_at && $request->end_at) {
                $overlap = static::where('employer_id', $request->employer_id)
                    ->whereNotIn('status', ['CANCELLED', 'REJECTED'])
                    ->where('start_at', '<=', $request->end_at)
                    ->where('end_at', '>=', $request->start_at)
                    ->when($request->exists, fn ($q) => $q->where('id', '!=', $request->id))
                    ->exists();

                if ($overlap) {
                    throw ValidationException::withMessages([
                        'start_at' => 'This employee already has a leave request overlapping this period.',
                    ]);
                }
            }

            $original = $request->getOriginal('status');
            $new = $request->status;

            if ($original === $new) {
                return;
            }

            $allowed = [
                null => [LeaveRequestStatus::Draft->value, LeaveRequestStatus::Submitted->value],
                ...LeaveRequestStatus::transitions(),
            ];

            if (array_key_exists($original, $allowed) && ! in_array($new, $allowed[$original])) {
                throw ValidationException::withMessages([
                    'status' => 'Cannot transition from '.($original ?? 'new')." to {$new}.",
                ]);
            }

            $now = now();

            match ($new) {
                LeaveRequestStatus::Submitted->value => $request->submitted_at = $request->submitted_at ?? $now,
                LeaveRequestStatus::FinalApproved->value => $request->approved_at = $now,
                LeaveRequestStatus::Rejected->value => $request->rejected_at = $now,
                LeaveRequestStatus::Cancelled->value => $request->canceled_at = $now,
                default => null,
            };
        });
    }

    protected $fillable = [
        'employer_id',
        'ministry_id',
        'leave_type_id',
        'policy_id',
        'start_at',
        'end_at',
        'duration_minutes',
        'duration_days',
        'day_part',
        'reason',
        'attachment_path',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'day_part' => LeaveRequestDayPart::class,
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
        'canceled_at' => 'datetime',
    ];

    public function employer()
    {
        return $this->belongsTo(Employer::class);
    }

    public function ministry()
    {
        return $this->belongsTo(Ministry::class);
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class);
    }

    public function policy()
    {
        return $this->belongsTo(LeavePolicy::class);
    }

    public function approvals()
    {
        return $this->hasMany(LeaveRequestApproval::class);
    }

    /** The first step still waiting for a decision. */
    public function currentApproval(): ?LeaveRequestApproval
    {
        return $this->approvals()->where('status', ApprovalStatus::Pending)->orderBy('step')->first();
    }

    public function statusses(): array
    {
        return LeaveRequestStatus::labels();
    }
}
