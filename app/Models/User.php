<?php

namespace App\Models;

use App\Enums\ConsentType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property string $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property UserRole $role
 * @property UserStatus $status
 * @property Carbon|null $suspended_at
 * @property string|null $suspension_reason
 * @property Carbon|null $last_active_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserProfile|null $profile
 * @property-read MatchingPreference|null $matchingPreference
 * @property-read UserPhoto|null $primaryPhoto
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'user',
        'status' => 'active',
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
            'two_factor_confirmed_at' => 'datetime',
            'role' => UserRole::class,
            'status' => UserStatus::class,
            'suspended_at' => 'datetime',
            'last_active_at' => 'datetime',
        ];
    }

    /** @return HasOne<UserProfile, $this> */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /** @return HasOne<MatchingPreference, $this> */
    public function matchingPreference(): HasOne
    {
        return $this->hasOne(MatchingPreference::class);
    }

    /** @return HasMany<UserPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(UserPhoto::class);
    }

    /** @return HasOne<UserPhoto, $this> */
    public function primaryPhoto(): HasOne
    {
        return $this->hasOne(UserPhoto::class)->where('is_primary', true);
    }

    /** @return HasMany<FaceEmbedding, $this> */
    public function faceEmbeddings(): HasMany
    {
        return $this->hasMany(FaceEmbedding::class);
    }

    /** @return HasMany<UserConsent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(UserConsent::class);
    }

    /** @return HasOne<UserConsent, $this> */
    public function activeBiometricConsent(): HasOne
    {
        return $this->hasOne(UserConsent::class)
            ->where('type', ConsentType::BiometricMatching)
            ->whereNull('withdrawn_at')
            ->latest('granted_at');
    }

    /** @return HasMany<MatchingResult, $this> */
    public function matchingResults(): HasMany
    {
        return $this->hasMany(MatchingResult::class);
    }

    /** @return HasMany<ProfileUnlock, $this> */
    public function unlocks(): HasMany
    {
        return $this->hasMany(ProfileUnlock::class);
    }

    /** @return HasMany<Payment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** @return HasMany<UserBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(UserBlock::class, 'blocker_id');
    }

    /**
     * Accounts that may sign in and take part in the platform.
     *
     * @param  Builder<User>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', UserStatus::Active);
    }

    public function isAdministrator(): bool
    {
        return $this->role === UserRole::Administrator;
    }

    public function isSuspended(): bool
    {
        return $this->status === UserStatus::Suspended;
    }

    public function hasBiometricConsent(): bool
    {
        return $this->activeBiometricConsent()->exists();
    }

    public function hasCompletedProfile(): bool
    {
        return $this->profile?->completed_at !== null;
    }

    public function hasBlocked(User $other): bool
    {
        return $this->blocks()->where('blocked_id', $other->id)->exists();
    }

    /**
     * Whether either user has blocked the other.
     */
    public function isBlockedWith(User $other): bool
    {
        return UserBlock::query()->between($this->id, $other->id)->exists();
    }

    public function hasUnlocked(User $target): bool
    {
        return $this->unlocks()->where('target_user_id', $target->id)->active()->exists();
    }
}
