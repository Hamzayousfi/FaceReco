<?php

namespace Tests\Feature\Photos;

use App\Enums\PhotoStatus;
use App\Jobs\ProcessPhotoJob;
use App\Models\UserPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class PhotoUploadTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Queue::fake();
    }

    public function test_a_valid_photo_is_stored_privately_and_queued_for_processing(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.png', 900, 1200)])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('photos.index'));

        $photo = $user->photos()->sole();

        $this->assertSame(PhotoStatus::Pending, $photo->status);
        $this->assertSame('image/jpeg', $photo->mime_type);
        Storage::disk('local')->assertExists([$photo->path, $photo->thumbnail_path]);
        Storage::disk('public')->assertMissing($photo->path);
        Queue::assertPushed(ProcessPhotoJob::class, fn (ProcessPhotoJob $job): bool => $job->photoId === $photo->id);
    }

    public function test_the_stored_image_is_re_encoded_so_no_exif_metadata_survives(): void
    {
        $user = $this->onboardedUser();
        $upload = UploadedFile::fake()->image('me.jpg', 800, 800);
        file_put_contents($upload->getRealPath(), $this->withExifComment((string) file_get_contents($upload->getRealPath())));

        $this->actingAs($user)->post(route('photos.store'), ['photo' => $upload])->assertSessionHasNoErrors();

        $stored = (string) Storage::disk('local')->get($user->photos()->sole()->path);

        $this->assertStringNotContainsString('SECRET-GPS-LOCATION', $stored);
        $this->assertNotFalse(@imagecreatefromstring($stored));
    }

    public function test_large_images_are_normalised_to_the_configured_maximum_side(): void
    {
        config(['facematch.photos.normalized_max_side' => 1000]);
        $user = $this->onboardedUser();

        $this->actingAs($user)->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 2000, 1500)]);

        $photo = $user->photos()->sole();

        $this->assertSame([1000, 750], [$photo->width, $photo->height]);
    }

    public function test_a_non_image_file_with_an_image_extension_is_rejected(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->createWithContent('me.jpg', '<?php echo "not an image";')])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, $user->photos()->count());
        Queue::assertNothingPushed();
    }

    public function test_unsupported_image_formats_are_rejected(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.gif', 800, 800)])
            ->assertSessionHasErrors('photo');
    }

    public function test_a_corrupted_image_is_rejected(): void
    {
        $user = $this->onboardedUser();
        $source = UploadedFile::fake()->image('me.jpg', 800, 800);
        $bytes = (string) file_get_contents($source->getRealPath());

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->createWithContent('me.jpg', substr($bytes, 0, 200))])
            ->assertSessionHasErrors('photo');

        $this->assertSame(0, $user->photos()->count());
    }

    public function test_images_smaller_than_the_minimum_dimension_are_rejected(): void
    {
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 200, 200)])
            ->assertSessionHasErrors('photo');
    }

    public function test_files_over_the_size_limit_are_rejected(): void
    {
        config(['facematch.photos.max_kilobytes' => 100]);
        $user = $this->onboardedUser();

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 800, 800)->size(500)])
            ->assertSessionHasErrors('photo');
    }

    public function test_the_number_of_photos_per_user_is_limited(): void
    {
        config(['facematch.photos.max_per_user' => 1]);
        $user = $this->onboardedUser();
        UserPhoto::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 800, 800)])
            ->assertSessionHasErrors('photo');

        $this->assertSame(1, $user->photos()->count());
    }

    public function test_the_same_photo_cannot_be_uploaded_twice(): void
    {
        $user = $this->onboardedUser();
        $source = UploadedFile::fake()->image('me.jpg', 800, 800);
        $bytes = (string) file_get_contents($source->getRealPath());

        $this->actingAs($user)->post(route('photos.store'), ['photo' => UploadedFile::fake()->createWithContent('a.jpg', $bytes)])->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('photos.store'), ['photo' => UploadedFile::fake()->createWithContent('b.jpg', $bytes)])->assertSessionHasErrors('photo');

        $this->assertSame(1, $user->photos()->count());
    }

    public function test_photos_cannot_be_uploaded_before_biometric_consent_is_granted(): void
    {
        $user = $this->onboardedUser(consent: false);

        $this->actingAs($user)
            ->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 800, 800)])
            ->assertRedirect(route('consent.show'));

        $this->assertSame(0, $user->photos()->count());
        Queue::assertNothingPushed();
    }

    public function test_a_user_cannot_delete_or_promote_another_users_photo(): void
    {
        $owner = $this->onboardedUser();
        $photo = UserPhoto::factory()->processed()->create(['user_id' => $owner->id]);
        $intruder = $this->onboardedUser();

        $this->actingAs($intruder)->delete(route('photos.destroy', $photo))->assertForbidden();
        $this->actingAs($intruder)->post(route('photos.primary', $photo))->assertForbidden();

        $this->assertNotNull($photo->fresh());
        $this->assertFalse($photo->fresh()->is_primary);
    }

    public function test_deleting_a_photo_removes_its_files(): void
    {
        $user = $this->onboardedUser();
        $this->actingAs($user)->post(route('photos.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 800, 800)]);
        $photo = $user->photos()->sole();

        $this->actingAs($user)->delete(route('photos.destroy', $photo))->assertRedirect(route('photos.index'));

        $this->assertNull($photo->fresh());
        Storage::disk('local')->assertMissing([$photo->path, $photo->thumbnail_path]);
    }

    /**
     * Insert a JPEG comment segment directly after the SOI marker.
     */
    private function withExifComment(string $jpeg): string
    {
        $comment = 'SECRET-GPS-LOCATION 36.7538N 3.0588E';

        return substr($jpeg, 0, 2)."\xFF\xFE".pack('n', strlen($comment) + 2).$comment.substr($jpeg, 2);
    }
}
