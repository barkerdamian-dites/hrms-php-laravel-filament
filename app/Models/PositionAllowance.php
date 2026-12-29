<?php

namespace App\Models;

use App\Enums\SalaryCalculationType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An allowance everyone in a position is entitled to.
 */
class PositionAllowance extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    protected $fillable = [
        'position_id',
        'allowance_id',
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
            'calculation_type' => SalaryCalculationType::class,
            'value' => 'float',
        ];
    }

    /** @return BelongsTo<Position, $this> */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    /** @return BelongsTo<Allowance, $this> */
    public function allowance(): BelongsTo
    {
        return $this->belongsTo(Allowance::class);
    }
}
