<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

class LeaveType extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;
    use HasTranslations;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('leave');
    }

    public array $translatable = ['name', 'description'];

    protected $fillable = [
        'name',
        'description',
        'is_system',
        'is_paid',
        'document_type',
        'default_unit',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_system' => 'boolean',
        'is_paid' => 'boolean',
    ];

    /** Annual (vacation) leave, recognised by its English name. */
    public function isAnnual(): bool
    {
        return (bool) preg_match('/annual|vacation/i', $this->getTranslation('name', 'en'));
    }

    public function defaultUnits()
    {
        return [
            'HOUR' => 'Hour',
            'DAY' => 'Day',
        ];
    }
}
