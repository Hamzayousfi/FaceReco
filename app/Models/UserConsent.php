<?php

namespace App\Models;

use App\Enums\ConsentType;
use Database\Factories\UserConsentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property ConsentType $type
 * @property string $policy_version
 * @property Carbon $granted_at
 * @property Carbon|null $withdrawn_at
 * @property Carbon|null $biometric_data_deleted_at
 */
#[Fillable(['type', 'policy_version', 'granted_at', 'withdrawn_at', 'biometric_data_deleted_at'])]
class UserConsent extends Model
{
    /** @use HasFactory<UserConsentFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => ConsentType::class,
            'granted_at' => 'datetime',
            'withdrawn_at' => 'datetime',
            'biometric_data_deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->withdrawn_at === null;
    }
}
