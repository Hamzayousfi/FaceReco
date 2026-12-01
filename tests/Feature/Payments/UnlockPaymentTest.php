<?php

namespace Tests\Feature\Payments;

use App\Enums\PaymentStatus;
use App\Enums\UnlockStatus;
use App\Jobs\RefundDuplicatePaymentJob;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\PaymentService;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class UnlockPaymentTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_checkout_creates_a_payment_priced_by_the_server_and_redirects_to_the_provider(): void
    {
        [$buyer, $target] = $this->matchedPair();

        $response = $this->actingAs($buyer)->post(route('unlocks.store', $target), ['amount_minor' => 1, 'currency' => 'XXX']);

        $payment = Payment::query()->sole();

        $response->assertRedirect($payment->checkout_url);
        $this->assertSame(100, $payment->amount_minor);
        $this->assertSame('USD', $payment->currency);
        $this->assertSame(PaymentStatus::Processing, $payment->status);
        $this->assertSame([$buyer->id, $target->id], [$payment->user_id, $payment->target_user_id]);
        $this->assertSame(0, ProfileUnlock::query()->count());
    }

    public function test_the_price_comes_from_the_administrator_settings(): void
    {
        [$buyer, $target] = $this->matchedPair();
        app(ApplicationSettings::class)->set('unlock_price_minor', 250);
        app(ApplicationSettings::class)->set('unlock_currency', 'EUR');

        $this->actingAs($buyer)->post(route('unlocks.store', $target));

        $payment = Payment::query()->sole();

        $this->assertSame([250, 'EUR'], [$payment->amount_minor, $payment->currency]);
    }

    public function test_a_verified_successful_webhook_unlocks_the_profile(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);

        $this->deliverWebhook($payment, approved: true)->assertOk()->assertJson(['status' => 'processed']);

        $unlock = ProfileUnlock::query()->sole();

        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame([$buyer->id, $target->id, $payment->id], [$unlock->user_id, $unlock->target_user_id, $unlock->payment_id]);
        $this->assertSame([100, 'USD', UnlockStatus::Active], [$unlock->amount_minor, $unlock->currency, $unlock->status]);
        $this->assertTrue($buyer->hasUnlocked($target));
        $this->assertTrue(AuditLog::query()->where('action', 'payment.succeeded')->where('subject_id', $payment->id)->exists());
    }

    public function test_a_failed_payment_does_not_unlock_the_profile(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);

        $this->deliverWebhook($payment, approved: false)->assertOk();

        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);
        $this->assertNotNull($payment->failure_reason);
        $this->assertSame(0, ProfileUnlock::query()->count());
        $this->assertFalse($buyer->hasUnlocked($target));
    }

    public function test_a_duplicate_webhook_is_processed_only_once(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);
        $webhook = app(SandboxGateway::class)->simulateOutcome($payment, true);

        $this->postWebhook($webhook)->assertJson(['status' => 'processed']);
        $this->postWebhook($webhook)->assertOk()->assertJson(['status' => 'duplicate']);

        $this->assertSame(1, ProfileUnlock::query()->count());
        $this->assertSame(1, PaymentWebhookEvent::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'payment.succeeded')->count());
    }

    public function test_a_webhook_with_an_invalid_signature_is_rejected(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);
        $webhook = app(SandboxGateway::class)->simulateOutcome($payment, true);

        $this->call('POST', route('webhooks.payments', 'sandbox'), server: [
            'HTTP_X_SANDBOX_SIGNATURE' => str_repeat('0', 64),
            'CONTENT_TYPE' => 'application/json',
        ], content: $webhook['payload'])->assertStatus(400);

        $this->assertSame(PaymentStatus::Processing, $payment->refresh()->status);
        $this->assertSame(0, ProfileUnlock::query()->count());
    }

    public function test_a_tampered_webhook_payload_is_rejected(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);
        $webhook = app(SandboxGateway::class)->simulateOutcome($payment, false);
        $webhook['payload'] = str_replace('"failed"', '"succeeded"', $webhook['payload']);

        $this->postWebhook($webhook)->assertStatus(400);

        $this->assertSame(0, ProfileUnlock::query()->count());
    }

    public function test_webhooks_for_unknown_providers_are_not_accepted(): void
    {
        $this->postJson(route('webhooks.payments', 'unknown'), ['id' => 'evt_1'])->assertNotFound();
    }

    public function test_returning_from_checkout_does_not_unlock_without_provider_confirmation(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);

        app(PaymentService::class)->verify($payment);

        $this->assertSame(PaymentStatus::Processing, $payment->refresh()->status);
        $this->assertSame(0, ProfileUnlock::query()->count());
    }

    public function test_server_side_verification_unlocks_when_the_provider_reports_success(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);
        app(SandboxGateway::class)->simulateOutcome($payment, true);

        app(PaymentService::class)->verify($payment);

        $this->assertSame(PaymentStatus::Succeeded, $payment->refresh()->status);
        $this->assertTrue($buyer->hasUnlocked($target));
    }

    public function test_an_already_unlocked_profile_cannot_be_paid_for_again(): void
    {
        [$buyer, $target] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $buyer->id, 'target_user_id' => $target->id]);
        $paymentsBefore = Payment::query()->count();

        $this->actingAs($buyer)->post(route('unlocks.store', $target))->assertRedirect(route('matches.index'));

        $this->assertSame($paymentsBefore, Payment::query()->count());
    }

    public function test_starting_checkout_twice_reuses_the_open_payment(): void
    {
        [$buyer, $target] = $this->matchedPair();

        $this->actingAs($buyer)->post(route('unlocks.store', $target));
        $this->actingAs($buyer)->post(route('unlocks.store', $target));

        $this->assertSame(1, Payment::query()->count());
    }

    public function test_a_second_successful_payment_for_the_same_profile_is_refunded_not_double_unlocked(): void
    {
        Queue::fake([RefundDuplicatePaymentJob::class]);
        [$buyer, $target] = $this->matchedPair();
        $first = $this->startCheckout($buyer, $target);
        $second = Payment::factory()->create(['user_id' => $buyer->id, 'target_user_id' => $target->id, 'provider_reference' => null, 'status' => PaymentStatus::Pending]);
        $session = app(SandboxGateway::class)->createPayment($second, 'http://localhost/return', 'http://localhost/cancel');
        $second->update(['provider_reference' => $session->reference, 'status' => PaymentStatus::Processing]);

        $this->deliverWebhook($first, approved: true);
        $this->deliverWebhook($second, approved: true);

        $this->assertSame(1, ProfileUnlock::query()->count());
        $this->assertSame($first->id, ProfileUnlock::query()->sole()->payment_id);
        Queue::assertPushed(RefundDuplicatePaymentJob::class, fn (RefundDuplicatePaymentJob $job): bool => $job->paymentId === $second->id);
    }

    public function test_only_matches_can_be_unlocked(): void
    {
        $buyer = $this->matchableUser(1.0);
        $stranger = $this->matchableUser(0.05, 2);

        $this->actingAs($buyer)->post(route('unlocks.store', $stranger))->assertRedirect(route('matches.index'));

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_users_cannot_unlock_their_own_profile(): void
    {
        $buyer = $this->matchableUser(1.0);

        $this->actingAs($buyer)->post(route('unlocks.store', $buyer))->assertRedirect(route('matches.index'));

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_unverified_users_cannot_reach_paid_features(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $buyer->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($buyer)->post(route('unlocks.store', $target))->assertRedirect(route('verification.notice'));

        $this->assertSame(0, Payment::query()->count());
    }

    public function test_refunding_a_payment_revokes_the_unlock(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);
        $this->deliverWebhook($payment, approved: true);

        app(PaymentService::class)->refund($payment->refresh(), 'Requested by customer');

        $this->assertSame(PaymentStatus::Refunded, $payment->refresh()->status);
        $this->assertNotNull($payment->refund_reference);
        $this->assertSame(UnlockStatus::Refunded, ProfileUnlock::query()->sole()->status);
        $this->assertFalse($buyer->hasUnlocked($target));
    }

    public function test_a_refunded_profile_can_be_unlocked_again_with_a_new_payment(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $first = $this->startCheckout($buyer, $target);
        $this->deliverWebhook($first, approved: true);
        app(PaymentService::class)->refund($first->refresh(), 'Requested by customer');

        $second = $this->startCheckout($buyer, $target);
        $this->deliverWebhook($second, approved: true);

        $unlock = ProfileUnlock::query()->sole();

        $this->assertNotSame($first->id, $second->id);
        $this->assertSame([$second->id, UnlockStatus::Active], [$unlock->payment_id, $unlock->status]);
    }

    public function test_a_failed_or_refunded_payment_cannot_be_refunded(): void
    {
        $payment = Payment::factory()->create(['status' => PaymentStatus::Failed]);

        $this->expectExceptionMessage('Only succeeded payments can be refunded.');

        app(PaymentService::class)->refund($payment);
    }

    public function test_stale_unpaid_checkouts_are_expired(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);
        $this->travel(2)->hours();

        $this->assertSame(1, app(PaymentService::class)->expireStale());
        $this->assertSame(PaymentStatus::Failed, $payment->refresh()->status);
        $this->assertSame(0, ProfileUnlock::query()->count());
    }

    public function test_a_user_cannot_view_another_users_payment(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = $this->startCheckout($buyer, $target);

        $this->actingAs($target)->get(route('payments.return', $payment))->assertForbidden();
    }

    private function startCheckout(User $buyer, User $target): Payment
    {
        return app(PaymentService::class)->startUnlockCheckout($buyer, $target);
    }

    private function deliverWebhook(Payment $payment, bool $approved): TestResponse
    {
        return $this->postWebhook(app(SandboxGateway::class)->simulateOutcome($payment, $approved));
    }

    /**
     * @param  array{payload: string, headers: array<string, string>}  $webhook
     */
    private function postWebhook(array $webhook): TestResponse
    {
        return $this->call('POST', route('webhooks.payments', 'sandbox'), server: [
            'HTTP_X_SANDBOX_SIGNATURE' => $webhook['headers'][SandboxGateway::SIGNATURE_HEADER],
            'CONTENT_TYPE' => 'application/json',
        ], content: $webhook['payload']);
    }
}
