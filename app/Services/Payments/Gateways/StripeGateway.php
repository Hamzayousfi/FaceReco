<?php

namespace App\Services\Payments\Gateways;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Services\Payments\Data\CheckoutSession;
use App\Services\Payments\Data\GatewayPaymentState;
use App\Services\Payments\Data\WebhookEvent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Stripe hosted Checkout over the REST API. Card data never touches this
 * application: shoppers pay on Stripe's page and the result arrives by
 * signed webhook.
 */
class StripeGateway implements PaymentGatewayInterface
{
    public function name(): string
    {
        return 'stripe';
    }

    public function createPayment(Payment $payment, string $returnUrl, string $cancelUrl): CheckoutSession
    {
        $session = $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => $payment->idempotency_key])
            ->asForm()
            ->post('/v1/checkout/sessions', [
                'mode' => 'payment',
                'client_reference_id' => $payment->id,
                'success_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($payment->currency),
                        'unit_amount' => $payment->amount_minor,
                        'product_data' => ['name' => config('app.name').' profile unlock'],
                    ],
                ]],
                'metadata' => ['payment_id' => $payment->id],
                'payment_intent_data' => ['metadata' => ['payment_id' => $payment->id]],
            ]));

        if (! is_string($session['id'] ?? null) || ! is_string($session['url'] ?? null)) {
            throw new PaymentGatewayException('Stripe did not return a checkout session.');
        }

        return new CheckoutSession($session['id'], $session['url']);
    }

    public function verifyPayment(Payment $payment): GatewayPaymentState
    {
        if ($payment->provider_reference === null) {
            throw new PaymentGatewayException('The payment has no Stripe checkout session.');
        }

        $session = $this->send(fn (PendingRequest $http) => $http->get('/v1/checkout/sessions/'.$payment->provider_reference));

        return $this->stateFromSession($session);
    }

    public function processWebhook(string $payload, array $headers): ?WebhookEvent
    {
        $this->assertValidSignature($payload, $headers['stripe-signature'] ?? '');

        $event = json_decode($payload, true);
        $object = $event['data']['object'] ?? null;

        if (! is_array($event) || ! is_string($event['id'] ?? null) || ! is_string($event['type'] ?? null) || ! is_array($object)) {
            throw new InvalidWebhookException('Malformed Stripe webhook payload.');
        }

        return match ($event['type']) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => new WebhookEvent(
                eventId: $event['id'],
                type: $event['type'],
                state: $this->stateFromSession($object),
                paymentId: $object['metadata']['payment_id'] ?? $object['client_reference_id'] ?? null,
                providerReference: $object['id'] ?? null,
                providerPaymentReference: is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : null,
            ),
            'checkout.session.async_payment_failed', 'checkout.session.expired' => new WebhookEvent(
                eventId: $event['id'],
                type: $event['type'],
                state: new GatewayPaymentState(
                    PaymentStatus::Failed,
                    failureReason: $event['type'] === 'checkout.session.expired' ? 'The checkout session expired.' : 'The payment failed.',
                ),
                paymentId: $object['metadata']['payment_id'] ?? $object['client_reference_id'] ?? null,
                providerReference: $object['id'] ?? null,
            ),
            'charge.refunded' => ($object['refunded'] ?? false) === true ? new WebhookEvent(
                eventId: $event['id'],
                type: $event['type'],
                state: new GatewayPaymentState(PaymentStatus::Refunded),
                paymentId: $object['metadata']['payment_id'] ?? null,
                providerPaymentReference: is_string($object['payment_intent'] ?? null) ? $object['payment_intent'] : null,
            ) : null,
            default => null,
        };
    }

    public function refundPayment(Payment $payment, ?string $reason = null): string
    {
        if ($payment->provider_payment_reference === null) {
            throw new PaymentGatewayException('The payment has no Stripe payment intent to refund.');
        }

        $refund = $this->send(fn (PendingRequest $http) => $http
            ->withHeaders(['Idempotency-Key' => 'refund-'.$payment->idempotency_key])
            ->asForm()
            ->post('/v1/refunds', [
                'payment_intent' => $payment->provider_payment_reference,
                'reason' => 'requested_by_customer',
                'metadata' => ['payment_id' => $payment->id],
            ]));

        if (! is_string($refund['id'] ?? null)) {
            throw new PaymentGatewayException('Stripe did not return a refund.');
        }

        return $refund['id'];
    }

    public function getPaymentStatus(Payment $payment): PaymentStatus
    {
        return $this->verifyPayment($payment)->status;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function stateFromSession(array $session): GatewayPaymentState
    {
        $intent = is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null;

        return match (true) {
            ($session['payment_status'] ?? null) === 'paid' => new GatewayPaymentState(PaymentStatus::Succeeded, $intent),
            ($session['status'] ?? null) === 'expired' => new GatewayPaymentState(PaymentStatus::Failed, $intent, 'The checkout session expired.'),
            default => new GatewayPaymentState(PaymentStatus::Processing, $intent),
        };
    }

    /**
     * Verify the "t=...,v1=..." signature Stripe sends with every webhook.
     */
    private function assertValidSignature(string $payload, string $header): void
    {
        $secret = (string) config('facematch.payments.stripe.webhook_secret');

        if ($secret === '') {
            throw new InvalidWebhookException('STRIPE_WEBHOOK_SECRET is not configured.');
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $timestamp = ctype_digit($value) ? (int) $value : null;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw new InvalidWebhookException('Missing Stripe signature.');
        }

        if (abs(time() - $timestamp) > (int) config('facematch.payments.stripe.webhook_tolerance')) {
            throw new InvalidWebhookException('Stripe signature timestamp is outside the tolerance window.');
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }

        throw new InvalidWebhookException('Invalid Stripe signature.');
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     */
    private function send(callable $request): array
    {
        $secret = (string) config('facematch.payments.stripe.secret');

        if ($secret === '') {
            throw new PaymentGatewayException('STRIPE_SECRET is not configured.');
        }

        try {
            $response = $request(
                Http::baseUrl((string) config('facematch.payments.stripe.base_url'))
                    ->withToken($secret)
                    ->acceptJson()
                    ->timeout(20)
            );
        } catch (ConnectionException $exception) {
            throw new PaymentGatewayException('Stripe is unreachable.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new PaymentGatewayException('Stripe rejected the request: '.($response->json('error.message') ?? "HTTP {$response->status()}"));
        }

        /** @var array<string, mixed> */
        return $response->json() ?? [];
    }
}
