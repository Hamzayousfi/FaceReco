<?php

namespace App\Services\Matching;

use App\Enums\PhotoStatus;
use App\Models\FaceEmbedding;
use App\Models\MatchingResult;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for whether a user may appear in, and use, matching.
 *
 * The outcome is denormalised onto face_embeddings.is_searchable so the
 * vector index only ever contains discoverable users.
 */
class MatchEligibility
{
    public function isEligible(User $user): bool
    {
        $user->loadMissing(['matchingPreference', 'profile']);

        return ! $user->isSuspended()
            && $user->hasVerifiedEmail()
            && $user->hasCompletedProfile()
            && $user->hasBiometricConsent()
            && ($user->matchingPreference === null || $user->matchingPreference->is_discoverable);
    }

    /**
     * Recalculate which of the user's embeddings are searchable and remove the
     * user from other people's results when they are no longer discoverable.
     */
    public function sync(User $user): bool
    {
        $user->unsetRelation('matchingPreference')->unsetRelation('profile');
        $eligible = $this->isEligible($user);

        DB::transaction(function () use ($user, $eligible): void {
            FaceEmbedding::query()->where('user_id', $user->id)->update(['is_searchable' => false]);

            if ($eligible) {
                FaceEmbedding::query()
                    ->where('user_id', $user->id)
                    ->where('model_version', config('facematch.embedding.model_version'))
                    ->whereHas('photo', fn ($query) => $query->where('is_primary', true)->where('status', PhotoStatus::Processed))
                    ->update(['is_searchable' => true]);
            }

            if (! $this->isSearchable($user)) {
                MatchingResult::query()
                    ->where('matched_user_id', $user->id)
                    ->pluck('user_id')
                    ->push($user->id)
                    ->each(fn (string $userId) => Cache::forget(MatchingService::summaryKey($userId)));

                MatchingResult::query()
                    ->where('user_id', $user->id)
                    ->orWhere('matched_user_id', $user->id)
                    ->delete();
            }
        });

        return $eligible;
    }

    public function isSearchable(User $user): bool
    {
        return FaceEmbedding::query()->where('user_id', $user->id)->where('is_searchable', true)->exists();
    }
}
