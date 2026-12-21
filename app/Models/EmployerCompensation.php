<?php

namespace App\Models;

use App\Enums\CompensationReason;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Support\LogOptions;

class EmployerCompensation extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('employee');
    }

    protected static function booted(): void
    {
        static::created(function ($compensation) {
            DB::transaction(function () use ($compensation) {
                static::where('employer_id', $compensation->employer_id)
                    ->whereNull('effective_to')
                    ->where('id', '!=', $compensation->id)
                    ->lockForUpdate()
                    ->get();

                static::where('employer_id', $compensation->employer_id)
                    ->whereNull('effective_to')
                    ->where('id', '!=', $compensation->id)
                    ->update(['effective_to' => $compensation->effective_from->subDay()]);
            });
        });
    }

    protected $table = 'employer_compensation';

    protected $fillable = [
        'employer_id',
        'salary_structure_id',
        'currency_code',
        'basic_salary',
        'effective_from',
        'effective_to',
        'salary_scale_id',
        'salary_grade',
        'salary_step',
        'change_reason',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'salary_step' => 'integer',
        'change_reason' => CompensationReason::class,
    ];

    public function employer()
    {
        return $this->belongsTo(Employer::class);
    }

    public function salaryScale()
    {
        return $this->belongsTo(SalaryScale::class);
    }

    public function salaryStructure()
    {
        return $this->belongsTo(SalaryStructure::class);
    }
}
