<?php

namespace App\Services\Privacy;

use App\Enums\ConsentType;
use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhotoJob;
use App\Models\FaceEmbedding;
use App\Models\MatchingResult;
use App\Models\User;
use App\Models\UserConsent;
use App\Services\Audit\AuditLogger;
use App\Services\Matching\MatchEligibility;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Support\Facades\DB;

class ConsentService
{
    public function __construct(
        private readonly ApplicationSettings $settings,
        private readonly MatchEligibility $eligibility,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Record explicit opt-in consent to biometric matching.
     */
    public function grant(User $user): UserConsent
    {
        $version = $this->settings->consentPolicyVersion();
        $current = $user->activeBiometricConsent()->first();

        if ($current !== null && $current->policy_version === $version) {
            return $current;
        }

        $consent = DB::transaction(function () use ($user, $version): UserConsent {
            $user->consents()
                ->where('type', ConsentType::BiometricMatching)
                ->whereNull('withdrawn_at')
                ->update(['withdrawn_at' => now()]);

            return $user->consents()->create([
                'type' => ConsentType::BiometricMatching,
                'policy_version' => $version,
                'granted_at' => now(),
            ]);
        });

        $this->audit->record('consent.granted', $consent, ['policy_version' => $version], $user);

        $user->photos()
            ->where('status', PhotoStatus::Pending)
            ->pluck('id')
            ->each(fn (string $photoId) => ProcessPhotoJob::dispatch($photoId));

        return $consent;
    }

    /**
     * Withdraw consent: stop matching and erase all biometric data immediately.
     *
     * @return array{withdrawn: bool, embeddings_deleted: int, matches_deleted: int, deleted_at: string|null}
     */
    public function withdraw(User $user): array
    {
        $consent = $user->activeBiometricConsent()->first();

        if ($consent === null) {
            return ['withdrawn' => false, 'embeddings_deleted' => 0, 'matches_deleted' => 0, 'deleted_at' => null];
        }

        $result = DB::transaction(function () use ($user, $consent): array {
            $embeddings = FaceEmbedding::query()->where('user_id', $user->id)->delete();

            $matches = MatchingResult::query()
                ->where('user_id', $user->id)
                ->orWhere('matched_user_id', $user->id)
                ->delete();

            $user->photos()->update([
                'status' => PhotoStatus::Pending,
                'quality_score' => null,
                'processed_at' => null,
                'failure_code' => null,
                'failure_message' => null,
            ]);

            $consent->update(['withdrawn_at' => now(), 'biometric_data_deleted_at' => now()]);

            return [
                'withdrawn' => true,
                'embeddings_deleted' => $embeddings,
                'matches_deleted' => $matches,
                'deleted_at' => now()->toIso8601String(),
            ];
        });

        $this->eligibility->sync($user);

        $this->audit->record('consent.withdrawn', $consent, [
            'embeddings_deleted' => $result['embeddings_deleted'],
        ], $user);

        return $result;
    }
}
