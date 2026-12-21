<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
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
        'created_by',
        'updated_by',
    ];

    public function employers()
    {
        return $this->hasMany(Employer::class);
    }
}
