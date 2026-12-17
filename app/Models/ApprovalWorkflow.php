<?php

namespace App\Models;

use App\Enums\EmploymentActionType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\ApprovalWorkflowFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An ordered approval chain for one employment action type, for one ministry or for all of them.
 */
class ApprovalWorkflow extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<ApprovalWorkflowFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'action_type',
        'ministry_id',
        'is_active',
        'description',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'action_type' => EmploymentActionType::class,
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('employment');
    }

    public function ministry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class);
    }

    public function steps(): HasMany
    {
        return $this->hasMany(ApprovalWorkflowStep::class)->orderBy('step');
    }

    /** The ministry's own active workflow for this action type, otherwise the one for all ministries. */
    public static function resolveFor(EmploymentActionType $type, ?int $ministryId): ?self
    {
        return static::query()
            ->where('action_type', $type)
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('ministry_id')->when($ministryId, fn ($query) => $query->orWhere('ministry_id', $ministryId)))
            ->orderByRaw('ministry_id is null')
            ->latest('id')
            ->first();
    }
}
