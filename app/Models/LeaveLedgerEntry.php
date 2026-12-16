<?php

namespace App\Models;

use App\Enums\LeaveLedgerEntryType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Support\LogOptions;

// Ledger = Transaction History
class LeaveLedgerEntry extends Model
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
        'leave_request_id',
        'entry_type',
        'amount_minutes',
        'occurred_on',
        'note',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'entry_type' => LeaveLedgerEntryType::class,
        'occurred_on' => 'date',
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

    public function leaveRequest()
    {
        return $this->belongsTo(LeaveRequest::class);
    }

    public function entryTypes()
    {
        return LeaveLedgerEntryType::labels();
    }
}
