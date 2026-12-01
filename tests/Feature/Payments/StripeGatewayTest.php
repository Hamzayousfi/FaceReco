<?php

namespace Tests\Feature\Payments;

use App\Enums\PaymentStatus;
use App\Exceptions\InvalidWebhookException;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Services\Payments\Gateways\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

/**
 * The Stripe integration is exercised against faked HTTP only; it has not
 * been run against Stripe's live or test-mode API.
 */
class StripeGatewayTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config([
            'facematch.payments.provider' => 'stripe',
            'facematch.payments.stripe.secret' => 'sk_test_123',
            'facematch.payments.stripe.webhook_secret' => 'whsec_test',
        ]);
    }

    public function test_checkout_session_is_created_with_the_payment_amount_and_idempotency_key(): void
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'])]);
        $payment = Payment::factory()->create(['provider' => 'stripe', 'provider_reference' => null, 'amount_minor' => 150, 'currency' => 'EUR']);

        $session = app(StripeGateway::class)->createPayment($payment, 'https://app.test/return', 'https://app.test/cancel');

        $this->assertSame(['cs_test_1', 'https://checkout.stripe.com/c/pay/cs_test_1'], [$session->reference, $session->redirectUrl]);
        Http::assertSent(function (Request $request) use ($payment): bool {
            return $request->hasHeader('Authorization', 'Bearer sk_test_123')
                && $request->hasHeader('Idempotency-Key', $payment->idempotency_key)
                && $request['mode'] === 'payment'
                && (int) $request['line_items'][0]['price_data']['unit_amount'] === 150
                && $request['line_items'][0]['price_data']['currency'] === 'eur'
                && $request['metadata']['payment_id'] === $payment->id
                && $request['success_url'] === 'https://app.test/return';
        });
    }

    public function test_a_rejected_request_raises_a_gateway_exception(): void
    {
        Http::fake(['api.stripe.com/*' => Http::response(['error' => ['message' => 'Invalid API Key provided']], 401)]);
        $payment = Payment::factory()->create(['provider' => 'stripe', 'provider_reference' => null]);

        $this->expectException(PaymentGatewayException::class);
        $this->expectExceptionMessage('Invalid API Key provided');

        app(StripeGateway::class)->createPayment($payment, 'https://app.test/return', 'https://app.test/cancel');
    }

    public function test_verification_maps_the_session_state(): void
    {
        $payment = Payment::factory()->create(['provider' => 'stripe', 'provider_reference' => 'cs_test_1']);
        Http::fakeSequence('api.stripe.com/v1/checkout/sessions/cs_test_1')
            ->push(['id' => 'cs_test_1', 'status' => 'open', 'payment_status' => 'unpaid'])
            ->push(['id' => 'cs_test_1', 'status' => 'complete', 'payment_status' => 'paid', 'payment_intent' => 'pi_1'])
            ->push(['id' => 'cs_test_1', 'status' => 'expired', 'payment_status' => 'unpaid']);

        $gateway = app(StripeGateway::class);

        $this->assertSame(PaymentStatus::Processing, $gateway->verifyPayment($payment)->status);
        $paid = $gateway->verifyPayment($payment);
        $this->assertSame([PaymentStatus::Succeeded, 'pi_1'], [$paid->status, $paid->paymentReference]);
        $this->assertSame(PaymentStatus::Failed, $gateway->getPaymentStatus($payment));
    }

    public function test_a_signed_checkout_completed_webhook_unlocks_the_profile(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = Payment::factory()->create([
            'user_id' => $buyer->id, 'target_user_id' => $target->id, 'provider' => 'stripe', 'provider_reference' => 'cs_test_1',
        ]);

        $this->postStripeWebhook($this->completedEvent($payment))->assertOk()->assertJson(['status' => 'processed']);

        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
        $this->assertSame('pi_1', $payment->provider_payment_reference);
        $this->assertTrue($buyer->hasUnlocked($target));
    }

    public function test_a_webhook_with_a_bad_signature_is_rejected(): void
    {
        $payment = Payment::factory()->create(['provider' => 'stripe', 'provider_reference' => 'cs_test_1']);

        $this->postStripeWebhook($this->completedEvent($payment), secret: 'whsec_wrong')->assertStatus(400);

        $this->assertSame(PaymentStatus::Processing, $payment->refresh()->status);
        $this->assertSame(0, ProfileUnlock::query()->count());
    }

    public function test_a_replayed_webhook_outside_the_tolerance_window_is_rejected(): void
    {
        $payment = Payment::factory()->create(['provider' => 'stripe', 'provider_reference' => 'cs_test_1']);

        $this->postStripeWebhook($this->completedEvent($payment), timestamp: time() - 3600)->assertStatus(400);

        $this->assertSame(PaymentStatus::Processing, $payment->refresh()->status);
    }

    public function test_an_unpaid_completed_session_does_not_unlock(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = Payment::factory()->create([
            'user_id' => $buyer->id, 'target_user_id' => $target->id, 'provider' => 'stripe', 'provider_reference' => 'cs_test_1',
        ]);
        $event = $this->completedEvent($payment);
        $event['data']['object']['payment_status'] = 'unpaid';

        $this->postStripeWebhook($event)->assertOk();

        $this->assertSame(PaymentStatus::Processing, $payment->refresh()->status);
        $this->assertFalse($buyer->hasUnlocked($target));
    }

    public function test_irrelevant_event_types_are_ignored(): void
    {
        $this->postStripeWebhook(['id' => 'evt_2', 'type' => 'customer.created', 'data' => ['object' => ['id' => 'cus_1']]])
            ->assertOk()
            ->assertJson(['status' => 'ignored']);
    }

    public function test_a_refund_uses_the_payment_intent(): void
    {
        Http::fake(['api.stripe.com/v1/refunds' => Http::response(['id' => 're_1', 'status' => 'succeeded'])]);
        $payment = Payment::factory()->succeeded()->create(['provider' => 'stripe', 'provider_payment_reference' => 'pi_1']);

        $this->assertSame('re_1', app(StripeGateway::class)->refundPayment($payment));
        Http::assertSent(fn (Request $request): bool => $request['payment_intent'] === 'pi_1');
    }

    public function test_signature_verification_requires_a_configured_secret(): void
    {
        config(['facematch.payments.stripe.webhook_secret' => null]);

        $this->expectException(InvalidWebhookException::class);

        app(StripeGateway::class)->processWebhook('{}', ['stripe-signature' => 't=1,v1=abc']);
    }

    /**
     * @return array<string, mixed>
     */
    private function completedEvent(Payment $payment): array
    {
        return [
            'id' => 'evt_1',
            'type' => 'checkout.session.completed',
            'data' => ['object' => [
                'id' => $payment->provider_reference,
                'status' => 'complete',
                'payment_status' => 'paid',
                'payment_intent' => 'pi_1',
                'client_reference_id' => $payment->id,
                'metadata' => ['payment_id' => $payment->id],
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function postStripeWebhook(array $event, string $secret = 'whsec_test', ?int $timestamp = null): TestResponse
    {
        $payload = (string) json_encode($event);
        $timestamp ??= time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

        return $this->call('POST', route('webhooks.payments', 'stripe'), server: [
            'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
            'CONTENT_TYPE' => 'application/json',
        ], content: $payload);
    }
}
