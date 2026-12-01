<?php

namespace App\Services\Matching;

use App\Casts\Vector;
use App\Enums\FieldVisibility;
use App\Enums\SimilarityLevel;
use App\Enums\UserStatus;
use App\Models\FaceEmbedding;
use App\Models\MatchingResult;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Vector similarity search between consenting, discoverable users.
 */
class MatchingService
{
    /**
     * Nearest searchable embeddings to the user's own searchable embedding.
     *
     * Only embeddings flagged is_searchable are in the HNSW index, so the query
     * can never return suspended, non-consenting or undiscoverable users.
     *
     * @return Collection<int, object{user_id: string, user_photo_id: string, distance: float}>
     */
    public function nearestTo(User $user): Collection
    {
        $own = $this->searchableEmbedding($user);

        if ($own === null) {
            return collect();
        }

        $vector = Vector::toLiteral($own->embedding);

        return DB::transaction(function () use ($user, $own, $vector): Collection {
            DB::statement('SET LOCAL hnsw.ef_search = '.max(10, (int) config('facematch.matching.ef_search')));
            DB::statement("SET LOCAL hnsw.iterative_scan = 'strict_order'");

            $rows = DB::select(
                <<<'SQL'
                SELECT candidates.user_id, candidates.user_photo_id, candidates.distance
                FROM (
                    SELECT e.user_id, e.user_photo_id, e.embedding <=> ?::vector AS distance
                    FROM face_embeddings e
                    WHERE e.is_searchable
                      AND e.user_id <> ?
                      AND e.model_version = ?
                      AND NOT EXISTS (
                          SELECT 1 FROM user_blocks b
                          WHERE (b.blocker_id = ? AND b.blocked_id = e.user_id)
                             OR (b.blocker_id = e.user_id AND b.blocked_id = ?)
                      )
                    ORDER BY e.embedding <=> ?::vector
                    LIMIT ?
                ) AS candidates
                WHERE candidates.distance <= ?
                ORDER BY candidates.distance
                SQL,
                [
                    $vector, $user->id, $own->model_version, $user->id, $user->id, $vector,
                    (int) config('facematch.matching.limit'), SimilarityLevel::maximumDistance(),
                ],
            );

            return collect($rows);
        });
    }

