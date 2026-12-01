<?php

namespace App\Services\Payments;

use App\Enums\PaymentStatus;
use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentGatewayException;
use App\Exceptions\UnlockNotAllowedException;
use App\Jobs\RefundDuplicatePaymentJob;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\Data\GatewayPaymentState;
use App\Services\Settings\ApplicationSettings;
use App\Services\Unlocks\UnlockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Payment business logic: checkout creation, verification, webhooks and
 * refunds. A profile is only ever unlocked from here, after the provider
 * has confirmed the money was captured.
 */
class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly UnlockService $unlocks,
        private readonly ApplicationSettings $settings,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Start (or resume) the checkout to unlock a profile. The amount is
     * always taken from server-side settings.
     *
     * @throws UnlockNotAllowedException
     * @throws PaymentGatewayException
     */
    public function startUnlockCheckout(User $buyer, User $target): Payment
    {
        $gateway = $this->gateways->default();

        $payment = DB::transaction(function () use ($buyer, $target, $gateway): Payment {
            $this->unlocks->lockPair($buyer->id, $target->id);
            $this->unlocks->assertCanUnlock($buyer, $target);

            $open = Payment::query()
                ->where(['user_id' => $buyer->id, 'target_user_id' => $target->id, 'provider' => $gateway->name()])
                ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Processing])
                ->where('created_at', '>=', now()->subMinutes((int) config('facematch.payments.pending_ttl_minutes')))
                ->whereNotNull('checkout_url')
                ->latest()
                ->first();

            return $open ?? Payment::query()->create([
                'user_id' => $buyer->id,
                'target_user_id' => $target->id,
                'provider' => $gateway->name(),
                'idempotency_key' => Str::lower(Str::random(48)),
                'amount_minor' => $this->settings->unlockPriceMinor(),
                'currency' => $this->settings->unlockCurrency(),
                'status' => PaymentStatus::Pending,
            ]);
        });

        if ($payment->checkout_url !== null) {
            return $payment;
        }

        try {
            $session = $gateway->createPayment(
                $payment,
                route('payments.return', $payment),
                route('payments.return', ['payment' => $payment, 'cancelled' => 1]),
            );
        } catch (PaymentGatewayException $exception) {
            $this->applyState($payment, new GatewayPaymentState(PaymentStatus::Failed, failureReason: 'The payment provider could not start the checkout.'));

            throw $exception;
        }

        $payment->update([
            'provider_reference' => $session->reference,
            'checkout_url' => $session->redirectUrl,
            'status' => PaymentStatus::Processing,
        ]);

        $this->audit->record('payment.created', $payment, ['amount_minor' => $payment->amount_minor, 'currency' => $payment->currency], $buyer);

        return $payment;
    }

    /**
     * Ask the provider for the payment's real state and apply it. Used when
     * the shopper returns from checkout before the webhook has arrived.
     */
    public function verify(Payment $payment): Payment
    {
        if (! $payment->status->isOpen() || $payment->provider_reference === null) {
            return $payment;
        }

        $state = $this->gateways->gateway($payment->provider)->verifyPayment($payment);

        return $this->applyState($payment, $state);
    }

    /**
     * Authenticate and process a provider webhook exactly once.
     *
     * @param  array<string, string>  $headers
     * @return 'processed'|'duplicate'|'ignored'|'unmatched'
     *
     * @throws InvalidWebhookException
     */
    public function handleWebhook(string $provider, string $payload, array $headers): string
    {
        $event = $this->gateways->gateway($provider)->processWebhook($payload, $headers);

        if ($event === null) {
            return 'ignored';
        }

        return DB::transaction(function () use ($provider, $event): string {
            $inserted = PaymentWebhookEvent::query()->insertOrIgnore([
                'id' => (string) Str::uuid7(),
                'provider' => $provider,
                'event_id' => $event->eventId,
                'event_type' => $event->type,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($inserted === 0) {
                return 'duplicate';
            }

            $payment = Payment::query()
                ->where('provider', $provider)
                ->where(function ($query) use ($event): void {
                    $query->whereRaw('false');

                    if ($event->paymentId !== null && Str::isUuid($event->paymentId)) {
                        $query->orWhere('id', $event->paymentId);
                    }
                    if ($event->providerReference !== null) {
                        $query->orWhere('provider_reference', $event->providerReference);
                    }
                    if ($event->providerPaymentReference !== null) {
                        $query->orWhere('provider_payment_reference', $event->providerPaymentReference);
                    }
                })
                ->first();

            $outcome = 'unmatched';

            if ($payment !== null) {
                $this->applyState($payment, $event->state);
                $outcome = 'processed';
            }

            PaymentWebhookEvent::query()
                ->where(['provider' => $provider, 'event_id' => $event->eventId])
                ->update(['payment_id' => $payment?->id, 'outcome' => $outcome, 'processed_at' => now()]);

            return $outcome;
        });
    }

    /**
     * Refund a captured payment and revoke the unlock it paid for.
     *
     * @throws PaymentGatewayException
     */
    public function refund(Payment $payment, ?string $reason = null, ?User $actor = null): Payment
    {
        if ($payment->status === PaymentStatus::Refunded) {
            return $payment;
        }

        if ($payment->status !== PaymentStatus::Succeeded) {
            throw new PaymentGatewayException('Only succeeded payments can be refunded.');
        }

        $reference = $this->gateways->gateway($payment->provider)->refundPayment($payment, $reason);

        $payment->update(['refund_reference' => $reference, 'refund_reason' => $reason]);
        $this->audit->record('payment.refund_requested', $payment, ['reason' => $reason], $actor);

        return $this->applyState($payment, new GatewayPaymentState(PaymentStatus::Refunded));
    }

    /**
     * Close checkouts that were never completed, after one last check with the provider.
     */
    public function expireStale(): int
    {
        $expired = 0;

        Payment::query()
            ->whereIn('status', [PaymentStatus::Pending, PaymentStatus::Processing])
            ->where('created_at', '<', now()->subMinutes((int) config('facematch.payments.pending_ttl_minutes')))
            ->each(function (Payment $payment) use (&$expired): void {
                try {
                    $payment = $this->verify($payment);
                } catch (PaymentGatewayException) {
                    return;
                }

                if ($payment->status->isOpen()) {
                    $this->applyState($payment, new GatewayPaymentState(PaymentStatus::Failed, failureReason: 'The checkout was not completed in time.'));
                    $expired++;
                }
            });

        return $expired;
    }

    /**
     * Move the payment through its state machine and run the side effects of
     * the new state. Safe to call repeatedly with the same state.
     */
    public function applyState(Payment $payment, GatewayPaymentState $state): Payment
    {
        $refundDuplicate = false;

        $payment = DB::transaction(function () use ($payment, $state, &$refundDuplicate): Payment {
            /** @var Payment $locked */
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($state->paymentReference !== null && $locked->provider_payment_reference === null) {
                $locked->provider_payment_reference = $state->paymentReference;
            }

            if ($locked->status === $state->status || ! $locked->status->canTransitionTo($state->status)) {
                $locked->save();

                return $locked;
            }

            $previous = $locked->status;
            $locked->status = $state->status;

            match ($state->status) {
                PaymentStatus::Succeeded => $locked->fill(['paid_at' => now(), 'failure_reason' => null, 'failed_at' => null]),
                PaymentStatus::Failed => $locked->fill(['failed_at' => now(), 'failure_reason' => Str::limit($state->failureReason ?? 'The payment failed.', 250)]),
                PaymentStatus::Refunded => $locked->fill(['refunded_at' => now()]),
                default => null,
            };

            $locked->save();

            if ($state->status === PaymentStatus::Succeeded) {
                $refundDuplicate = $this->unlocks->fulfil($locked) === null;
            }

            if ($state->status === PaymentStatus::Refunded) {
                $this->unlocks->revokeForPayment($locked);
            }

            $this->audit->record('payment.'.$state->status->value, $locked, [
                'from' => $previous->value,
                'amount_minor' => $locked->amount_minor,
                'currency' => $locked->currency,
            ], $locked->user);

            return $locked;
        });

        if ($refundDuplicate) {
            RefundDuplicatePaymentJob::dispatch($payment->id);
        }

        return $payment;
    }
}
