<?php

namespace Tests\Feature\Matching;

use App\Enums\SimilarityLevel;
use App\Enums\UserStatus;
use App\Models\MatchingResult;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Matching\MatchEligibility;
use App\Services\Matching\MatchingService;
use Database\Factories\FaceEmbeddingFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

/**
 * Vector search against real pgvector with embeddings of exactly known cosine distance.
 */
class SimilaritySearchTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_matches_are_ranked_by_cosine_distance_and_given_a_similarity_level(): void
    {
        $viewer = $this->matchableUser(1.0);
        $moderate = $this->matchableUser(0.28, 2);
        $verySimilar = $this->matchableUser(0.90, 3);
        $similar = $this->matchableUser(0.35, 4);

        app(MatchingService::class)->refreshFor($viewer);

        $results = $viewer->matchingResults()->orderBy('distance')->get();

        $this->assertSame([$verySimilar->id, $similar->id, $moderate->id], $results->pluck('matched_user_id')->all());
        $this->assertSame(
            [SimilarityLevel::VerySimilar, SimilarityLevel::Similar, SimilarityLevel::Moderate],
            $results->pluck('level')->all(),
        );
        $this->assertEqualsWithDelta(0.10, $results[0]->distance, 1e-5);
        $this->assertEqualsWithDelta(0.65, $results[1]->distance, 1e-5);
        $this->assertEqualsWithDelta(0.72, $results[2]->distance, 1e-5);
    }

    public function test_faces_beyond_the_maximum_distance_are_not_matches(): void
    {
        $viewer = $this->matchableUser(1.0);
        $this->matchableUser(0.05, 2);

        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
        $this->assertSame(0, $viewer->matchingResults()->count());
    }

    public function test_the_viewer_never_matches_themselves(): void
    {
        $viewer = $this->matchableUser(1.0);

        app(MatchingService::class)->refreshFor($viewer);

        $this->assertSame(0, MatchingResult::query()->count());
    }

    public function test_each_match_is_mirrored_to_the_other_user(): void
    {
        $viewer = $this->matchableUser(1.0);
        $other = $this->matchableUser(0.8, 2);

        app(MatchingService::class)->refreshFor($viewer);

        $mirrored = $other->matchingResults()->sole();

        $this->assertSame($viewer->id, $mirrored->matched_user_id);
        $this->assertSame($viewer->primaryPhoto->id, $mirrored->matched_photo_id);
    }

    public function test_suspended_users_are_excluded(): void
    {
        $this->assertExcluded(function (User $candidate): void {
            $candidate->forceFill(['status' => UserStatus::Suspended])->save();
        });
    }

    public function test_users_who_withdrew_consent_are_excluded(): void
    {
        $this->assertExcluded(function (User $candidate): void {
            $candidate->consents()->update(['withdrawn_at' => now()]);
        });
    }

    public function test_users_who_opted_out_of_discovery_are_excluded(): void
    {
        $this->assertExcluded(function (User $candidate): void {
            $candidate->matchingPreference()->update(['is_discoverable' => false]);
        });
    }

    public function test_users_with_an_unverified_email_are_excluded(): void
    {
        $this->assertExcluded(function (User $candidate): void {
            $candidate->forceFill(['email_verified_at' => null])->save();
        });
    }

    public function test_users_with_an_incomplete_profile_are_excluded(): void
    {
        $this->assertExcluded(function (User $candidate): void {
            $candidate->profile()->update(['completed_at' => null]);
        });
    }

    public function test_deleted_accounts_are_excluded(): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);
        app(MatchingService::class)->refreshFor($viewer);

        $candidate->delete();

        $this->assertSame(0, $viewer->matchingResults()->count());
        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
    }

    public function test_users_the_viewer_has_blocked_are_excluded(): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);
        UserBlock::query()->create(['blocker_id' => $viewer->id, 'blocked_id' => $candidate->id]);

        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
    }

    public function test_users_who_blocked_the_viewer_are_excluded(): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);
        UserBlock::query()->create(['blocker_id' => $candidate->id, 'blocked_id' => $viewer->id]);

        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
    }

    public function test_only_the_primary_photo_of_a_user_is_matched(): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);

        $secondPhoto = $candidate->photos()->create([
            ...$candidate->primaryPhoto->only(['disk', 'mime_type', 'size_bytes', 'width', 'height']),
            'path' => 'photos/second.jpg',
            'thumbnail_path' => 'photos/second_thumb.jpg',
            'content_hash' => hash('sha256', 'second'),
            'status' => 'processed',
        ]);
        $candidate->faceEmbeddings()->create([
            'user_id' => $candidate->id,
            'user_photo_id' => $secondPhoto->id,
            'embedding' => FaceEmbeddingFactory::unitVector(0.95, 5),
            'model_version' => config('facematch.embedding.model_version'),
        ]);
        app(MatchEligibility::class)->sync($candidate);

        app(MatchingService::class)->refreshFor($viewer);

        $match = $viewer->matchingResults()->sole();

        $this->assertSame($candidate->primaryPhoto->id, $match->matched_photo_id);
        $this->assertEqualsWithDelta(0.10, $match->distance, 1e-5);
    }

    public function test_embeddings_from_another_model_version_are_not_searchable(): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);
        $candidate->faceEmbeddings()->update(['model_version' => 'legacy-model']);
        app(MatchEligibility::class)->sync($candidate);

        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
    }

    public function test_refreshing_removes_matches_that_no_longer_qualify(): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);
        app(MatchingService::class)->refreshFor($viewer);
        $this->assertSame(1, $viewer->matchingResults()->count());

        UserBlock::query()->create(['blocker_id' => $candidate->id, 'blocked_id' => $viewer->id]);
        app(MatchingService::class)->refreshFor($viewer);

        $this->assertSame(0, $viewer->matchingResults()->count());
        $this->assertSame(0, $candidate->matchingResults()->count());
    }

    public function test_a_previously_viewed_match_stays_viewed_after_a_refresh(): void
    {
        $viewer = $this->matchableUser(1.0);
        $this->matchableUser(0.9, 2);
        app(MatchingService::class)->refreshFor($viewer);
        $viewer->matchingResults()->update(['viewed_at' => now()]);

        app(MatchingService::class)->refreshFor($viewer);

        $this->assertNotNull($viewer->matchingResults()->sole()->viewed_at);
    }

    public function test_a_user_without_a_searchable_embedding_gets_no_matches(): void
    {
        $viewer = $this->onboardedUser();
        $this->matchableUser(1.0);

        $this->assertSame(0, app(MatchingService::class)->refreshFor($viewer));
    }

    /**
     * Assert that a candidate who would otherwise match disappears from search
     * and from existing results once the given change makes them ineligible.
     *
     * @param  callable(User): void  $makeIneligible
     */
    private function assertExcluded(callable $makeIneligible): void
    {
        $viewer = $this->matchableUser(1.0);
        $candidate = $this->matchableUser(0.9, 2);
        $matching = app(MatchingService::class);

        $this->assertSame(1, $matching->refreshFor($viewer));

        $makeIneligible($candidate);
        app(MatchEligibility::class)->sync($candidate->fresh());

        $this->assertSame(0, $viewer->matchingResults()->count(), 'Stored results must be removed immediately.');
        $this->assertSame(0, $matching->refreshFor($viewer), 'Vector search must not return the user.');
        $this->assertSame(0, $matching->visibleResults($viewer)->count());
    }
}
