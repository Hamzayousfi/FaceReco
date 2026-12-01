<?php

namespace App\Services\Payments\Data;

final readonly class WebhookEvent
{
    public function __construct(
        public string $eventId,
        public string $type,
        public GatewayPaymentState $state,
        public ?string $paymentId = null,
        public ?string $providerReference = null,
        public ?string $providerPaymentReference = null,
    ) {}
}
