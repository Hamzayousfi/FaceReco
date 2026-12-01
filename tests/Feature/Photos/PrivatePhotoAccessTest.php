<?php

namespace Tests\Feature\Photos;

use App\Models\User;
use App\Models\UserPhoto;
use App\Services\Photos\PhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class PrivatePhotoAccessTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    private UserPhoto $photo;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->viewer = $this->onboardedUser();
        $this->photo = UserPhoto::factory()->processed()->create();
        Storage::disk('local')->put($this->photo->thumbnail_path, 'thumbnail-bytes');
        Storage::disk('local')->put($this->photo->path, 'full-bytes');
    }

    public function test_a_signed_url_serves_the_photo_to_the_member_it_was_issued_to(): void
    {
        $url = app(PhotoService::class)->temporaryUrl($this->photo, thumbnail: true, viewer: $this->viewer);

        $response = $this->actingAs($this->viewer)->get($url)->assertOk();

        $this->assertSame('thumbnail-bytes', $response->streamedContent());
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    public function test_a_signed_url_does_not_work_for_another_member(): void
    {
        $url = app(PhotoService::class)->temporaryUrl($this->photo, viewer: $this->viewer);

        $this->actingAs($this->onboardedUser())->get($url)->assertForbidden();
    }

    public function test_a_signed_url_does_not_work_for_guests(): void
    {
        $url = app(PhotoService::class)->temporaryUrl($this->photo, viewer: $this->viewer);

        $this->get($url)->assertRedirect(route('login'));
    }

    public function test_a_signed_url_expires(): void
    {
        $url = app(PhotoService::class)->temporaryUrl($this->photo, viewer: $this->viewer);

        $this->travel((int) config('facematch.photos.url_ttl_minutes') + 1)->minutes();

        $this->actingAs($this->viewer)->get($url)->assertForbidden();
    }

    public function test_the_url_cannot_be_altered_to_reach_another_photo_or_the_full_size_image(): void
    {
        $other = UserPhoto::factory()->processed()->create();
        $url = app(PhotoService::class)->temporaryUrl($this->photo, thumbnail: true, viewer: $this->viewer);

        $this->actingAs($this->viewer)->get(str_replace($this->photo->id, $other->id, $url))->assertForbidden();
        $this->actingAs($this->viewer)->get(str_replace('/thumb', '/full', $url))->assertForbidden();
    }

    public function test_photos_have_no_unsigned_public_url(): void
    {
        $this->actingAs($this->viewer)
            ->get(route('media.photo', ['photo' => $this->photo->id, 'variant' => 'full', 'viewer' => $this->viewer->id]))
            ->assertForbidden();

        $this->get('/storage/'.$this->photo->path)->assertNotFound();
    }
}
