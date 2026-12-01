<?php

namespace Tests\Feature\Privacy;

use App\Enums\PaymentStatus;
use App\Models\AuditLog;
use App\Models\FaceEmbedding;
use App\Models\MatchingResult;
use App\Models\Payment;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserPhoto;
use App\Models\UserProfile;
use App\Services\Messaging\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_deleting_an_account_removes_all_personal_and_biometric_data(): void
    {
        [$user, $other] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $other->id, 'target_user_id' => $user->id]);

        $this->actingAs($user)
            ->delete(route('profile.destroy'), ['password' => 'password'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->assertNull(User::query()->find($user->id));
        $this->assertSame(0, UserProfile::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, UserConsent::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, UserPhoto::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, FaceEmbedding::query()->where('user_id', $user->id)->count());
        $this->assertSame(0, MatchingResult::query()->where('user_id', $user->id)->orWhere('matched_user_id', $user->id)->count());
        $this->assertSame(0, ProfileUnlock::query()->where('target_user_id', $user->id)->count(), 'Access to a deleted profile is revoked.');
        $this->assertNotNull($other->fresh());
    }

    public function test_photo_files_are_deleted_from_storage(): void
    {
        Storage::fake('local');
        Queue::fake();
        $user = $this->onboardedUser();
        $this->actingAs($user)->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 800, 800)]);
        $photo = $user->photos()->sole();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        Storage::disk('local')->assertMissing([$photo->path, $photo->thumbnail_path]);
    }

    public function test_payment_records_are_retained_without_a_link_to_the_deleted_user(): void
    {
        [$user, $other] = $this->matchedPair();
        $payment = Payment::factory()->succeeded()->create(['user_id' => $user->id, 'target_user_id' => $other->id]);

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        $payment->refresh();

        $this->assertNull($payment->user_id);
        $this->assertSame([PaymentStatus::Succeeded, 100], [$payment->status, $payment->amount_minor]);
    }

    public function test_conversations_of_the_deleted_user_are_removed(): void
    {
        [$user, $other] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $user->id, 'target_user_id' => $other->id]);
        $conversation = app(ConversationService::class)->start($user, $other);
        app(ConversationService::class)->send($conversation, $user, 'Hello');

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        $this->assertNull($conversation->fresh());
    }

    public function test_the_deletion_is_recorded_in_the_audit_log_without_personal_data(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

        $entry = AuditLog::query()->where('action', 'account.deleted')->sole();

        $this->assertNull($entry->actor_id);
        $this->assertStringNotContainsString($user->email, (string) json_encode($entry->metadata));
    }
}
