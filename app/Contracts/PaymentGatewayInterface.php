<?php

namespace App\Contracts;

use App\Enums\PaymentStatus;
use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Services\Payments\Data\CheckoutSession;
use App\Services\Payments\Data\GatewayPaymentState;
use App\Services\Payments\Data\WebhookEvent;

interface PaymentGatewayInterface
{
    /**
     * The provider key stored on payments, e.g. "stripe".
     */
    public function name(): string;

    /**
     * Create a hosted checkout for the payment. The amount and currency are
     * always taken from the payment record, never from the client.
     *
     * @throws PaymentGatewayException
     */
    public function createPayment(Payment $payment, string $returnUrl, string $cancelUrl): CheckoutSession;

    /**
     * Ask the provider for the authoritative state of the payment.
     *
     * @throws PaymentGatewayException
     */
    public function verifyPayment(Payment $payment): GatewayPaymentState;

    /**
     * Authenticate and parse a webhook. Returns null for event types the
     * application does not act on.
     *
     * @param  array<string, string>  $headers  Lower-cased header names.
     *
     * @throws InvalidWebhookException when the signature or payload is invalid
     */
    public function processWebhook(string $payload, array $headers): ?WebhookEvent;

    /**
     * Refund a captured payment in full and return the provider's refund reference.
     *
     * @throws PaymentGatewayException
     */
    public function refundPayment(Payment $payment, ?string $reason = null): string;

    /**
     * @throws PaymentGatewayException
     */
    public function getPaymentStatus(Payment $payment): PaymentStatus;
}
