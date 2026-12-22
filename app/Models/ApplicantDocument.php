<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\LogOptions;

/** A document a shortlisted applicant handed in, such as a police certificate. Kept on the private disk. */
class ApplicantDocument extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    protected $fillable = [
        'applicant_id',
        'name',
        'path',
        'created_by',
        'updated_by',
    ];

    protected static function booted(): void
    {
        static::deleted(function (ApplicantDocument $document): void {
            Storage::disk(Applicant::RESUME_DISK)->delete($document->path);
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('recruitment');
    }

    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    public function downloadName(): string
    {
        return Str::slug($this->applicant->full_name.' '.$this->name).'.'.pathinfo($this->path, PATHINFO_EXTENSION);
    }

    /** The closest type an employee's document can have. */
    public function employeeDocumentType(): DocumentType
    {
        return collect(DocumentType::cases())->first(fn (DocumentType $type): bool => Str::lower($type->value) === Str::lower($this->name))
            ?? (Str::contains($this->name, 'certificate', ignoreCase: true) ? DocumentType::Certificate : DocumentType::Other);
    }
}
