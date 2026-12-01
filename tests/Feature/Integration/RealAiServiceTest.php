<?php

namespace Tests\Feature\Integration;

use App\Enums\PhotoStatus;
use App\Jobs\RefreshMatchesJob;
use App\Models\FaceEmbedding;
use App\Models\User;
use App\Services\Matching\MatchingService;
use App\Services\Photos\PhotoProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

/**
 * End-to-end: upload -> normalisation -> real FastAPI service -> real model
 * embedding -> pgvector search. Opt-in because it needs the AI service running:
 *
 *   FACEMATCH_E2E_AI_URL=http://127.0.0.1:8001 FACEMATCH_E2E_AI_TOKEN=... php artisan test --group=e2e
 *
 * Face fixtures are the public-domain portraits downloaded by the AI service
 * test suite into ai-service/tests/.fixture-cache.
 */
#[Group('e2e')]
class RealAiServiceTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $url = (string) env('FACEMATCH_E2E_AI_URL');
        $token = (string) env('FACEMATCH_E2E_AI_TOKEN');

        if ($url === '' || $token === '') {
            $this->markTestSkipped('Set FACEMATCH_E2E_AI_URL and FACEMATCH_E2E_AI_TOKEN to run against a live AI service.');
        }

        foreach (['grace_hopper.jpg', 'astronaut.png'] as $fixture) {
            if (! is_file($this->fixture($fixture))) {
                $this->markTestSkipped("Missing face fixture {$fixture}; run the ai-service test suite once to download it.");
            }
        }

        config(['facematch.ai.url' => $url, 'facematch.ai.token' => $token]);
        Http::allowStrayRequests();
        Storage::fake('local');
        Queue::fake([RefreshMatchesJob::class]);
    }

    public function test_a_real_face_photo_produces_a_real_normalised_embedding(): void
    {
        $user = $this->processRealPhoto('grace_hopper.jpg');

        $photo = $user->photos()->sole();
        $embedding = FaceEmbedding::query()->where('user_photo_id', $photo->id)->sole();
        $norm = sqrt(array_sum(array_map(fn (float $v): float => $v * $v, $embedding->embedding)));

        $this->assertSame(PhotoStatus::Processed, $photo->status, (string) $photo->failure_message);
        $this->assertCount(128, $embedding->embedding);
        $this->assertEqualsWithDelta(1.0, $norm, 1e-4);
        $this->assertGreaterThan(0.0, $photo->quality_score);
        $this->assertTrue($embedding->is_searchable);
    }

    public function test_the_same_person_is_much_closer_than_a_different_person(): void
    {
        $original = $this->processRealPhoto('grace_hopper.jpg');
        $samePerson = $this->processRealPhoto('grace_hopper.jpg', brighten: true);
        $differentPerson = $this->processRealPhoto('astronaut.png');

        $nearest = app(MatchingService::class)->nearestTo($original);
        $distances = $nearest->pluck('distance', 'user_id');

        $this->assertTrue($distances->has($samePerson->id), 'The same face must be found as a match.');
        $this->assertLessThan(0.2, $distances[$samePerson->id]);
        $this->assertFalse(
            $distances->has($differentPerson->id) && $distances[$differentPerson->id] < $distances[$samePerson->id] + 0.3,
            'A different person must be far further away than the same person.',
        );
    }

    public function test_an_image_without_a_face_is_rejected_by_the_real_model(): void
    {
        $user = $this->onboardedUser();
        $this->actingAs($user)->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('landscape.jpg', 900, 700)]);
        $photo = $user->photos()->sole();

        app(PhotoProcessor::class)->process($photo);

        $this->assertSame(PhotoStatus::Rejected, $photo->refresh()->status);
        $this->assertSame('no_face', $photo->failure_code);
        $this->assertSame(0, FaceEmbedding::query()->count());
    }

    private function processRealPhoto(string $fixture, bool $brighten = false): User
    {
        $bytes = (string) file_get_contents($this->fixture($fixture));

        if ($brighten) {
            $image = imagecreatefromstring($bytes);
            imagefilter($image, IMG_FILTER_BRIGHTNESS, 25);
            ob_start();
            imagejpeg($image, null, 88);
            $bytes = (string) ob_get_clean();
        }

        $user = $this->onboardedUser();
        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->createWithContent('face.jpg', $bytes)])
            ->assertSessionHasNoErrors();

        app(PhotoProcessor::class)->process($user->photos()->sole());

        return $user;
    }

    private function fixture(string $name): string
    {
        return base_path('ai-service/tests/.fixture-cache/'.$name);
    }
}
