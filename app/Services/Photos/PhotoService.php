<?php

namespace App\Services\Photos;

use App\Enums\PhotoStatus;
use App\Exceptions\InvalidImageException;
use App\Jobs\ProcessPhotoJob;
use App\Jobs\RefreshMatchesJob;
use App\Models\User;
use App\Models\UserPhoto;
use App\Services\Matching\MatchEligibility;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PhotoService
{
    public function __construct(
        private readonly ImageNormalizer $normalizer,
        private readonly MatchEligibility $eligibility,
    ) {}

    /**
     * Validate, sanitise and privately store an upload, then queue AI processing.
     *
     * @throws ValidationException
     */
    public function store(User $user, UploadedFile $file): UserPhoto
    {
        $limit = (int) config('facematch.photos.max_per_user');

        if ($user->photos()->count() >= $limit) {
            throw ValidationException::withMessages(['photo' => "You can keep up to {$limit} photos. Delete one before uploading another."]);
        }

        $bytes = (string) $file->getContent();
        $hash = hash('sha256', $bytes);

        if ($user->photos()->where('content_hash', $hash)->exists()) {
            throw ValidationException::withMessages(['photo' => 'You have already uploaded this photo.']);
        }

        try {
            $image = $this->normalizer->normalize($bytes);
        } catch (InvalidImageException $exception) {
            throw ValidationException::withMessages(['photo' => $exception->getMessage()]);
        }

        $disk = (string) config('facematch.photos.disk');
        $name = (string) Str::uuid();
        $path = "photos/{$user->id}/{$name}.jpg";
        $thumbnailPath = "photos/{$user->id}/{$name}_thumb.jpg";

        Storage::disk($disk)->put($path, $image->bytes, ['visibility' => 'private']);
        Storage::disk($disk)->put($thumbnailPath, $image->thumbnailBytes, ['visibility' => 'private']);

        $photo = $user->photos()->create([
            'disk' => $disk,
            'path' => $path,
            'thumbnail_path' => $thumbnailPath,
            'mime_type' => 'image/jpeg',
            'size_bytes' => strlen($image->bytes),
            'width' => $image->width,
            'height' => $image->height,
            'content_hash' => $hash,
            'status' => PhotoStatus::Pending,
        ]);

        ProcessPhotoJob::dispatch($photo->id);

        return $photo;
    }

    /**
     * Make a processed photo the one used for matching.
     */
    public function makePrimary(UserPhoto $photo): void
    {
        DB::transaction(function () use ($photo): void {
            UserPhoto::query()->where('user_id', $photo->user_id)->where('is_primary', true)->update(['is_primary' => false]);
            $photo->update(['is_primary' => true]);
        });

        $this->eligibility->sync($photo->user);
        RefreshMatchesJob::dispatch($photo->user_id);
    }

    public function delete(UserPhoto $photo): void
    {
        $user = $photo->user;
        $wasPrimary = $photo->is_primary;

        $photo->delete();
        $this->deleteFiles($photo);

        if ($wasPrimary) {
            $replacement = $user->photos()->where('status', PhotoStatus::Processed)->latest('processed_at')->first();
            $replacement?->update(['is_primary' => true]);
        }

        $this->eligibility->sync($user);
        RefreshMatchesJob::dispatch($user->id);
    }

    public function deleteFiles(UserPhoto $photo): void
    {
        Storage::disk($photo->disk)->delete([$photo->path, $photo->thumbnail_path]);
    }

    /**
     * A short-lived signed URL. Callers must authorise access first.
     *
     * With the default "proxy" strategy the photo is streamed by the
     * application through a signed route bound to the signed-in viewer. The
     * "direct" strategy returns the storage provider's own pre-signed URL.
     */
    public function temporaryUrl(UserPhoto $photo, bool $thumbnail = true, ?User $viewer = null): string
    {
        $expiresAt = now()->addMinutes((int) config('facematch.photos.url_ttl_minutes'));
        $viewer ??= auth()->user();

        if (config('facematch.photos.url_strategy') === 'direct' || ! $viewer instanceof User) {
            return Storage::disk($photo->disk)->temporaryUrl($thumbnail ? $photo->thumbnail_path : $photo->path, $expiresAt);
        }

        return URL::temporarySignedRoute('media.photo', $expiresAt, [
            'photo' => $photo->id,
            'variant' => $thumbnail ? 'thumb' : 'full',
            'viewer' => $viewer->id,
        ]);
    }
}
