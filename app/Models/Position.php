<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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
        'created_by',
        'updated_by',
    ];

    /** Pay template (allowances and deductions) for whoever holds or acts in this position. */
    public function salaryStructure(): BelongsTo
    {
        return $this->belongsTo(SalaryStructure::class);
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
