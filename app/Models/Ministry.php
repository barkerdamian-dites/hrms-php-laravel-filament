<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Models\Concerns\HasHeadOfEstimates;
use Database\Factories\MinistryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A ministry, or the Governor's Office at the top of the government structure.
 *
 * The Governor's Office is stored as the one ministry flagged `is_governor_office`,
 * so it can own departments, staff, leave policies and payroll like any ministry.
 */
class Ministry extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<MinistryFactory> */
    use HasFactory;

    use HasHeadOfEstimates;
    use HasTranslations;

    public array $translatable = ['name', 'address'];

    protected $fillable = [
        'name',
        'address',
        'head_of_estimates',
        'is_governor_office',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_governor_office' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('organization');
    }

    public static function governorOffice(): self
    {
        return static::query()->where('is_governor_office', true)->firstOrFail();
    }

    /** Ministries only, without the Governor's Office. */
    #[Scope]
    protected function ministriesOnly(Builder $query): void
    {
        $query->where('is_governor_office', false);
    }

    /** The Governor's Office first, then ministries alphabetically by English name. */
    #[Scope]
    protected function hierarchyOrder(Builder $query): void
    {
        $query->orderByDesc('is_governor_office')->orderBy('name->en');
    }

    public function displayName(?string $locale = null): string
    {
        return $this->getTranslation('name', $locale ?? app()->getLocale())
            ?: $this->getTranslation('name', 'en');
    }

    /** @return array<int, self> */
    protected function headOfEstimatesPlaces(): array
    {
        return [$this];
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function employers(): HasMany
    {
        return $this->hasMany(Employer::class);
    }

    /** Whether the record can be removed without orphaning structure or staff. */
    public function isDeletable(): bool
    {
        return ! $this->is_governor_office
            && ! $this->departments()->exists()
            && ! $this->employers()->exists();
    }
}
