<?php

namespace App\Models;

use App\Enums\ScaleAmountPeriod;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;

class SalaryScale extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    protected $fillable = [
        'name',
        'currency_code',
        'amount_period',
        'effective_from',
        'max_step',
        'salary_structure_id',
        'notes',
        'applied_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'amount_period' => ScaleAmountPeriod::class,
            'max_step' => 'integer',
            'applied_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('payroll');
    }

    public function points(): HasMany
    {
        return $this->hasMany(SalaryScalePoint::class);
    }

    public function salaryStructure(): BelongsTo
    {
        return $this->belongsTo(SalaryStructure::class);
    }

    /** The scale in force on the given day: the one with the latest start on or before it. */
    public static function inForceOn(CarbonInterface $date): ?self
    {
        return static::query()
            ->whereDate('effective_from', '<=', $date)
            ->latest('effective_from')
            ->latest('id')
            ->first();
    }

    public function amountFor(?string $grade, ?int $step): ?float
    {
        if ($grade === null || $step === null) {
            return null;
        }

        $amount = $this->points()->where('grade', $grade)->where('step', $step)->value('amount');

        return $amount === null ? null : (float) $amount;
    }

    /** The monthly basic salary for a grade and step: a twelfth of the amount when the scale lists annual salaries. */
    public function monthlyAmountFor(?string $grade, ?int $step): ?float
    {
        $amount = $this->amountFor($grade, $step);

        return $amount === null ? null : ($this->amount_period ?? ScaleAmountPeriod::Annual)->toMonthly($amount);
    }

    /** @return array<int, string> Grades in the order they were entered. */
    public function grades(): array
    {
        return $this->points()
            ->orderBy('id')
            ->pluck('grade')
            ->unique()
            ->values()
            ->all();
    }

    /** @return array<string, array<int, float>> grade => [step => amount] */
    public function matrix(): array
    {
        $matrix = [];

        foreach ($this->points()->orderBy('id')->get() as $point) {
            $matrix[$point->grade][$point->step] = (float) $point->amount;
        }

        foreach ($matrix as &$steps) {
            ksort($steps);
        }

        return $matrix;
    }
}
