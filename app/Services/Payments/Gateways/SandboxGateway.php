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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Local development gateway. It never moves money and is refused in
 * production, but it follows the same contract as a real provider: a hosted
 * checkout page, a provider-side ledger and HMAC-signed webhooks.
 */
class SandboxGateway implements PaymentGatewayInterface
{
    public const string SIGNATURE_HEADER = 'x-sandbox-signature';

    public function name(): string
    {
        return 'sandbox';
    }

    public function createPayment(Payment $payment, string $returnUrl, string $cancelUrl): CheckoutSession
    {
        $reference = 'sbx_'.Str::lower(Str::random(24));

        $this->writeLedger($reference, [
            'status' => PaymentStatus::Processing->value,
            'payment_id' => $payment->id,
            'amount_minor' => $payment->amount_minor,
            'currency' => $payment->currency,
            'return_url' => $returnUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return new CheckoutSession(
            reference: $reference,
            redirectUrl: URL::temporarySignedRoute('sandbox.checkout.show', now()->addMinutes(30), ['payment' => $payment->id]),
        );
    }

    public function verifyPayment(Payment $payment): GatewayPaymentState
    {
        $entry = $this->ledger((string) $payment->provider_reference);

        return new GatewayPaymentState(
            status: PaymentStatus::from($entry['status']),
            paymentReference: $entry['charge'] ?? null,
            failureReason: $entry['failure_reason'] ?? null,
        );
    }

    public function processWebhook(string $payload, array $headers): ?WebhookEvent
    {
        $signature = $headers[self::SIGNATURE_HEADER] ?? '';

        if (! hash_equals($this->sign($payload), $signature)) {
            throw new InvalidWebhookException('Invalid sandbox webhook signature.');
        }

        $data = json_decode($payload, true);

        if (! is_array($data) || ! isset($data['id'], $data['type'], $data['reference'], $data['status'])) {
            throw new InvalidWebhookException('Malformed sandbox webhook payload.');
        }

        $status = PaymentStatus::tryFrom((string) $data['status']);

        if ($status === null) {
            return null;
        }

        return new WebhookEvent(
            eventId: (string) $data['id'],
            type: (string) $data['type'],
            state: new GatewayPaymentState($status, $data['charge'] ?? null, $data['failure_reason'] ?? null),
            paymentId: $data['payment_id'] ?? null,
            providerReference: (string) $data['reference'],
            providerPaymentReference: $data['charge'] ?? null,
        );
    }

    public function refundPayment(Payment $payment, ?string $reason = null): string
    {
        $reference = (string) $payment->provider_reference;
        $entry = $this->ledger($reference);

        if ($entry['status'] !== PaymentStatus::Succeeded->value) {
            throw new PaymentGatewayException('Only captured sandbox payments can be refunded.');
        }

        $refund = 'sbx_re_'.Str::lower(Str::random(16));
        $this->writeLedger($reference, [...$entry, 'status' => PaymentStatus::Refunded->value, 'refund' => $refund]);

        return $refund;
    }

    public function getPaymentStatus(Payment $payment): PaymentStatus
    {
        return $this->verifyPayment($payment)->status;
    }

    /**
     * Simulate the shopper completing or abandoning the hosted checkout and
     * return the signed webhook the provider would deliver.
     *
     * @return array{payload: string, headers: array<string, string>}
     */
    public function simulateOutcome(Payment $payment, bool $approved): array
    {
        $reference = (string) $payment->provider_reference;
        $entry = $this->ledger($reference);
        $status = $approved ? PaymentStatus::Succeeded : PaymentStatus::Failed;

        $entry['status'] = $status->value;
        $entry['charge'] = $approved ? 'sbx_ch_'.Str::lower(Str::random(16)) : null;
        $entry['failure_reason'] = $approved ? null : 'The sandbox payment was declined.';
        $this->writeLedger($reference, $entry);

        $payload = (string) json_encode([
            'id' => 'sbx_evt_'.Str::lower(Str::random(24)),
            'type' => $approved ? 'payment.succeeded' : 'payment.failed',
            'reference' => $reference,
            'payment_id' => $payment->id,
            'status' => $status->value,
            'charge' => $entry['charge'],
            'failure_reason' => $entry['failure_reason'],
        ]);

        return ['payload' => $payload, 'headers' => [self::SIGNATURE_HEADER => $this->sign($payload)]];
    }

    public function sign(string $payload): string
    {
        return hash_hmac('sha256', $payload, $this->secret());
    }

    private function secret(): string
    {
        return (string) (config('facematch.payments.sandbox.webhook_secret')
            ?: hash_hmac('sha256', 'sandbox-webhook', (string) config('app.key')));
    }

    /**
     * @return array<string, mixed>
     */
    private function ledger(string $reference): array
    {
        $entry = Cache::get("sandbox-gateway:{$reference}");

        if (! is_array($entry)) {
            throw new PaymentGatewayException('Unknown sandbox payment reference.');
        }

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function writeLedger(string $reference, array $entry): void
    {
        Cache::put("sandbox-gateway:{$reference}", $entry, now()->addDays(30));
    }
}
