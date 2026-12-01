<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $user_id
 * @property string|null $target_user_id
 * @property string $purpose
 * @property string $provider
 * @property string|null $provider_reference
 * @property string|null $provider_payment_reference
 * @property string|null $checkout_url
 * @property string $idempotency_key
 * @property int $amount_minor
 * @property string $currency
 * @property PaymentStatus $status
 * @property string|null $failure_reason
 * @property string|null $refund_reference
 * @property string|null $refund_reason
 * @property Carbon|null $paid_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $refunded_at
 * @property Carbon|null $created_at
 * @property-read User|null $user
 * @property-read User|null $targetUser
 * @property-read ProfileUnlock|null $unlock
 */
#[Fillable([
    'user_id', 'target_user_id', 'purpose', 'provider', 'provider_reference', 'provider_payment_reference', 'checkout_url',
    'idempotency_key', 'amount_minor', 'currency', 'status', 'failure_reason', 'refund_reference', 'refund_reason',
    'paid_at', 'failed_at', 'refunded_at',
])]
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'pending',
        'purpose' => 'profile_unlock',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'refunded_at' => 'datetime',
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

    /** @return HasOne<ProfileUnlock, $this> */
    public function unlock(): HasOne
    {
        return $this->hasOne(ProfileUnlock::class);
    }

    /**
     * The amount formatted for display, e.g. "1.00 USD".
     */
    public function formattedAmount(): string
    {
        return number_format($this->amount_minor / 100, 2).' '.$this->currency;
    }
}
