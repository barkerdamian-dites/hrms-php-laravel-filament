<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

class Shift extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;
    use HasTranslations;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('organization');
    }

    public array $translatable = ['name'];

    protected $fillable = [
        'ministry_id', 'code', 'name', 'start_time', 'end_time', 'days_of_week',
    ];

    protected $casts = [
        'days_of_week' => 'array',
    ];

    public function ministry()
    {
        return $this->belongsTo(Ministry::class);
    }

    public function employerShifts()
    {
        return $this->hasMany(EmployerShift::class);
    }
}
