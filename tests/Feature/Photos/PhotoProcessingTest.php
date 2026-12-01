<?php

namespace Tests\Feature\Photos;

use App\Enums\PhotoStatus;
use App\Exceptions\FaceAnalysisUnavailableException;
use App\Jobs\ProcessPhotoJob;
use App\Jobs\RefreshMatchesJob;
use App\Models\FaceEmbedding;
use App\Models\User;
use App\Models\UserPhoto;
use App\Services\Photos\PhotoProcessor;
use Database\Factories\FaceEmbeddingFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class PhotoProcessingTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    private User $user;

    private UserPhoto $photo;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake([RefreshMatchesJob::class]);
        Http::preventStrayRequests();
        config(['facematch.ai.url' => 'http://ai.test', 'facematch.ai.token' => 'test-token']);

        $this->user = $this->onboardedUser();
        $this->photo = UserPhoto::factory()->create(['user_id' => $this->user->id]);
        Storage::disk('local')->put($this->photo->path, 'jpeg-bytes');
    }

    public function test_a_detected_face_is_stored_as_an_embedding_and_triggers_matching(): void
    {
        $embedding = FaceEmbeddingFactory::unitVector(0.6);
        $this->fakeAiResponse(['embedding' => $embedding, 'quality_score' => 0.87]);

        app(PhotoProcessor::class)->process($this->photo);

        $stored = FaceEmbedding::query()->where('user_photo_id', $this->photo->id)->sole();
        $this->photo->refresh();

        $this->assertEqualsWithDelta($embedding, $stored->embedding, 1e-6);
        $this->assertSame(config('facematch.embedding.model_version'), $stored->model_version);
        $this->assertTrue($stored->is_searchable);
        $this->assertSame(PhotoStatus::Processed, $this->photo->status);
        $this->assertTrue($this->photo->is_primary);
        $this->assertEqualsWithDelta(0.87, $this->photo->quality_score, 1e-6);
        Queue::assertPushed(RefreshMatchesJob::class, fn (RefreshMatchesJob $job): bool => $job->userId === $this->user->id);
    }

    public function test_the_image_is_sent_to_the_ai_service_with_the_private_bearer_token(): void
    {
        $this->fakeAiResponse(['embedding' => FaceEmbeddingFactory::unitVector()]);

        app(PhotoProcessor::class)->process($this->photo);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'http://ai.test/v1/embeddings'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request->isMultipart());
    }

    public function test_a_photo_without_a_face_is_rejected_with_a_helpful_message(): void
    {
        $this->fakeAiResponse(['success' => false, 'face_detected' => false, 'face_count' => 0, 'error_code' => 'no_face']);

        app(PhotoProcessor::class)->process($this->photo);

        $this->photo->refresh();

        $this->assertSame(PhotoStatus::Rejected, $this->photo->status);
        $this->assertSame('no_face', $this->photo->failure_code);
        $this->assertStringContainsString('could not find a face', (string) $this->photo->failure_message);
        $this->assertSame(0, FaceEmbedding::query()->count());
        Queue::assertNotPushed(RefreshMatchesJob::class);
    }

    public function test_a_photo_with_several_faces_is_rejected(): void
    {
        $this->fakeAiResponse(['success' => false, 'face_detected' => true, 'face_count' => 3, 'error_code' => 'multiple_faces']);

        app(PhotoProcessor::class)->process($this->photo);

        $this->assertSame(PhotoStatus::Rejected, $this->photo->refresh()->status);
        $this->assertSame('multiple_faces', $this->photo->failure_code);
        $this->assertSame(0, FaceEmbedding::query()->count());
    }

    public function test_an_ai_service_outage_is_retried_instead_of_storing_anything(): void
    {
        Http::fake(['ai.test/*' => Http::response('upstream error', 503)]);

        try {
            app(PhotoProcessor::class)->process($this->photo);
            $this->fail('An unavailable AI service must raise a retryable exception.');
        } catch (FaceAnalysisUnavailableException) {
            // expected
        }

        $this->assertSame(PhotoStatus::Processing, $this->photo->refresh()->status);
        $this->assertSame(0, FaceEmbedding::query()->count());
    }

    public function test_an_embedding_with_the_wrong_dimensions_is_never_stored(): void
    {
        $this->fakeAiResponse(['embedding' => [0.1, 0.2, 0.3]]);

        $this->expectException(FaceAnalysisUnavailableException::class);

        try {
            app(PhotoProcessor::class)->process($this->photo);
        } finally {
            $this->assertSame(0, FaceEmbedding::query()->count());
        }
    }

    public function test_a_zero_embedding_is_never_stored(): void
    {
        $this->fakeAiResponse(['embedding' => array_fill(0, (int) config('facematch.embedding.dimensions'), 0.0)]);

        $this->expectException(FaceAnalysisUnavailableException::class);

        try {
            app(PhotoProcessor::class)->process($this->photo);
        } finally {
            $this->assertSame(0, FaceEmbedding::query()->count());
        }
    }

    public function test_an_embedding_from_an_unexpected_model_version_is_refused(): void
    {
        $this->fakeAiResponse(['embedding' => FaceEmbeddingFactory::unitVector(), 'model_version' => 'some-other-model']);

        $this->expectException(FaceAnalysisUnavailableException::class);

        try {
            app(PhotoProcessor::class)->process($this->photo);
        } finally {
            $this->assertSame(0, FaceEmbedding::query()->count());
        }
    }

    public function test_the_photo_is_marked_failed_once_retries_are_exhausted(): void
    {
        (new ProcessPhotoJob($this->photo->id))->failed(new FaceAnalysisUnavailableException('down'));

        $this->photo->refresh();

        $this->assertSame(PhotoStatus::Failed, $this->photo->status);
        $this->assertSame('service_unavailable', $this->photo->failure_code);
        $this->assertNotNull($this->photo->failure_message);
    }

    public function test_nothing_is_sent_to_the_ai_service_without_active_consent(): void
    {
        Http::fake();
        $this->user->consents()->update(['withdrawn_at' => now()]);

        app(PhotoProcessor::class)->process($this->photo);

        Http::assertNothingSent();
        $this->assertSame(PhotoStatus::Pending, $this->photo->refresh()->status);
    }

    public function test_an_already_processed_photo_is_not_embedded_again(): void
    {
        Http::fake();
        $this->photo->update(['status' => PhotoStatus::Processed]);
        FaceEmbedding::factory()->create(['user_id' => $this->user->id, 'user_photo_id' => $this->photo->id]);

        app(PhotoProcessor::class)->process($this->photo->fresh());

        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function fakeAiResponse(array $overrides): void
    {
        Http::fake(['ai.test/*' => Http::response([
            'success' => true,
            'face_detected' => true,
            'face_count' => 1,
            'embedding' => null,
            'model_version' => config('facematch.embedding.model_version'),
            'embedding_dimensions' => config('facematch.embedding.dimensions'),
            'quality_score' => 0.9,
            'error_code' => null,
            'message' => null,
            ...$overrides,
        ])]);
    }
}
