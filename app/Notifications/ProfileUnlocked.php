<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ProfileUnlocked extends Notification
{
    use Queueable;

    public function __construct(public readonly string $targetUserId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array{kind: string, target_user_id: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'profile_unlocked',
            'target_user_id' => $this->targetUserId,
            'message' => 'Your payment was confirmed and the profile is now unlocked.',
        ];
    }
}
