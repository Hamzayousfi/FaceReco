<?php

namespace App\Services\Messaging;

use App\Exceptions\MessagingNotAllowedException;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Notifications\NewMessageReceived;
use Illuminate\Support\Facades\DB;

class ConversationService
{
    /**
     * Why the sender may not open a conversation with the recipient, or null when allowed.
     */
    public function startDenialReason(User $sender, User $recipient): ?string
    {
        return match (true) {
            $sender->is($recipient) => 'You cannot message yourself.',
            $sender->isSuspended() => 'Your account cannot send messages.',
            $recipient->isSuspended(), $sender->isBlockedWith($recipient) => 'This person is not available.',
            ! $sender->hasUnlocked($recipient) => 'Unlock this profile before sending a message.',
            ! ($recipient->profile->accepts_messages ?? false) => 'This person is not accepting messages.',
            default => null,
        };
    }

    /**
     * Find or create the one-to-one conversation between two users.
     *
     * @throws MessagingNotAllowedException
     */
    public function start(User $sender, User $recipient): Conversation
    {
        $existing = Conversation::query()->where('pair_key', Conversation::pairKey($sender->id, $recipient->id))->first();

        if ($existing !== null) {
            return $existing;
        }

        if (($reason = $this->startDenialReason($sender, $recipient)) !== null) {
            throw new MessagingNotAllowedException($reason);
        }

        $startedToday = Conversation::query()->where('created_by', $sender->id)->where('created_at', '>=', now()->subDay())->count();

        if ($startedToday >= (int) config('facematch.messaging.new_conversations_per_day')) {
            throw new MessagingNotAllowedException('You have started too many conversations today. Please try again tomorrow.');
        }

        return DB::transaction(function () use ($sender, $recipient): Conversation {
            $conversation = Conversation::query()->firstOrCreate(
                ['pair_key' => Conversation::pairKey($sender->id, $recipient->id)],
                ['created_by' => $sender->id],
            );

            foreach ([$sender, $recipient] as $participant) {
                ConversationParticipant::query()->firstOrCreate(['conversation_id' => $conversation->id, 'user_id' => $participant->id]);
            }

            return $conversation;
        });
    }

    /**
     * @throws MessagingNotAllowedException
     */
    public function send(Conversation $conversation, User $sender, string $body): Message
    {
        $recipient = $conversation->otherParticipant($sender);

        if (! $conversation->hasParticipant($sender) || $recipient === null) {
            throw new MessagingNotAllowedException('This conversation is no longer available.');
        }

        if ($sender->isSuspended() || $recipient->isSuspended() || $sender->isBlockedWith($recipient)) {
            throw new MessagingNotAllowedException('You can no longer send messages in this conversation.');
        }

        $recipientHasReplied = $conversation->messages()->where('sender_id', $recipient->id)->exists();

        if (! $recipientHasReplied && $conversation->created_by === $sender->id && ! ($recipient->profile->accepts_messages ?? false)) {
            throw new MessagingNotAllowedException('This person is not accepting messages.');
        }

        $body = trim($body);
        $recentDuplicates = $conversation->messages()
            ->where('sender_id', $sender->id)
            ->where('created_at', '>=', now()->subMinutes(5))
            ->where('body', $body)
            ->count();

        if ($recentDuplicates >= 2) {
            throw new MessagingNotAllowedException('You have already sent this message.');
        }

        $message = DB::transaction(function () use ($conversation, $sender, $body): Message {
            $message = $conversation->messages()->create(['sender_id' => $sender->id, 'body' => $body]);
            $conversation->update(['last_message_at' => $message->created_at]);
            $this->markRead($conversation, $sender);

            return $message;
        });

        $recipient->notify(new NewMessageReceived($conversation->id));

        return $message;
    }

    public function markRead(Conversation $conversation, User $user): void
    {
        ConversationParticipant::query()
            ->where(['conversation_id' => $conversation->id, 'user_id' => $user->id])
            ->update(['last_read_at' => now()]);
    }

    public function unreadCount(User $user): int
    {
        return Message::query()
            ->join('conversation_participants as cp', 'cp.conversation_id', '=', 'messages.conversation_id')
            ->where('cp.user_id', $user->id)
            ->where(fn ($query) => $query->whereNull('messages.sender_id')->orWhere('messages.sender_id', '<>', $user->id))
            ->where(fn ($query) => $query->whereNull('cp.last_read_at')->orWhereColumn('messages.created_at', '>', 'cp.last_read_at'))
            ->count();
    }
}
