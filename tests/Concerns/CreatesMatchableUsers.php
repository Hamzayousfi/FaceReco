<?php

namespace Tests\Concerns;

use App\Models\FaceEmbedding;
use App\Models\MatchingPreference;
use App\Models\User;
use App\Models\UserConsent;
use App\Models\UserPhoto;
use App\Models\UserProfile;
use App\Services\Matching\MatchEligibility;
use App\Services\Matching\MatchingService;
use Database\Factories\FaceEmbeddingFactory;

trait CreatesMatchableUsers
{
    /**
     * A verified user with a completed profile and active consent, but no photo.
     *
     * @param  array<string, mixed>  $profile
     */
    protected function onboardedUser(array $profile = [], bool $consent = true): User
    {
        $user = User::factory()->create();

        UserProfile::factory()->create(['user_id' => $user->id, ...$profile]);
        MatchingPreference::factory()->create(['user_id' => $user->id]);

        if ($consent) {
            UserConsent::factory()->create(['user_id' => $user->id]);
        }

        return $user;
    }

    /**
     * A fully discoverable user whose embedding has a known cosine similarity
     * to the base vector used by the "viewer" (cosine 1.0).
     *
     * @param  array<string, mixed>  $profile
     */
    protected function matchableUser(float $cosineToBase = 1.0, int $axis = 1, array $profile = []): User
    {
        $user = $this->onboardedUser($profile);
        $photo = UserPhoto::factory()->primary()->create(['user_id' => $user->id]);

        FaceEmbedding::factory()->create([
            'user_id' => $user->id,
            'user_photo_id' => $photo->id,
            'embedding' => FaceEmbeddingFactory::unitVector($cosineToBase, $axis),
        ]);

        app(MatchEligibility::class)->sync($user);

        return $user;
    }

    /**
     * Two discoverable users who already appear in each other's matches.
     *
     * @param  array<string, mixed>  $targetProfile
     * @return array{0: User, 1: User}
     */
    protected function matchedPair(array $targetProfile = []): array
    {
        $viewer = $this->matchableUser(1.0);
        $target = $this->matchableUser(0.8, 2, $targetProfile);

        app(MatchingService::class)->refreshFor($viewer);

        return [$viewer, $target];
    }
}
