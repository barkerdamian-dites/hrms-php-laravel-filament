<?php

namespace App\Models\Concerns;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For records placed in a ministry, department and optionally a unit. A unit belongs to one department, so choosing
 * a unit sets the department and ministry, and moving to another department leaves the unit.
 */
trait BelongsToUnit
{
    public static function bootBelongsToUnit(): void
    {
        static::saving(function (Model $record): void {
            if (! $record->unit_id || ! $record->isDirty(['unit_id', 'department_id'])) {
                return;
            }

            $unit = Unit::with('department')->find($record->unit_id);

            if ($unit && $record->isDirty('unit_id')) {
                $record->department_id = $unit->department_id;
                $record->ministry_id = $unit->department->ministry_id;
            } elseif ($unit?->department_id !== (int) $record->department_id) {
                $record->unit_id = null;
            }
        });
    }

    /** Empty for posts directly under the department or ministry. */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
