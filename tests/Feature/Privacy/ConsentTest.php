<?php

namespace Tests\Feature\Privacy;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhotoJob;
use App\Models\FaceEmbedding;
use App\Models\MatchingResult;
use App\Models\UserPhoto;
use App\Services\Matching\MatchingService;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class ConsentTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_matching_pages_redirect_to_the_consent_screen_until_consent_is_granted(): void
    {
        $user = $this->onboardedUser(consent: false);

        $this->actingAs($user)->get(route('matches.index'))->assertRedirect(route('consent.show'));
    }

    public function test_consent_requires_an_explicit_opt_in(): void
    {
        $user = $this->onboardedUser(consent: false);

        $this->actingAs($user)->post(route('consent.store'), ['accepted' => false])->assertSessionHasErrors('accepted');
        $this->actingAs($user)->post(route('consent.store'))->assertSessionHasErrors('accepted');

        $this->assertFalse($user->hasBiometricConsent());
    }

    public function test_granting_consent_records_the_timestamp_and_policy_version(): void
    {
        $this->freezeSecond();
        app(ApplicationSettings::class)->set('consent_policy_version', '2027-01-15');
        $user = $this->onboardedUser(consent: false);

        $this->actingAs($user)->post(route('consent.store'), ['accepted' => true])->assertSessionHasNoErrors();

        $consent = $user->consents()->sole();

        $this->assertSame('2027-01-15', $consent->policy_version);
        $this->assertTrue($consent->granted_at->equalTo(now()));
        $this->assertNull($consent->withdrawn_at);
        $this->assertTrue($user->hasBiometricConsent());
    }

    public function test_granting_consent_queues_photos_that_were_waiting_for_it(): void
    {
        Queue::fake();
        $user = $this->onboardedUser(consent: false);
        $photo = UserPhoto::factory()->create(['user_id' => $user->id, 'status' => PhotoStatus::Pending]);

        $this->actingAs($user)->post(route('consent.store'), ['accepted' => true]);

        Queue::assertPushed(ProcessPhotoJob::class, fn (ProcessPhotoJob $job): bool => $job->photoId === $photo->id);
    }

    public function test_withdrawing_consent_deletes_biometric_data_and_stops_matching(): void
    {
        $this->freezeSecond();
        [$user, $other] = $this->matchedPair();
        $this->assertSame(1, $other->matchingResults()->count());

        $this->actingAs($user)->delete(route('consent.destroy'))->assertRedirect(route('consent.show'));

        $consent = $user->consents()->sole();

        $this->assertFalse($user->hasBiometricConsent());
        $this->assertTrue($consent->withdrawn_at->equalTo(now()));
        $this->assertTrue($consent->biometric_data_deleted_at->equalTo(now()));
        $this->assertSame(0, FaceEmbedding::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, MatchingResult::query()->where('user_id', $user->id)->orWhere('matched_user_id', $user->id)->count());
        $this->assertSame(0, app(MatchingService::class)->refreshFor($other), 'The user must be gone from the vector index.');
        $this->assertSame(1, FaceEmbedding::query()->where('user_id', $other->id)->count(), 'Other users keep their data.');
    }

    public function test_consent_can_be_granted_again_after_withdrawal(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)->delete(route('consent.destroy'));
        $this->actingAs($user)->post(route('consent.store'), ['accepted' => true]);

        $this->assertTrue($user->hasBiometricConsent());
        $this->assertSame(2, $user->consents()->count());
        $this->assertSame(1, $user->consents()->whereNotNull('withdrawn_at')->count());
    }
}
