<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PhotoProcessed extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $photoId,
        public readonly bool $accepted,
        public readonly ?string $reason = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, photo_id: string, accepted: bool, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'photo_processed',
            'photo_id' => $this->photoId,
            'accepted' => $this->accepted,
            'message' => $this->accepted
                ? 'Your photo is ready and your matches are being refreshed.'
                : ($this->reason ?? 'Your photo could not be used for matching.'),
        ];
    }
}
