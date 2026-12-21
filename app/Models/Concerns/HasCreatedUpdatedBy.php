<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Records which admin login created and last changed the model. Employee-portal sessions (the employer guard)
 * are not admin logins, so they leave these columns alone.
 */
trait HasCreatedUpdatedBy
{
    public static function bootHasCreatedUpdatedBy(): void
    {
        static::creating(function ($model) {
            if (! $model->isDirty('created_by') && Auth::guard('web')->check()) {
                $model->created_by = Auth::guard('web')->id();
            }

            if (! $model->isDirty('updated_by') && Auth::guard('web')->check()) {
                $model->updated_by = Auth::guard('web')->id();
            }
        });

        static::updating(function ($model) {
            if (! $model->isDirty('updated_by') && Auth::guard('web')->check()) {
                $model->updated_by = Auth::guard('web')->id();
            }
        });
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
