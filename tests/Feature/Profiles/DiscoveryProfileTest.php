<?php

namespace Tests\Feature\Profiles;

use App\Enums\ContactMethod;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class DiscoveryProfileTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_users_without_a_profile_are_sent_to_the_setup_wizard(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('matches.index'))->assertRedirect(route('discovery-profile.setup'));
        $this->actingAs($user)->get(route('consent.show'))->assertRedirect(route('discovery-profile.setup'));
    }

    public function test_the_setup_wizard_is_displayed(): void
    {
        $user = User::factory()->create(['name' => 'Amina B']);

        $this->actingAs($user)
            ->get(route('discovery-profile.setup'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('profile/Setup')
                ->where('profile.display_name', 'Amina B')
                ->has('options.countries'));
    }

    public function test_a_profile_can_be_completed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['username' => 'Amina_92']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('consent.show'));

        $profile = $user->profile()->sole();

        $this->assertSame('amina_92', $profile->username);
        $this->assertSame('DZ', $profile->country);
        $this->assertSame(['music', 'hiking'], $profile->interests);
        $this->assertNotNull($profile->completed_at);
        $this->assertTrue($user->fresh()->hasCompletedProfile());
        $this->assertTrue($user->matchingPreference()->exists());
    }

    public function test_an_existing_profile_can_be_edited(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['display_name' => 'New Name', 'username' => $user->profile->username]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('discovery-profile.edit'));

        $this->assertSame('New Name', $user->profile()->sole()->display_name);
    }

    public function test_users_must_be_adults(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['date_of_birth' => now()->subYears(17)->toDateString()]))
            ->assertSessionHasErrors('date_of_birth');

        $this->assertNull($user->profile()->first());
    }

    public function test_usernames_are_unique(): void
    {
        UserProfile::factory()->create(['username' => 'taken_name']);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['username' => 'Taken_Name']))
            ->assertSessionHasErrors('username');
    }

    public function test_a_contact_value_is_required_for_external_contact_methods(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['contact_method' => ContactMethod::Email->value, 'contact_value' => null]))
            ->assertSessionHasErrors('contact_value');

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['contact_method' => ContactMethod::Email->value, 'contact_value' => 'not-an-email']))
            ->assertSessionHasErrors('contact_value');
    }

    public function test_contact_details_are_encrypted_at_rest(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('discovery-profile.update'), $this->validPayload([
            'contact_method' => ContactMethod::Email->value,
            'contact_value' => 'reach.me@example.com',
        ]))->assertSessionHasNoErrors();

        $this->assertSame('reach.me@example.com', $user->profile()->sole()->contact_value);
        $this->assertStringNotContainsString('reach.me', (string) $user->profile()->toBase()->value('contact_value'));
    }

    public function test_unknown_visibility_fields_and_values_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['field_visibility' => ['email' => 'public']]))
            ->assertSessionHasErrors('field_visibility');

        $this->actingAs($user)
            ->put(route('discovery-profile.update'), $this->validPayload(['field_visibility' => ['bio' => 'everyone-on-earth']]))
            ->assertSessionHasErrors('field_visibility.bio');
    }

    public function test_privacy_settings_can_be_updated(): void
    {
        $user = $this->matchableUser();

        $this->actingAs($user)->put(route('privacy.update'), [
            'is_discoverable' => false,
            'hide_viewed' => true,
            'accepts_messages' => false,
            'photo_visibility' => 'private',
            'field_visibility' => ['bio' => 'hidden'],
        ])->assertSessionHasNoErrors()->assertRedirect(route('privacy.edit'));

        $this->assertFalse($user->matchingPreference()->sole()->is_discoverable);
        $this->assertFalse($user->profile()->sole()->accepts_messages);
        $this->assertSame(0, $user->faceEmbeddings()->where('is_searchable', true)->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validPayload(array $overrides = []): array
    {
        return [
            'display_name' => 'Amina',
            'username' => 'amina_'.fake()->unique()->numerify('####'),
            'date_of_birth' => '1992-04-12',
            'gender' => null,
            'country' => 'DZ',
            'city' => 'Algiers',
            'bio' => 'Hello there.',
            'interests' => ['music', 'hiking'],
            'languages' => ['Arabic', 'French'],
            'contact_method' => null,
            'contact_value' => null,
            'accepts_messages' => true,
            'photo_visibility' => 'matches',
            'field_visibility' => ['age' => 'public'],
            ...$overrides,
        ];
    }
}
