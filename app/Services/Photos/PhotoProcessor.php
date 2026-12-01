<?php

namespace App\Services\Photos;

use App\Contracts\FaceAnalysisClient;
use App\Enums\PhotoStatus;
use App\Exceptions\FaceAnalysisUnavailableException;
use App\Jobs\RefreshMatchesJob;
use App\Models\FaceEmbedding;
use App\Models\UserPhoto;
use App\Notifications\PhotoProcessed;
use App\Services\Matching\MatchEligibility;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Runs a stored photo through the AI service and persists the outcome.
 */
class PhotoProcessor
{
    private const array REJECTION_MESSAGES = [
        'no_face' => 'We could not find a face in this photo. Please upload a clear, front-facing photo of yourself.',
        'multiple_faces' => 'This photo contains more than one face. Please upload a photo showing only you.',
        'low_quality' => 'This photo is too blurry, dark or small for matching. Please upload a sharper photo.',
        'invalid_image' => 'This image could not be analysed. Please upload a different photo.',
    ];

    public function __construct(
        private readonly FaceAnalysisClient $client,
        private readonly MatchEligibility $eligibility,
    ) {}

    /**
     * @throws FaceAnalysisUnavailableException when the attempt should be retried
     */
    public function process(UserPhoto $photo): void
    {
        $user = $photo->user;

        if (! $user->hasBiometricConsent()) {
            $photo->update(['status' => PhotoStatus::Pending]);

            return;
        }

        if ($photo->status === PhotoStatus::Processed
            && $photo->embedding?->model_version === config('facematch.embedding.model_version')) {
            return;
        }

        $photo->update(['status' => PhotoStatus::Processing, 'processing_attempts' => $photo->processing_attempts + 1]);

        $bytes = Storage::disk($photo->disk)->get($photo->path);

        if ($bytes === null) {
            $this->reject($photo, 'invalid_image');

            return;
        }

        $result = $this->client->analyze($bytes);

        if (! $result->success || $result->embedding === null) {
            $this->reject($photo, $result->errorCode ?? 'invalid_image', $result->qualityScore);

            return;
        }

        if ($result->modelVersion !== config('facematch.embedding.model_version')) {
            throw new FaceAnalysisUnavailableException(
                "The AI service is running model [{$result->modelVersion}] but the application expects [".config('facematch.embedding.model_version').'].'
            );
        }

        DB::transaction(function () use ($photo, $user, $result): void {
            FaceEmbedding::query()->updateOrCreate(
                ['user_photo_id' => $photo->id],
                [
                    'user_id' => $user->id,
                    'embedding' => $result->embedding,
                    'model_version' => $result->modelVersion,
                    'quality_score' => $result->qualityScore,
                    'is_searchable' => false,
                ],
            );

            $photo->update([
                'status' => PhotoStatus::Processed,
                'quality_score' => $result->qualityScore,
                'failure_code' => null,
                'failure_message' => null,
                'processed_at' => now(),
                'is_primary' => $photo->is_primary || ! $user->photos()->where('is_primary', true)->exists(),
            ]);
        });

        $this->eligibility->sync($user);
        $user->notify(new PhotoProcessed($photo->id, true));

        RefreshMatchesJob::dispatch($user->id);
    }

    /**
     * Record a permanent failure after retries are exhausted.
     */
    public function markFailed(UserPhoto $photo): void
    {
        $photo->update([
            'status' => PhotoStatus::Failed,
            'failure_code' => 'service_unavailable',
            'failure_message' => 'We could not analyse this photo right now. Please try again later.',
        ]);

        $photo->user->notify(new PhotoProcessed($photo->id, false, $photo->failure_message));
    }

    private function reject(UserPhoto $photo, string $code, ?float $qualityScore = null): void
    {
        $message = self::REJECTION_MESSAGES[$code] ?? self::REJECTION_MESSAGES['invalid_image'];

        DB::transaction(function () use ($photo, $code, $message, $qualityScore): void {
            $photo->embedding()->delete();
            $photo->update([
                'status' => PhotoStatus::Rejected,
                'failure_code' => $code,
                'failure_message' => $message,
                'quality_score' => $qualityScore,
                'is_primary' => false,
            ]);
        });

        $this->eligibility->sync($photo->user);
        $photo->user->notify(new PhotoProcessed($photo->id, false, $message));
    }
}
