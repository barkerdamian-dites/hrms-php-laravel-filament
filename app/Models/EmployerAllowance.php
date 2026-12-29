<?php

namespace App\Models;

use App\Enums\SalaryCalculationType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Where one employee differs from their position: a different amount, an extra allowance, or one turned off.
 */
class EmployerAllowance extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    protected $fillable = [
        'employer_id',
        'allowance_id',
        'is_excluded',
        'calculation_type',
        'value',
        'created_by',
        'updated_by',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('payroll');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_excluded' => 'boolean',
            'calculation_type' => SalaryCalculationType::class,
            'value' => 'float',
        ];
    }

    /** @return BelongsTo<Employer, $this> */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    /** @return BelongsTo<Allowance, $this> */
    public function allowance(): BelongsTo
    {
        return $this->belongsTo(Allowance::class);
    }
}
