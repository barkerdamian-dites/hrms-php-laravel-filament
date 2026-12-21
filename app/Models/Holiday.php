<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/** A public holiday: a day off for every government worker. */
class Holiday extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;
    use HasTranslations;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('leave');
    }

    protected $fillable = [
        'date',
        'name',
        'created_by',
        'updated_by',
    ];

    public array $translatable = ['name'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }

    /** @return array<int, string> Holiday dates (Y-m-d) between two days, inclusive. */
    public static function datesBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        return static::query()
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->pluck('date')
            ->map(fn (CarbonInterface $date): string => $date->format('Y-m-d'))
            ->all();
    }
}
