<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NewMessageReceived extends Notification
{
    use Queueable;

    public function __construct(public readonly string $conversationId) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * The message body is deliberately not copied into the notification.
     *
     * @return array{kind: string, conversation_id: string, message: string}
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'new_message',
            'conversation_id' => $this->conversationId,
            'message' => 'You have a new message.',
        ];
    }
}
