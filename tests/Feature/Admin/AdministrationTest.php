<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentStatus;
use App\Enums\ReportStatus;
use App\Enums\UnlockStatus;
use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Models\UserPhoto;
use App\Models\UserReport;
use App\Services\Matching\MatchingService;
use App\Services\Payments\Gateways\SandboxGateway;
use App\Services\Payments\PaymentService;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class AdministrationTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    /**
     * @return array<string, array{0: string}>
     */
    public static function adminPages(): array
    {
        return [
            'dashboard' => ['admin.dashboard'],
            'users' => ['admin.users.index'],
            'reports' => ['admin.reports.index'],
            'payments' => ['admin.payments.index'],
            'unlocks' => ['admin.unlocks.index'],
            'processing' => ['admin.processing.index'],
            'settings' => ['admin.settings.edit'],
        ];
    }

    #[DataProvider('adminPages')]
    public function test_regular_users_cannot_open_admin_pages(string $route): void
    {
        $this->actingAs($this->onboardedUser())->get(route($route))->assertForbidden();
    }

    #[DataProvider('adminPages')]
    public function test_guests_are_redirected_from_admin_pages(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    #[DataProvider('adminPages')]
    public function test_administrators_can_open_admin_pages(string $route): void
    {
        $this->actingAs(User::factory()->administrator()->create())->get(route($route))->assertOk();
    }

    public function test_regular_users_cannot_perform_admin_actions(): void
    {
        $user = $this->onboardedUser();
        $victim = $this->onboardedUser();
        $payment = Payment::factory()->succeeded()->create();
        $report = UserReport::factory()->create();

        $this->actingAs($user)->post(route('admin.users.suspend', $victim), ['reason' => 'Because I can'])->assertForbidden();
        $this->actingAs($user)->post(route('admin.payments.refund', $payment), ['reason' => 'Free money'])->assertForbidden();
        $this->actingAs($user)->patch(route('admin.reports.update', $report), ['status' => 'dismissed'])->assertForbidden();
        $this->actingAs($user)->put(route('admin.settings.update'), ['unlock_price_minor' => 1])->assertForbidden();

        $this->assertSame(UserStatus::Active, $victim->fresh()->status);
        $this->assertSame(PaymentStatus::Succeeded, $payment->fresh()->status);
        $this->assertSame(ReportStatus::Open, $report->fresh()->status);
    }

    public function test_the_dashboard_reports_platform_statistics(): void
    {
        [$buyer, $target] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $buyer->id, 'target_user_id' => $target->id]);
        Payment::factory()->create(['status' => PaymentStatus::Failed]);
        UserReport::factory()->create(['reported_user_id' => $target->id]);
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('admin/Dashboard')
                ->where('stats.opted_in_users', 2)
                ->where('stats.photos_processed', 2)
                ->where('stats.matches', 1)
                ->where('stats.unlocks', 1)
                ->where('stats.revenue', ['1.00 USD'])
                ->where('stats.payment_failures', 1)
                ->where('stats.reported_accounts', 1));
    }

    public function test_suspending_a_user_hides_them_from_matching_and_signs_them_out(): void
    {
        [$viewer, $target] = $this->matchedPair();
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)
            ->post(route('admin.users.suspend', $target), ['reason' => 'Fake profile'])
            ->assertSessionHasNoErrors();

        $target->refresh();

        $this->assertSame([UserStatus::Suspended, 'Fake profile'], [$target->status, $target->suspension_reason]);
        $this->assertSame(0, $viewer->matchingResults()->count());
        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
        $this->assertTrue(AuditLog::query()->where(['action' => 'user.suspended', 'actor_id' => $admin->id, 'subject_id' => $target->id])->exists());

        $this->actingAs($target)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_suspension_requires_a_reason_and_cannot_target_administrators(): void
    {
        $admin = User::factory()->administrator()->create();
        $otherAdmin = User::factory()->administrator()->create();
        $user = $this->onboardedUser();

        $this->actingAs($admin)->post(route('admin.users.suspend', $user), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.users.suspend', $otherAdmin), ['reason' => 'Coup'])->assertStatus(422);
        $this->actingAs($admin)->post(route('admin.users.suspend', $admin), ['reason' => 'Oops'])->assertStatus(422);

        $this->assertSame(UserStatus::Active, $user->fresh()->status);
        $this->assertSame(UserStatus::Active, $otherAdmin->fresh()->status);
    }

    public function test_a_reinstated_user_becomes_discoverable_again(): void
    {
        [$viewer, $target] = $this->matchedPair();
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->post(route('admin.users.suspend', $target), ['reason' => 'Under review']);

        $this->actingAs($admin)->post(route('admin.users.reinstate', $target))->assertSessionHasNoErrors();

        $this->assertSame(UserStatus::Active, $target->fresh()->status);
        $this->assertSame(1, app(MatchingService::class)->refreshFor($viewer));
    }

    public function test_an_administrator_can_refund_a_payment_which_revokes_the_unlock(): void
    {
        [$buyer, $target] = $this->matchedPair();
        $payment = app(PaymentService::class)->startUnlockCheckout($buyer, $target);
        $webhook = app(SandboxGateway::class)->simulateOutcome($payment, true);
        app(PaymentService::class)->handleWebhook('sandbox', $webhook['payload'], $webhook['headers']);
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)
            ->post(route('admin.payments.refund', $payment), ['reason' => 'Customer request'])
            ->assertSessionHasNoErrors();

        $this->assertSame([PaymentStatus::Refunded, 'Customer request'], [$payment->refresh()->status, $payment->refund_reason]);
        $this->assertSame(UnlockStatus::Refunded, ProfileUnlock::query()->sole()->status);
        $this->assertTrue(AuditLog::query()->where(['action' => 'payment.refund_requested', 'actor_id' => $admin->id])->exists());
    }

    public function test_an_administrator_can_resolve_a_report(): void
    {
        $report = UserReport::factory()->create();
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)
            ->patch(route('admin.reports.update', $report), ['status' => 'resolved', 'resolution_note' => 'Account suspended.'])
            ->assertSessionHasNoErrors();

        $report->refresh();

        $this->assertSame([ReportStatus::Resolved, $admin->id, 'Account suspended.'], [$report->status, $report->resolved_by, $report->resolution_note]);
        $this->assertNotNull($report->resolved_at);
    }

    public function test_an_administrator_can_change_pricing_and_policy_versions(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'unlock_price_minor' => 199,
            'unlock_currency' => 'eur',
            'supported_currencies' => ['usd', 'eur'],
            'terms_version' => '2027-02-01',
            'privacy_version' => '2027-02-01',
            'consent_policy_version' => '2027-02-01',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));

        $settings = app(ApplicationSettings::class);

        $this->assertSame([199, 'EUR', ['USD', 'EUR']], [$settings->unlockPriceMinor(), $settings->unlockCurrency(), $settings->supportedCurrencies()]);
        $this->assertSame('2027-02-01', $settings->consentPolicyVersion());
        $this->assertSame('1.99 EUR', $settings->formattedUnlockPrice());
    }

    public function test_the_default_currency_must_be_a_supported_currency(): void
    {
        $admin = User::factory()->administrator()->create();

        $this->actingAs($admin)->put(route('admin.settings.update'), [
            'unlock_price_minor' => 100,
            'unlock_currency' => 'GBP',
            'supported_currencies' => ['USD'],
            'terms_version' => '1',
            'privacy_version' => '1',
            'consent_policy_version' => '1',
        ])->assertSessionHasErrors('unlock_currency');
    }

    public function test_admin_pages_never_expose_biometric_data_or_photo_locations(): void
    {
        [, $target] = $this->matchedPair();
        $admin = User::factory()->administrator()->create();

        $content = $this->actingAs($admin)->get(route('admin.users.show', $target))->assertOk()->getContent()
            .$this->actingAs($admin)->get(route('admin.processing.index'))->assertOk()->getContent();

        $photo = UserPhoto::query()->where('user_id', $target->id)->sole();

        $this->assertStringNotContainsString('embedding', $content);
        $this->assertStringNotContainsString($photo->path, $content);
        $this->assertStringNotContainsString(str_replace('/', '\/', $photo->path), $content);
    }
}
