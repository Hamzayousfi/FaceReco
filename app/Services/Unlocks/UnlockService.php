<?php

namespace App\Services\Unlocks;

use App\Enums\UnlockStatus;
use App\Exceptions\UnlockNotAllowedException;
use App\Models\MatchingResult;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Notifications\ProfileUnlocked;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

class UnlockService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws UnlockNotAllowedException
     */
    public function assertCanUnlock(User $buyer, User $target): void
    {
        match (true) {
            $buyer->is($target) => throw new UnlockNotAllowedException('You cannot unlock your own profile.'),
            ! $buyer->hasVerifiedEmail() => throw new UnlockNotAllowedException('Verify your email address before unlocking profiles.'),
            $buyer->isSuspended() => throw new UnlockNotAllowedException('Your account cannot make purchases.'),
            $target->isSuspended(), $buyer->isBlockedWith($target) => throw new UnlockNotAllowedException('This profile is not available.'),
            $buyer->hasUnlocked($target) => throw new UnlockNotAllowedException('You have already unlocked this profile.'),
            ! $this->isMatch($buyer, $target) => throw new UnlockNotAllowedException('You can only unlock profiles from your matches.'),
            default => null,
        };
    }

    public function isMatch(User $buyer, User $target): bool
    {
        return MatchingResult::query()->where(['user_id' => $buyer->id, 'matched_user_id' => $target->id])->exists();
    }

    /**
     * Serialise all unlock and checkout work for one buyer/target pair for the
     * duration of the surrounding transaction.
     */
    public function lockPair(string $buyerId, string $targetId): void
    {
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["unlock:{$buyerId}:{$targetId}"]);
    }

    /**
     * Grant the unlock paid for by a verified, succeeded payment.
     *
     * Must run inside the transaction that marked the payment as succeeded.
     * Returns null when the profile was already unlocked by another payment,
     * in which case the caller refunds this one.
     */
    public function fulfil(Payment $payment): ?ProfileUnlock
    {
        if ($payment->user_id === null || $payment->target_user_id === null) {
            return null;
        }

        $this->lockPair($payment->user_id, $payment->target_user_id);

        $existing = ProfileUnlock::query()
            ->where(['user_id' => $payment->user_id, 'target_user_id' => $payment->target_user_id])
            ->lockForUpdate()
            ->first();

        if ($existing !== null && $existing->status === UnlockStatus::Active) {
            return $existing->payment_id === $payment->id ? $existing : null;
        }

        $attributes = [
            'payment_id' => $payment->id,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'status' => UnlockStatus::Active,
            'revoked_at' => null,
        ];

        if ($existing !== null) {
            $existing->update($attributes);
            $unlock = $existing;
        } else {
            $unlock = ProfileUnlock::query()->create([
                'user_id' => $payment->user_id,
                'target_user_id' => $payment->target_user_id,
                ...$attributes,
            ]);
        }

        $this->audit->record('unlock.granted', $unlock, ['payment_id' => $payment->id], $payment->user);
        $payment->user?->notify(new ProfileUnlocked($payment->target_user_id));

        return $unlock;
    }

    /**
     * Remove access granted by a payment that has been refunded.
     */
    public function revokeForPayment(Payment $payment): void
    {
        $unlock = ProfileUnlock::query()->where('payment_id', $payment->id)->active()->first();

        if ($unlock !== null) {
            $unlock->update(['status' => UnlockStatus::Refunded, 'revoked_at' => now()]);
            $this->audit->record('unlock.revoked', $unlock, ['payment_id' => $payment->id, 'cause' => 'refund']);
        }
    }
}
