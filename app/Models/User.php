<?php

namespace App\Models;

use App\Services\Auth\SignIns;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'locale', 'timezone', 'phone', 'is_active'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasLocalePreference, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, LogsActivity, Notifiable, SoftDeletes, TwoFactorAuthenticatable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_STAFF = 'staff';

    public const ROLE_TEACHER = 'teacher';

    public const ROLE_STUDENT = 'student';

    protected $attributes = [
        'locale' => 'ar',
        'timezone' => 'Africa/Algiers',
        'is_active' => true,
        // Nullable columns listed so a model created in code has them before a refresh
        // (strict mode refuses to read attributes that were never loaded).
        'phone' => null,
        'avatar_path' => null,
        'two_factor_secret' => null,
        'two_factor_recovery_codes' => null,
        'two_factor_confirmed_at' => null,
        'last_login_at' => null,
        'last_seen_at' => null,
        'devices_reset_at' => null,
        'ref_code' => null,
        'content_frozen_at' => null,
    ];

    protected static function booted(): void
    {
        // A disabled account is signed out everywhere at once, not on its next request.
        static::updated(function (User $user) {
            if ($user->wasChanged('is_active') && ! $user->is_active) {
                app(SignIns::class)->endAll($user, SignIn::REVOKED);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'devices_reset_at' => 'datetime',
            'content_frozen_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Short code printed in video watermarks and on stamped PDFs. The office searches users by
     * it to find the account a leaked copy came from (security plan S5). Made on first use.
     */
    public function refCode(): string
    {
        if ($this->ref_code) {
            return $this->ref_code;
        }

        do {
            $code = collect(range(1, 6))->map(fn () => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)])->implode('');
        } while (static::query()->withTrashed()->where('ref_code', $code)->exists());

        $this->forceFill(['ref_code' => $code])->saveQuietly();

        return $code;
    }

    /** Lessons, videos and files opened (security plan S3). */
    public function contentAccess(): HasMany
    {
        return $this->hasMany(ContentAccess::class);
    }

    /** Website sessions and app tokens, current and ended (see SignIns). */
    public function signIns(): HasMany
    {
        return $this->hasMany(SignIn::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /** The subscription giving access today, if any (latest paid_until wins). */
    public function currentSubscription(): ?Subscription
    {
        return $this->subscriptions()->current()->with('plan')->orderByDesc('paid_until')->first();
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->hasAnyRole(config('taalim.admin_panel_roles'));
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(self::ROLE_ADMIN);
    }

    public function isTeacher(): bool
    {
        return $this->hasRole(self::ROLE_TEACHER);
    }

    public function isStudent(): bool
    {
        return $this->hasRole(self::ROLE_STUDENT);
    }

    public function preferredLocale(): string
    {
        return $this->locale ?: config('app.locale');
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public_media')->url($this->avatar_path) : null;
    }

    /*
    | Filament's admin two-factor uses the same secret as the app (Fortify columns),
    | so a user sets it up once. Recovery codes are managed in the app.
    */
    public function getAppAuthenticationSecret(): ?string
    {
        return $this->hasEnabledTwoFactorAuthentication()
            ? Fortify::currentEncrypter()->decrypt($this->two_factor_secret)
            : null;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->forceFill([
            'two_factor_secret' => $secret ? Fortify::currentEncrypter()->encrypt($secret) : null,
            'two_factor_confirmed_at' => $secret ? now() : null,
            'two_factor_recovery_codes' => $secret ? $this->two_factor_recovery_codes : null,
        ])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'is_active', 'locale', 'phone'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
