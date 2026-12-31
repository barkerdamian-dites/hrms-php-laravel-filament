<?php

namespace App\Models;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\HiringWorkflowFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The stages a job application must pass, in order, before the candidate can be accepted.
 *
 * Each stage is an array: name, applicant_status (what the applicant sees while it waits), is_shortlisted (reaching it
 * opens the personal details form and asks for the required documents) and an approver as used by
 * LeaveApprovalChain: type "position" (position_id, ministry_id, department_id, unit_id), "employee" (employer_id) or "role"
 * (role_id, role_scope). A position stage without a ministry means that position in the job opening's own ministry.
 */
class HiringWorkflow extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<HiringWorkflowFactory> */
    use HasFactory;

    /** The documents a new workflow asks for, until someone changes the list. */
    public const DEFAULT_DOCUMENTS = ['Passport', 'Birth certificate', 'Police certificate of character'];

    /** What a shortlisted applicant reads above the documents, until someone changes it. */
    public const DEFAULT_DOCUMENT_INSTRUCTIONS = "Please upload each document listed here. Clear scans or photos are fine.\n\nIf you are still waiting for one, send what you have now and come back later with the rest. You cannot be accepted until we have all of them.";

    protected $attributes = [
        'document_instructions' => self::DEFAULT_DOCUMENT_INSTRUCTIONS,
    ];

    protected $fillable = [
        'name',
        'ministry_id',
        'is_active',
        'steps',
        'required_documents',
        'document_instructions',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'steps' => 'array',
            'required_documents' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('recruitment');
    }

    public function ministry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class);
    }

    /** The ministry's own active workflow, otherwise the one for all ministries. */
    public static function defaultFor(?int $ministryId): ?self
    {
        return static::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('ministry_id')->when($ministryId, fn (Builder $query) => $query->orWhere('ministry_id', $ministryId)))
            ->orderByRaw('ministry_id is null')
            ->latest('id')
            ->get()
            ->first(fn (HiringWorkflow $workflow): bool => filled($workflow->steps));
    }

    /** The workflow an opening uses: the one chosen for it, otherwise its ministry's default. */
    public static function resolve(?int $chosenId, ?int $ministryId): ?self
    {
        $chosen = $chosenId ? static::where('is_active', true)->find($chosenId) : null;

        return $chosen && filled($chosen->steps) ? $chosen : static::defaultFor($ministryId);
    }
}
