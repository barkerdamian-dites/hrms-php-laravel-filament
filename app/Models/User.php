<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;

use App\Models\Concerns\HasActivityLogging;
use App\Models\Concerns\HasCreatedUpdatedBy;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasActivityLogging, HasCreatedUpdatedBy, HasFactory, HasRoles, Notifiable;

    public function getActivitylogOptions(): LogOptions
    {
        return $this->defaultLogOptions()->useLogName('auth');
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'avatar',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->take(2)
            ->map(fn ($word) => Str::substr($word, 0, 1))
            ->implode('');
    }

    public function getFilamentAvatarUrl(): ?string
    {
        if ($this->avatar) {
            return '/storage/'.$this->avatar;
        }

        return null;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }

    public function roles()
    {
        return $this->morphToMany(Role::class, 'model', 'model_has_roles', 'model_id', 'role_id');
    }

    protected static function booted(): void
    {
        // Unlinked first, so the employee remembers their login was removed and isn't given another.
        static::deleting(function (User $user): void {
            Employer::query()->where('user_id', $user->id)->get()->each(fn (Employer $employer) => $employer->update(['user_id' => null]));
        });

        // The employee with the same email address is the person behind this login.
        static::saved(function (User $user): void {
            if ((! $user->wasRecentlyCreated && ! $user->wasChanged('email')) || $user->employer()->exists()) {
                return;
            }

            Employer::query()->whereNull('user_id')->whereRaw('lower(email) = ?', [Str::lower(trim((string) $user->email))])->first()
                ?->update(['user_id' => $user->id]);

            $user->unsetRelation('employer');
        });
    }

    /** Email addresses are the same whatever their capitals. */
    #[Scope]
    protected function withEmail(Builder $query, ?string $email): void
    {
        $query->whereRaw('lower(email) = ?', [Str::lower(trim((string) $email))]);
    }

    /** The employee record this login belongs to, if any. */
    public function employer(): HasOne
    {
        return $this->hasOne(Employer::class);
    }

    /**
     * Employees whose "direct manager" approvals this login can decide: its own employee and anyone that employee is acting for.
     *
     * @return array<int, int>
     */
    public function managerEmployerIds(): array
    {
        $employer = $this->employer;

        return $employer ? [$employer->id, ...$employer->coveredEmployerIds()] : [];
    }

    /**
     * Logins whose personal approvals this login can decide: its own and those of anyone its employee is acting for.
     *
     * @return array<int, int>
     */
    public function coveredUserIds(): array
    {
        $covered = $this->employer?->coveredEmployerIds() ?? [];

        return [$this->id, ...Employer::whereIn('id', $covered)->whereNotNull('user_id')->pluck('user_id')->all()];
    }

    public function canImpersonate()
    {
        return true;
    }
}
