<?php

namespace App\Models;

use App\Enums\CompensationReason;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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

    /**
     * Not ended yet, including temporary pay with an end date such as an acting salary.
     *
     * @param  Builder<EmployerCompensation>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->where(fn (Builder $running) => $running->whereNull('effective_to')->orWhereDate('effective_to', '>=', today()));
    }

    /**
     * The one being paid today, or the next one to start.
     *
     * @param  Collection<int, EmployerCompensation>  $running
     */
    public static function current(Collection $running): ?self
    {
        $running = $running->sortBy([['effective_from', 'asc'], ['id', 'asc']]);

        return $running->last(fn (self $compensation): bool => $compensation->effective_from->lte(today())) ?? $running->first();
    }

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
