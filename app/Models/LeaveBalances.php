<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Support\LogOptions;

// Balance = Current Snapshot
class LeaveBalances extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('leave');
    }

    protected $fillable = [
        'employer_id',
        'ministry_id',
        'leave_type_id',
        'balance_minutes',
        'balance_days',
        'as_of',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'as_of' => 'datetime',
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
}
