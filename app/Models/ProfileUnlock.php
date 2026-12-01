<?php

namespace App\Models;

use App\Enums\UnlockStatus;
use Database\Factories\ProfileUnlockFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $target_user_id
 * @property string $payment_id
 * @property int $amount_minor
 * @property string $currency
 * @property UnlockStatus $status
 * @property Carbon|null $revoked_at
 * @property Carbon|null $created_at
 * @property-read User $user
 * @property-read User $targetUser
 * @property-read Payment $payment
 */
#[Fillable(['user_id', 'target_user_id', 'payment_id', 'amount_minor', 'currency', 'status', 'revoked_at'])]
class ProfileUnlock extends Model
{
    /** @use HasFactory<ProfileUnlockFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'status' => UnlockStatus::class,
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return BelongsTo<Payment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @param  Builder<ProfileUnlock>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', UnlockStatus::Active);
    }
}
