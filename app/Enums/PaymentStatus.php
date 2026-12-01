<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refunded = 'refunded';

    /**
     * Whether the payment state machine allows moving to the given status.
     */
    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Pending => [self::Processing, self::Succeeded, self::Failed],
            self::Processing => [self::Succeeded, self::Failed],
            self::Succeeded => [self::Refunded],
            // A provider-confirmed capture always wins over an earlier decline or local expiry.
            self::Failed => [self::Succeeded],
            self::Refunded => [],
        }, true);
    }

    /**
     * Whether the payment is still awaiting an outcome from the provider.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Processing], true);
    }
}
