<?php

namespace Tests\Feature\Matching;

use App\Enums\ContactMethod;
use App\Models\ProfileUnlock;
use App\Models\UserBlock;
use App\Services\Matching\MatchingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

/**
 * What a member can see about a match before and after unlocking.
 */
class MatchBrowsingTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_locked_profile_details_never_reach_the_browser(): void
    {
        [$viewer, $target] = $this->matchedPair($this->privateProfile());

        $response = $this->actingAs($viewer)->get(route('matches.index'));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('matches/Index')
            ->has('matches', 1)
            ->where('matches.0.user_id', $target->id)
            ->where('matches.0.label', 'Anonymous match')
            ->where('matches.0.photo_url', null)
            ->where('matches.0.country', 'DZ')
            ->where('matches.0.city', null)
            ->where('matches.0.age', null)
            ->where('matches.0.is_unlocked', false)
            ->where('matches.0.similarity.level', 'very_similar'));

        $this->assertLockedDataAbsent($response->getContent());
    }

    public function test_the_profile_page_lists_locked_fields_by_name_only(): void
    {
        [$viewer, $target] = $this->matchedPair($this->privateProfile());

        $response = $this->actingAs($viewer)->get(route('matches.show', $target));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('matches/Show')
            ->where('profile.is_unlocked', false)
            ->where('profile.fields', ['country' => 'DZ'])
            ->where('profile.locked_fields', ['Name', 'Age', 'City', 'Biography', 'Interests', 'Languages', 'Contact details'])
            ->where('profile.photo_url', null)
            ->where('can_unlock', true));

        $this->assertLockedDataAbsent($response->getContent());
    }

    public function test_unlocking_reveals_only_what_the_owner_permits(): void
    {
        [$viewer, $target] = $this->matchedPair([
            ...$this->privateProfile(),
            'gender' => 'Secret gender',
            'field_visibility' => ['contact' => 'unlocked', 'bio' => 'hidden'],
        ]);
        ProfileUnlock::factory()->create(['user_id' => $viewer->id, 'target_user_id' => $target->id]);

        $response = $this->actingAs($viewer)->get(route('matches.show', $target));

        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->where('profile.is_unlocked', true)
            ->where('profile.fields.display_name', 'Yasmine Private')
            ->where('profile.fields.city', 'Oran')
            ->where('profile.fields.contact', ['method' => 'email', 'value' => 'yasmine.private@example.com'])
            ->missing('profile.fields.bio')
            ->missing('profile.fields.gender')
            ->where('profile.locked_fields', [])
            ->where('can_unlock', false));

        $this->assertStringNotContainsString('Secret biography text', $response->getContent());
        $this->assertStringNotContainsString('Secret gender', $response->getContent());
        $this->assertStringNotContainsString($target->email, $response->getContent());
    }

    public function test_the_date_of_birth_is_never_exposed_only_the_age(): void
    {
        [$viewer, $target] = $this->matchedPair(['date_of_birth' => '1990-06-15', 'field_visibility' => ['age' => 'public']]);

        $response = $this->actingAs($viewer)->get(route('matches.show', $target));

        $response->assertInertia(fn (AssertableInertia $page) => $page->where('profile.fields.age', $target->profile->age()));
        $this->assertStringNotContainsString('1990-06-15', $response->getContent());
    }

    public function test_match_photos_are_shown_for_free_only_when_the_owner_allows_it(): void
    {
        [$viewer] = $this->matchedPair(['photo_visibility' => 'matches']);

        $this->actingAs($viewer)->get(route('matches.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('matches.0.photo_url', fn (?string $url): bool => $url !== null));
    }

    public function test_private_photos_stay_hidden_even_after_unlocking(): void
    {
        [$viewer, $target] = $this->matchedPair(['photo_visibility' => 'private']);
        ProfileUnlock::factory()->create(['user_id' => $viewer->id, 'target_user_id' => $target->id]);

        $this->actingAs($viewer)->get(route('matches.show', $target))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('profile.photo_url', null));
    }

    public function test_viewing_a_profile_marks_the_match_as_viewed(): void
    {
        [$viewer, $target] = $this->matchedPair();

        $this->actingAs($viewer)->get(route('matches.show', $target))->assertOk();

        $this->assertNotNull($viewer->matchingResults()->sole()->viewed_at);

        $this->actingAs($viewer)->get(route('matches.index', ['hide_viewed' => 1]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('matches', 0));
    }

    public function test_profiles_that_are_not_matches_cannot_be_opened(): void
    {
        $viewer = $this->matchableUser(1.0);
        $stranger = $this->matchableUser(0.05, 2);

        $this->actingAs($viewer)->get(route('matches.show', $stranger))->assertNotFound();
    }

    public function test_a_match_who_blocked_the_viewer_disappears_immediately(): void
    {
        [$viewer, $target] = $this->matchedPair();
        UserBlock::query()->create(['blocker_id' => $target->id, 'blocked_id' => $viewer->id]);

        $this->actingAs($viewer)->get(route('matches.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('matches', 0));
        $this->actingAs($viewer)->get(route('matches.show', $target))->assertNotFound();
    }

    public function test_matches_can_be_filtered_by_country(): void
    {
        $viewer = $this->matchableUser(1.0);
        $algerian = $this->matchableUser(0.9, 2, ['country' => 'DZ']);
        $this->matchableUser(0.8, 3, ['country' => 'FR']);
        app(MatchingService::class)->refreshFor($viewer);

        $this->actingAs($viewer)->get(route('matches.index', ['country' => 'DZ']))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('matches', 1)
                ->where('matches.0.user_id', $algerian->id)
                ->where('summary.count', 2)
                ->has('summary.countries', 2));
    }

    public function test_the_age_filter_only_finds_people_who_show_their_age(): void
    {
        $viewer = $this->matchableUser(1.0);
        $visible = $this->matchableUser(0.9, 2, ['date_of_birth' => now()->subYears(30)->toDateString(), 'field_visibility' => ['age' => 'public']]);
        $this->matchableUser(0.8, 3, ['date_of_birth' => now()->subYears(30)->toDateString()]);
        $this->matchableUser(0.7, 4, ['date_of_birth' => now()->subYears(50)->toDateString(), 'field_visibility' => ['age' => 'public']]);
        app(MatchingService::class)->refreshFor($viewer);

        $this->actingAs($viewer)->get(route('matches.index', ['min_age' => 25, 'max_age' => 35]))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('matches', 1)->where('matches.0.user_id', $visible->id));
    }

    public function test_matches_are_sorted_by_similarity_by_default(): void
    {
        $viewer = $this->matchableUser(1.0);
        $further = $this->matchableUser(0.45, 2);
        $closer = $this->matchableUser(0.9, 3);
        app(MatchingService::class)->refreshFor($viewer);

        $this->actingAs($viewer)->get(route('matches.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('matches.0.user_id', $closer->id)
                ->where('matches.1.user_id', $further->id));
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $viewer = $this->matchableUser(1.0);

        $this->actingAs($viewer)->get(route('matches.index', ['country' => 'ZZZ', 'min_age' => 5]))
            ->assertSessionHasErrors(['country', 'min_age']);
    }

    /**
     * @return array<string, mixed>
     */
    private function privateProfile(): array
    {
        return [
            'display_name' => 'Yasmine Private',
            'country' => 'DZ',
            'city' => 'Oran',
            'bio' => 'Secret biography text',
            'interests' => ['secret-interest'],
            'languages' => ['secret-language'],
            'contact_method' => ContactMethod::Email,
            'contact_value' => 'yasmine.private@example.com',
            'photo_visibility' => 'unlocked',
            'field_visibility' => ['contact' => 'unlocked'],
        ];
    }

    private function assertLockedDataAbsent(string $content): void
    {
        foreach (['Yasmine Private', 'Oran', 'Secret biography text', 'secret-interest', 'secret-language', 'yasmine.private@example.com', 'photos/factory'] as $secret) {
            $this->assertStringNotContainsString($secret, $content);
        }
    }
}
