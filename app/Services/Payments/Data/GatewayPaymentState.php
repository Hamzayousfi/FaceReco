<?php

namespace App\Services\Payments\Data;

use App\Enums\PaymentStatus;

final readonly class GatewayPaymentState
{
    public function __construct(
        public PaymentStatus $status,
        public ?string $paymentReference = null,
        public ?string $failureReason = null,
    ) {}
}
