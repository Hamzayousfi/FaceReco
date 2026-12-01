<?php

namespace App\Jobs;

use App\Exceptions\FaceAnalysisUnavailableException;
use App\Models\UserPhoto;
use App\Services\Photos\PhotoProcessor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessPhotoJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 90;

    public int $uniqueFor = 600;

    public function __construct(public readonly string $photoId)
    {
        $this->onQueue('photos');
    }

    public function uniqueId(): string
    {
        return $this->photoId;
    }

    /**
     * Seconds to wait before each retry.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 180];
    }

    /**
     * @throws FaceAnalysisUnavailableException
     */
    public function handle(PhotoProcessor $processor): void
    {
        $photo = UserPhoto::query()->find($this->photoId);

        if ($photo !== null) {
            $processor->process($photo);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $photo = UserPhoto::query()->find($this->photoId);

        if ($photo !== null) {
            app(PhotoProcessor::class)->markFailed($photo);
        }
    }
}
