<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Services\DefaultManagerService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

class Position extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;
    use HasTranslations;

    public array $translatable = ['name'];

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('organization');
    }

    protected $fillable = [
        'name',
        'default_salary_grade',
        'salary_structure_id',
        'reports_to_position_id',
        'created_by',
        'updated_by',
    ];

    /** The position this one reports to: its holder is the default manager of this position's holders. */
    public function reportsTo(): BelongsTo
    {
        return $this->belongsTo(Position::class, 'reports_to_position_id');
    }

    protected static function booted(): void
    {
        static::saved(function (Position $position): void {
            if ($position->wasChanged('reports_to_position_id') || ($position->wasRecentlyCreated && $position->reports_to_position_id)) {
                app(DefaultManagerService::class)->syncAll();
            }
        });
    }

    /** Pay template (deductions) for whoever holds or acts in this position. */
    public function salaryStructure(): BelongsTo
    {
        return $this->belongsTo(SalaryStructure::class);
    }

    /** Allowances everyone in this position is entitled to. */
    public function allowances(): HasMany
    {
        return $this->hasMany(PositionAllowance::class);
    }

    /** Access roles held by whoever holds or acts in this position. */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(config('permission.models.role'), 'position_role');
    }

    public function employers()
    {
        return $this->hasMany(Employer::class);
    }
}
