<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Models\Concerns\HasHeadOfEstimates;
use App\Services\DefaultManagerService;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A team inside a department. It may have a head, whose direct supervisor is the head of the department.
 */
class Unit extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<UnitFactory> */
    use HasFactory;

    use HasHeadOfEstimates;
    use HasTranslations;

    public array $translatable = ['name'];

    protected $fillable = [
        'department_id',
        'name',
        'head_employer_id',
        'head_of_estimates',
        'created_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::saved(function (Unit $unit): void {
            if (! $unit->wasChanged('head_employer_id') && ! ($unit->wasRecentlyCreated && $unit->head_employer_id)) {
                return;
            }

            // The head is always a member of the unit.
            $head = $unit->head_employer_id ? Employer::find($unit->head_employer_id) : null;

            if ($head && $head->unit_id !== $unit->id) {
                $head->update(['unit_id' => $unit->id]);
            }

            app(DefaultManagerService::class)->syncMinistries([$unit->department()->value('ministry_id')]);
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

    /** @return array<int, self|Department|Ministry|null> */
    protected function headOfEstimatesPlaces(): array
    {
        return [$this, $this->department, $this->department?->ministry];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** Optional. Without one, the unit's staff report straight to the department. */
    public function head(): BelongsTo
    {
        return $this->belongsTo(Employer::class, 'head_employer_id');
    }

    public function employers(): HasMany
    {
        return $this->hasMany(Employer::class);
    }

    public function jobPositions(): HasMany
    {
        return $this->hasMany(JobPosition::class);
    }

    /** The head, unless the post is empty or they are suspended or have left. */
    public function activeHead(): ?Employer
    {
        return $this->head()->ableToManage()->first();
    }

    /** Move the unit, with its employees and job openings, to another department (possibly in another ministry). */
    public function moveToDepartment(Department $department): void
    {
        if ($this->department_id === $department->id) {
            return;
        }

        $previousMinistryId = $this->department()->value('ministry_id');

        DB::transaction(function () use ($department): void {
            $place = ['department_id' => $department->id, 'ministry_id' => $department->ministry_id];

            $this->update(['department_id' => $department->id]);
            $this->employers()->update($place);
            $this->jobPositions()->update($place);
        });

        $this->unsetRelation('department');
        app(DefaultManagerService::class)->syncMinistries([$previousMinistryId, $department->ministry_id]);
    }

    /** Whether the unit can be removed without leaving staff behind. */
    public function isDeletable(): bool
    {
        return ! $this->employers()->exists();
    }
}
