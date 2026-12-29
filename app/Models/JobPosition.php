<?php

namespace App\Models;

use App\Enums\ApplicationQuestionType;
use App\Enums\EmploymentType;
use App\Enums\JobPositionStatus;
use App\Models\Concerns\BelongsToUnit;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\JobPositionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\LogOptions;

class JobPosition extends Model
{
    use BelongsToUnit;
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<JobPositionFactory> */
    use HasFactory;

    /** Adverts stay private until the opening is published, so they are served through the careers site. */
    public const ADVERT_DISK = 'local';

    protected $fillable = [
        'title',
        'slug',
        'ministry_id',
        'hiring_workflow_id',
        'department_id',
        'unit_id',
        'position_id',
        'location',
        'employment_type',
        'salary_range',
        'description',
        'requirements',
        'advert_files',
        'advert_file_names',
        'has_application_form',
        'application_questions',
        'status',
        'published_at',
        'closes_at',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'employment_type' => EmploymentType::class,
            'status' => JobPositionStatus::class,
            'published_at' => 'datetime',
            'closes_at' => 'date',
            'advert_files' => 'array',
            'advert_file_names' => 'array',
            'has_application_form' => 'boolean',
            'application_questions' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (JobPosition $jobPosition): void {
            if (blank($jobPosition->slug)) {
                $jobPosition->slug = static::uniqueSlug($jobPosition->title);
            }
        });

        // A department always belongs to one ministry, so the opening follows it.
        static::saving(function (JobPosition $jobPosition): void {
            if ($jobPosition->department_id && $jobPosition->isDirty(['department_id', 'ministry_id'])) {
                $jobPosition->ministry_id = Department::whereKey($jobPosition->department_id)->value('ministry_id');
            }

            if ($jobPosition->isDirty('application_questions')) {
                $jobPosition->application_questions = static::withQuestionIds($jobPosition->application_questions ?? []);
            }
        });

        static::updated(function (JobPosition $jobPosition): void {
            if ($jobPosition->wasChanged('advert_files')) {
                $before = json_decode((string) ($jobPosition->getPrevious()['advert_files'] ?? '[]'), true) ?? [];
                Storage::disk(self::ADVERT_DISK)->delete(array_diff($before, $jobPosition->advert_files ?? []));
            }
        });

        static::deleted(fn (JobPosition $jobPosition) => Storage::disk(self::ADVERT_DISK)->delete($jobPosition->advert_files ?? []));
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'job';
        $slug = $base;
        $suffix = 2;

        while ($slug === 'application-status' || static::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('recruitment');
    }

    /** The ministry, or the Governor's Office, the opening is in. */
    public function ministry(): BelongsTo
    {
        return $this->belongsTo(Ministry::class);
    }

    /** Empty for posts directly under the ministry. */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function applicants(): HasMany
    {
        return $this->hasMany(Applicant::class);
    }

    /**
     * Give every question its own lasting id, so answers stay matched to it when questions are edited or reordered.
     *
     * @param  array<int|string, array<string, mixed>>  $questions
     * @return array<int, array<string, mixed>>
     */
    private static function withQuestionIds(array $questions): array
    {
        $used = [];

        return array_map(function (array $question) use (&$used): array {
            if (blank($question['id'] ?? null) || in_array($question['id'], $used, true)) {
                $question['id'] = (string) Str::ulid();
            }
            $used[] = $question['id'];

            return $question;
        }, array_values($questions));
    }

    /**
     * The questions applicants must be shown. Empty when the opening has no application form.
     *
     * @return array<int, array{id: string, label: string, type: ApplicationQuestionType, required: bool, help: ?string, choices: array<int, string>}>
     */
    public function formQuestions(): array
    {
        if (! $this->has_application_form) {
            return [];
        }

        return array_map(fn (array $question): array => [
            'id' => $question['id'],
            'label' => $question['label'],
            'type' => ApplicationQuestionType::from($question['type']),
            'required' => (bool) ($question['required'] ?? false),
            'help' => $question['help'] ?? null,
            'choices' => array_values($question['choices'] ?? []),
        ], $this->application_questions ?? []);
    }

    /**
     * Uploaded advert documents that exist on disk.
     *
     * @return array<int, array{file: string, path: string, name: string, is_pdf: bool}>
     */
    public function advertDocuments(): array
    {
        return collect($this->advert_files ?? [])
            ->filter(fn (string $path): bool => Storage::disk(self::ADVERT_DISK)->exists($path))
            ->map(fn (string $path): array => [
                'file' => basename($path),
                'path' => $path,
                'name' => $this->advert_file_names[$path] ?? basename($path),
                'is_pdf' => strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'pdf',
            ])
            ->values()
            ->all();
    }

    /** The stages applications to this opening go through. Null when none is set up, and then it cannot be published. */
    public function hiringWorkflow(): ?HiringWorkflow
    {
        return HiringWorkflow::resolve($this->hiring_workflow_id, $this->ministry_id);
    }

    /** Published and not past its closing date. */
    #[Scope]
    protected function openForApplications(Builder $query): void
    {
        $query->where('status', JobPositionStatus::Published)
            ->where(fn (Builder $query) => $query->whereNull('closes_at')->orWhereDate('closes_at', '>=', today()));
    }

    public function isOpenForApplications(): bool
    {
        return $this->status === JobPositionStatus::Published
            && ($this->closes_at === null || ! $this->closes_at->isPast() || $this->closes_at->isToday());
    }

    public function publish(): void
    {
        $this->update([
            'status' => JobPositionStatus::Published,
            'published_at' => $this->published_at ?? now(),
        ]);
    }

    public function close(): void
    {
        $this->update(['status' => JobPositionStatus::Closed]);
    }
}
