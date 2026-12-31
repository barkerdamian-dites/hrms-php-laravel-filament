<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Models\Concerns\HasHeadOfEstimates;
use App\Services\DefaultManagerService;
use Database\Factories\DepartmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

class Department extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<DepartmentFactory> */
    use HasFactory;

    use HasHeadOfEstimates;
    use HasTranslations;

    public array $translatable = ['name'];

    protected $fillable = [
        'ministry_id',
        'name',
        'head_employer_id',
        'head_of_estimates',
        'created_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::updated(function (Department $department): void {
            if ($department->wasChanged('head_employer_id')) {
                app(DefaultManagerService::class)->syncMinistries([$department->ministry_id]);
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('organization');
    }

    public function displayName(?string $locale = null): string
    {
        return $this->getTranslation('name', $locale ?? app()->getLocale())
            ?: $this->getTranslation('name', 'en');
    }

    /** @return array<int, self|Ministry|null> */
    protected function headOfEstimatesPlaces(): array
    {
        return [$this, $this->ministry];
    }

    public function ministry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class);
    }

    /** Only when chosen by hand; otherwise DefaultManagerService works out the head from the reporting lines. */
    public function head(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'head_employer_id');
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function employers(): HasMany
    {
        return $this->hasMany(Employer::class);
    }

    public function jobPositions(): HasMany
    {
        return $this->hasMany(JobPosition::class);
    }

    /**
     * Move the department, with its units, employees and job openings, under another ministry.
     *
     * Employees follow their department because leave policies, holidays,
     * shifts and payroll are all scoped to the ministry.
     */
    public function moveToMinistry(Ministry $ministry): void
    {
        if ($this->ministry_id === $ministry->id) {
            return;
        }

        DB::transaction(function () use ($ministry): void {
            $this->update(['ministry_id' => $ministry->id]);
            $this->employers()->update(['ministry_id' => $ministry->id]);
            $this->jobPositions()->update(['ministry_id' => $ministry->id]);
        });
    }

    /** Whether the department can be removed without leaving units or staff behind. */
    public function isDeletable(): bool
    {
        return ! $this->units()->exists() && ! $this->employers()->exists();
    }
}
