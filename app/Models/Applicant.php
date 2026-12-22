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

    protected $attributes = [
        'status' => ApplicantStatus::New->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicantStatus::class,
            'rating' => 'integer',
            'form_answers' => 'array',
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
        });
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

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('recruitment');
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
     * Create an employee record from this applicant and file their resume as a CV document.
     *
     * @param  array{email: string, phone_number_1: string, genre: string, date_of_birth: string, marital_status: string, hire_date: string, department_id?: int|null, position_id?: int|null, ministry_id?: int|null, employment_status_id?: int|null}  $attributes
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
                'emergency_contact' => [],
            ]);

            if ($this->hasResume()) {
                $documentPath = 'documents/'.Str::uuid().'.'.pathinfo($this->resume_path, PATHINFO_EXTENSION);

                Storage::disk('public')->writeStream(
                    $documentPath,
                    Storage::disk(self::RESUME_DISK)->readStream($this->resume_path),
                );

                $employer->documents()->create([
                    'document_type' => DocumentType::Cv->value,
                    'file_path' => $documentPath,
                ]);
            }

            $this->update(['employer_id' => $employer->id]);

            return $employer;
        });
    }
}