    /**
     * Recompute and store the user's matches, mirroring each match to the
     * other user so both sides see each other without waiting for a refresh.
     */
    public function refreshFor(User $user): int
    {
        $own = $this->searchableEmbedding($user);

        if ($own === null) {
            MatchingResult::query()->where('user_id', $user->id)->orWhere('matched_user_id', $user->id)->delete();
            $this->forgetSummary($user->id);

            return 0;
        }

        $nearest = $this->nearestTo($user);
        $now = now();
        $rows = [];

        foreach ($nearest as $candidate) {
            $level = SimilarityLevel::fromDistance((float) $candidate->distance);

            if ($level === null) {
                continue;
            }

            $shared = [
                'distance' => (float) $candidate->distance,
                'level' => $level->value,
                'model_version' => $own->model_version,
                'computed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $rows[] = ['id' => (string) Str::uuid7(), 'user_id' => $user->id, 'matched_user_id' => $candidate->user_id, 'matched_photo_id' => $candidate->user_photo_id, ...$shared];
            $rows[] = ['id' => (string) Str::uuid7(), 'user_id' => $candidate->user_id, 'matched_user_id' => $user->id, 'matched_photo_id' => $own->user_photo_id, ...$shared];
        }

        DB::transaction(function () use ($user, $rows, $nearest): void {
            MatchingResult::query()
                ->where('user_id', $user->id)
                ->whereNotIn('matched_user_id', $nearest->pluck('user_id'))
                ->delete();

            MatchingResult::query()
                ->where('matched_user_id', $user->id)
                ->whereNotIn('user_id', $nearest->pluck('user_id'))
                ->delete();

            MatchingResult::query()->upsert(
                $rows,
                ['user_id', 'matched_user_id'],
                ['matched_photo_id', 'distance', 'level', 'model_version', 'computed_at', 'updated_at'],
            );
        });

        $this->forgetSummary($user->id);
        $nearest->each(fn (object $candidate) => $this->forgetSummary($candidate->user_id));

        return $nearest->count();
    }

    /**
     * Stored matches that are still visible to the user right now.
     *
     * Eligibility is re-checked at read time so a stale row can never expose
     * someone who has since opted out, been suspended or blocked the viewer.
     *
     * @param  array{country?: string|null, min_age?: int|null, max_age?: int|null, hide_viewed?: bool, sort?: string|null}  $filters
     * @return Builder<MatchingResult>
     */
    public function visibleResults(User $user, array $filters = []): Builder
    {
        $query = MatchingResult::query()
            ->where('matching_results.user_id', $user->id)
            ->whereHas('matchedUser', fn (Builder $query) => $query->where('status', UserStatus::Active))
            ->whereExists(fn ($query) => $query->selectRaw('1')->from('face_embeddings')
                ->whereColumn('face_embeddings.user_id', 'matching_results.matched_user_id')
                ->where('face_embeddings.is_searchable', true))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('user_blocks')
                ->where(fn ($query) => $query
                    ->where(fn ($query) => $query->where('blocker_id', $user->id)->whereColumn('blocked_id', 'matching_results.matched_user_id'))
                    ->orWhere(fn ($query) => $query->whereColumn('blocker_id', 'matching_results.matched_user_id')->where('blocked_id', $user->id))));

        if (filled($filters['country'] ?? null)) {
            $query->whereHas('matchedUser.profile', fn (Builder $query) => $query
                ->where('country', strtoupper((string) $filters['country']))
                ->whereRaw("coalesce(field_visibility->>'country', ?) = ?", [FieldVisibility::Everyone->value, FieldVisibility::Everyone->value]));
        }

        $minAge = $filters['min_age'] ?? null;
        $maxAge = $filters['max_age'] ?? null;

        if ($minAge !== null || $maxAge !== null) {
            // Only people who show their age publicly can be found by an age filter;
            // otherwise the filter itself would reveal a hidden age.
            $query->whereHas('matchedUser.profile', function (Builder $query) use ($minAge, $maxAge): void {
                $query->whereNotNull('date_of_birth')->whereRaw("field_visibility->>'age' = ?", [FieldVisibility::Everyone->value]);

                if ($minAge !== null) {
                    $query->where('date_of_birth', '<=', now()->subYears((int) $minAge)->toDateString());
                }

                if ($maxAge !== null) {
                    $query->where('date_of_birth', '>', now()->subYears((int) $maxAge + 1)->toDateString());
                }
            });
        }

        if ($filters['hide_viewed'] ?? false) {
            $query->whereNull('viewed_at');
        }

        return ($filters['sort'] ?? null) === 'newest'
            ? $query->orderByDesc('created_at')->orderBy('id')
            : $query->orderBy('distance')->orderBy('id');
    }

    /**
     * Cached summary used by navigation and filter controls.
     *
     * @return array{count: int, countries: list<string>}
     */
    public function summaryFor(User $user): array
    {
        /** @var array{count: int, countries: list<string>} */
        return Cache::remember(self::summaryKey($user->id), (int) config('facematch.matching.cache_ttl'), function () use ($user): array {
            $visible = $this->visibleResults($user)->reorder();

            return [
                'count' => (clone $visible)->count(),
                'countries' => DB::table('user_profiles')
                    ->whereIn('user_id', (clone $visible)->select('matched_user_id'))
                    ->whereNotNull('country')
                    ->whereRaw("coalesce(field_visibility->>'country', ?) = ?", [FieldVisibility::Everyone->value, FieldVisibility::Everyone->value])
                    ->distinct()
                    ->orderBy('country')
                    ->pluck('country')
                    ->all(),
            ];
        });
    }

    public function forgetSummary(string $userId): void
    {
        Cache::forget(self::summaryKey($userId));
    }

    /**
     * Drop every stored match between two users, e.g. after a block.
     */
    public function forgetPair(string $firstUserId, string $secondUserId): void
    {
        MatchingResult::query()
            ->where(fn (Builder $query) => $query->where(['user_id' => $firstUserId, 'matched_user_id' => $secondUserId]))
            ->orWhere(fn (Builder $query) => $query->where(['user_id' => $secondUserId, 'matched_user_id' => $firstUserId]))
            ->delete();

        $this->forgetSummary($firstUserId);
        $this->forgetSummary($secondUserId);
    }

    private function searchableEmbedding(User $user): ?FaceEmbedding
    {
        return FaceEmbedding::query()->where('user_id', $user->id)->where('is_searchable', true)->first();
    }

    public static function summaryKey(string $userId): string
    {
        return "matches:summary:{$userId}";
    }
}
