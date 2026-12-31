<?php

namespace App\Models;

use App\Enums\ApplicantStatus;
use App\Enums\ApprovalStatus;
use App\Enums\DocumentType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use App\Services\HiringWorkflowService;
use Database\Factories\ApplicantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use Spatie\Activitylog\Support\LogOptions;

class Applicant extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<ApplicantFactory> */
    use HasFactory;

    /** Resumes hold personal data, so they live on the private disk. */
    public const RESUME_DISK = 'local';

    protected $fillable = [
        'job_position_id',
        'first_name',
        'last_name',
        'email',
        'phone',
        'resume_path',
        'cover_letter',
        'cover_letter_path',
        'form_answers',
        'rejection_reason',
        'status',
        'notes',
        'rating',
        'employer_id',
        'created_by',
        'updated_by',
    ];

    /** Never included when an applicant is turned into an array, such as the state of an admin form. */
    protected $hidden = ['personal_details'];

    protected $attributes = [
        'status' => ApplicantStatus::New->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicantStatus::class,
            'rating' => 'integer',
            'form_answers' => 'array',
            'required_documents' => 'array',
            'personal_details' => 'encrypted:array',
            'details_requested_at' => 'datetime',
            'details_submitted_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Applicant $applicant): void {
            $applicant->reference ??= static::newReference();
        });

        static::created(function (Applicant $applicant): void {
            if ($applicant->status === ApplicantStatus::New) {
                app(HiringWorkflowService::class)->start($applicant);
            }
        });

        // Whatever changes the status, it cannot get around the workflow.
        static::updating(function (Applicant $applicant): void {
            if (! $applicant->isDirty('status')) {
                return;
            }

            if ($applicant->getOriginal('status') === ApplicantStatus::Rejected) {
                throw new LogicException('A rejected application cannot go any further.');
            }

            if (in_array($applicant->status, [ApplicantStatus::Approved, ApplicantStatus::Hired], true) && ! $applicant->hasCompletedWorkflow()) {
                throw new LogicException('A candidate can only be accepted once every stage of the workflow has approved.');
            }

            if ($applicant->status === ApplicantStatus::Hired && $outstanding = $applicant->outstandingDetails()) {
                throw new LogicException('Still needed before this candidate can be accepted: '.implode(', ', $outstanding).'.');
            }
        });

        // One at a time, so each file is removed too.
        static::deleting(fn (Applicant $applicant) => $applicant->documents->each->delete());
    }

    /** A code the applicant uses to look up their application. Leaves out characters that are easily mixed up. */
    public static function newReference(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        do {
            $characters = '';
            for ($i = 0; $i < 10; $i++) {
                $characters .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = static::formatReference($characters);
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }

    /** Accepts a code typed in any case, with or without the dash. */
    public static function formatReference(string $code): string
    {
        $characters = Str::upper(preg_replace('/[^a-z0-9]/i', '', $code) ?? '');

        return substr($characters, 0, 5).'-'.substr($characters, 5);
    }

    public static function findForApplicant(string $lastName, string $code): ?self
    {
        $normalise = fn (string $name): string => Str::lower(Str::ascii(Str::squish($name)));
        $applicant = static::with('jobPosition.ministry')->where('reference', static::formatReference($code))->first();

        return $applicant && $normalise($applicant->last_name) === $normalise($lastName) ? $applicant : null;
    }

    /** Let this browser open the details form for a while after the applicant gave their name and code. */
    public function rememberInStatusSession(): void
    {
        session()->put('careers.applicant', ['id' => $this->id, 'until' => now()->addMinutes(60)->timestamp]);
    }

    public static function inStatusSession(): ?self
    {
        $stored = session('careers.applicant');

        return $stored && $stored['until'] > now()->timestamp ? static::with(['jobPosition', 'documents'])->find($stored['id']) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        $options = $this->defaultLogOptions()->useLogName('recruitment');

        return $options->logExcept([...$options->logExceptAttributes, 'personal_details']);
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(ApplicantApproval::class)->orderBy('step');
    }

    /** The stage the application is waiting at, if any. */
    public function currentApproval(): ?ApplicantApproval
    {
        return $this->approvals->firstWhere('status', ApprovalStatus::Pending);
    }

    public function hasCompletedWorkflow(): bool
    {
        return $this->approvals()->exists() && $this->approvals()->where('status', '!=', ApprovalStatus::Approved)->doesntExist();
    }

    /** What a shortlisted applicant handed in, apart from the files they applied with. */
    public function documents(): HasMany
    {
        return $this->hasMany(ApplicantDocument::class);
    }

    /** Whether the applicant can fill in their personal details and hand in documents now. */
    public function canSupplyDetails(): bool
    {
        return $this->details_requested_at !== null && ! $this->status->isFinal();
    }

    /** @return array<int, string> Required documents not handed in yet, keyed by their place in the full list so a form left open stays correct. */
    public function outstandingDocuments(): array
    {
        return array_diff($this->required_documents ?? [], $this->documents->pluck('name')->all());
    }

    /** What the applicant reads above the documents they must upload. */
    public function documentInstructions(): ?string
    {
        return $this->jobPosition?->hiringWorkflow()?->document_instructions;
    }

    public function hasAdditionalDocuments(): bool
    {
        return $this->documents->isNotEmpty() || ($this->details_requested_at !== null && $this->outstandingDocuments() !== []);
    }

    /** @return array<int, string> Everything still needed before the candidate can be accepted. */
    public function outstandingDetails(): array
    {
        return [...($this->details_submitted_at ? [] : ['Personal details']), ...array_values($this->outstandingDocuments())];
    }

    /** Keep a required document, unless that one is already in. */
    public function addDocument(string $name, string $path): void
    {
        $document = $this->documents()->firstOrCreate(['name' => $name], ['path' => $path]);

        if (! $document->wasRecentlyCreated) {
            Storage::disk(self::RESUME_DISK)->delete($path);
        }

        $this->unsetRelation('documents');
    }

    /** @param  array{date_of_birth: string, genre: string, marital_status: string, phone_number_2?: string|null, emergency_contact: array<int, array{name: string, phone: string, relation: string}>}  $details */
    public function saveDetails(array $details): void
    {
        $this->forceFill([
            'personal_details' => $details,
            'details_submitted_at' => $this->details_submitted_at ?? now(),
        ])->save();
    }

    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function canBeConvertedToEmployee(): bool
    {
        return $this->status === ApplicantStatus::Hired && $this->employer_id === null;
    }

    /** @param  string  $document  "resume" or "cover-letter" */
    public function documentPath(string $document): ?string
    {
        return match ($document) {
            'resume' => $this->resume_path,
            'cover-letter' => $this->cover_letter_path,
            default => null,
        };
    }

    public function hasDocument(string $document): bool
    {
        $path = $this->documentPath($document);

        return filled($path) && Storage::disk(self::RESUME_DISK)->exists($path);
    }

    public function documentDownloadName(string $document): string
    {
        $extension = pathinfo((string) $this->documentPath($document), PATHINFO_EXTENSION);

        return Str::slug($this->full_name).'-'.$document.($extension ? ".{$extension}" : '');
    }

    public function hasResume(): bool
    {
        return $this->hasDocument('resume');
    }

    /**
     * Create an employee record from this applicant with the details and documents they supplied.
     *
     * @param  array{email: string, phone_number_1: string, genre: string, date_of_birth: string, marital_status: string, hire_date: string, department_id?: int|null, unit_id?: int|null, position_id?: int|null, ministry_id?: int|null, employment_status_id?: int|null, employee_number?: string|null, file_reference?: string|null, career_stream?: string|null}  $attributes
     */
    public function convertToEmployee(array $attributes): Employer
    {
        if (! $this->canBeConvertedToEmployee()) {
            throw new LogicException('Only hired applicants that are not yet employees can be converted.');
        }

        return DB::transaction(function () use ($attributes): Employer {
            $employer = Employer::create([
                ...$attributes,
                'full_name' => ['en' => $this->full_name],
                'emergency_contact' => $this->personal_details['emergency_contact'] ?? [],
            ]);

            if ($this->hasResume()) {
                $this->fileWithEmployee($employer, $this->resume_path, DocumentType::Cv);
            }

            foreach ($this->documents as $document) {
                if (Storage::disk(self::RESUME_DISK)->exists($document->path)) {
                    $this->fileWithEmployee($employer, $document->path, $document->employeeDocumentType());
                }
            }

            $this->update(['employer_id' => $employer->id]);

            return $employer;
        });
    }

    private function fileWithEmployee(Employer $employer, string $path, DocumentType $type): void
    {
        $documentPath = 'documents/'.Str::uuid().'.'.pathinfo($path, PATHINFO_EXTENSION);

        Storage::disk('public')->writeStream($documentPath, Storage::disk(self::RESUME_DISK)->readStream($path));

        $employer->documents()->create(['document_type' => $type->value, 'file_path' => $documentPath]);
    }
}
