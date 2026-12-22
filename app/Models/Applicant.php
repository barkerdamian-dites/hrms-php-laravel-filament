<?php

namespace App\Models;

use App\Enums\ApplicantStatus;
use App\Enums\DocumentType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\ApplicantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
        'form_answers',
        'status',
        'notes',
        'rating',
        'employer_id',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicantStatus::class,
            'rating' => 'integer',
            'form_answers' => 'array',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('recruitment');
    }

    public function jobPosition(): BelongsTo
    {
        return $this->belongsTo(JobPosition::class);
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

    public function hasResume(): bool
    {
        return filled($this->resume_path) && Storage::disk(self::RESUME_DISK)->exists($this->resume_path);
    }

    public function resumeDownloadName(): string
    {
        $extension = pathinfo((string) $this->resume_path, PATHINFO_EXTENSION);

        return Str::slug($this->full_name).'-resume'.($extension ? ".{$extension}" : '');
    }

    /**
     * Create an employee record from this applicant and file their resume as a CV document.
     *
     * @param  array{email: string, phone_number_1: string, genre: string, date_of_birth: string, marital_status: string, hire_date: string, department_id?: int|null, position_id?: int|null, ministry_id?: int|null, employment_status_id?: int|null}  $attributes
     */
    public function convertToEmployee(array $attributes): Employer
    {
        if (! $this->canBeConvertedToEmployee()) {
            throw new \LogicException('Only hired applicants that are not yet employees can be converted.');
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
