<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalaryScalePoint extends Model
{
    protected $fillable = [
        'salary_scale_id',
        'grade',
        'step',
        'amount',
    ];

    protected function casts(): array
    {
        return [
            'step' => 'integer',
            'amount' => 'decimal:2',
        ];
    }

    public function scale(): BelongsTo
    {
        return $this->belongsTo(SalaryScale::class, 'salary_scale_id');
    }
}
