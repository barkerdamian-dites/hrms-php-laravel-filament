<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\JobPositionStatus;
use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\JobPositionFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\LogOptions;

class JobPosition extends Model
{
    use HasActivityLogging;
    use HasCreatedUpdatedBy;

    /** @use HasFactory<JobPositionFactory> */
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'ministry_id',
        'department_id',
        'position_id',
        'location',
        'employment_type',
        'salary_range',
        'description',
        'requirements',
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
        });
    }

    public static function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'job';
        $slug = $base;
        $suffix = 2;

        while (static::where('slug', $slug)->exists()) {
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
