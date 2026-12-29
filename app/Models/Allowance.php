<?php

namespace App\Models;

use App\Enums\AllowanceIcon;
use App\Enums\SalaryCalculationType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\AllowanceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A kind of allowance (housing, transport…) with its usual amount. Who gets it is set on positions and employees.
 */
class Allowance extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<AllowanceFactory> */
    use HasFactory;

    use HasTranslations;

    public array $translatable = ['name'];

    protected $fillable = [
        'name',
        'icon',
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
            'icon' => AllowanceIcon::class,
            'calculation_type' => SalaryCalculationType::class,
            'value' => 'float',
        ];
    }

    /** @return HasMany<PositionAllowance, $this> */
    public function positionAllowances(): HasMany
    {
        return $this->hasMany(PositionAllowance::class);
    }

    /** @return HasMany<EmployerAllowance, $this> */
    public function employerAllowances(): HasMany
    {
        return $this->hasMany(EmployerAllowance::class);
    }

    public function isInUse(): bool
    {
        return $this->positionAllowances()->exists() || $this->employerAllowances()->exists();
    }
}
