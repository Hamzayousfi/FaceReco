<?php

namespace Tests\Feature\Messaging;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Messaging\ConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesMatchableUsers;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use CreatesMatchableUsers, RefreshDatabase;

    public function test_a_conversation_cannot_be_started_with_a_locked_profile(): void
    {
        [$sender, $recipient] = $this->matchedPair();

        $this->actingAs($sender)->post(route('conversations.store', $recipient))->assertRedirect();

        $this->assertSame(0, Conversation::query()->count());
    }

    public function test_a_conversation_can_be_started_after_unlocking(): void
    {
        [$sender, $recipient] = $this->unlockedPair();

        $this->actingAs($sender)->post(route('conversations.store', $recipient));

        $conversation = Conversation::query()->sole();

        $this->assertEqualsCanonicalizing(
            [$sender->id, $recipient->id],
            $conversation->participants()->pluck('user_id')->all(),
        );
    }

    public function test_starting_a_conversation_twice_reuses_the_same_conversation(): void
    {
        [$sender, $recipient] = $this->unlockedPair();

        $this->actingAs($sender)->post(route('conversations.store', $recipient));
        $this->actingAs($sender)->post(route('conversations.store', $recipient));

        $this->assertSame(1, Conversation::query()->count());
    }

    public function test_a_recipient_who_disabled_messages_cannot_be_contacted(): void
    {
        [$sender, $recipient] = $this->unlockedPair();
        $recipient->profile()->update(['accepts_messages' => false]);

        $this->actingAs($sender)->post(route('conversations.store', $recipient));

        $this->assertSame(0, Conversation::query()->count());
    }

    public function test_a_blocked_user_cannot_start_a_conversation(): void
    {
        [$sender, $recipient] = $this->unlockedPair();
        UserBlock::query()->create(['blocker_id' => $recipient->id, 'blocked_id' => $sender->id]);

        $this->actingAs($sender)->post(route('conversations.store', $recipient));

        $this->assertSame(0, Conversation::query()->count());
    }

    public function test_participants_can_exchange_messages(): void
    {
        [$sender, $recipient, $conversation] = $this->conversation();

        $this->actingAs($sender)
            ->post(route('messages.send', $conversation), ['body' => 'Hello there'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('messages.show', $conversation));

        $this->actingAs($recipient)
            ->post(route('messages.send', $conversation), ['body' => 'Hi!'])
            ->assertSessionHasNoErrors();

        $this->assertSame(
            [[$sender->id, 'Hello there'], [$recipient->id, 'Hi!']],
            $conversation->messages()->oldest()->oldest('id')->get()->map(fn (Message $message): array => [$message->sender_id, $message->body])->all(),
        );
    }

    public function test_an_outsider_cannot_read_or_post_in_a_conversation(): void
    {
        [, , $conversation] = $this->conversation();
        $outsider = $this->onboardedUser();

        $this->actingAs($outsider)->get(route('messages.show', $conversation))->assertForbidden();
        $this->actingAs($outsider)->post(route('messages.send', $conversation), ['body' => 'Let me in'])->assertForbidden();

        $this->assertSame(0, Message::query()->count());
    }

    public function test_messages_cannot_be_sent_after_either_user_blocks_the_other(): void
    {
        [$sender, $recipient, $conversation] = $this->conversation();
        UserBlock::query()->create(['blocker_id' => $recipient->id, 'blocked_id' => $sender->id]);

        $this->actingAs($sender)
            ->post(route('messages.send', $conversation), ['body' => 'Are you there?'])
            ->assertSessionHasErrors('body');

        $this->assertSame(0, Message::query()->count());
    }

    public function test_empty_and_oversized_messages_are_rejected(): void
    {
        [$sender, , $conversation] = $this->conversation();

        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => '   '])->assertSessionHasErrors('body');
        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => str_repeat('a', 2001)])->assertSessionHasErrors('body');
    }

    public function test_repeating_the_same_message_is_treated_as_spam(): void
    {
        [$sender, , $conversation] = $this->conversation();

        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => 'Buy now'])->assertSessionHasNoErrors();
        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => 'Buy now'])->assertSessionHasNoErrors();
        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => 'Buy now'])->assertSessionHasErrors('body');

        $this->assertSame(2, Message::query()->count());
    }

    public function test_sending_messages_is_rate_limited(): void
    {
        config(['facematch.messaging.messages_per_minute' => 2]);
        [$sender, , $conversation] = $this->conversation();

        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => 'one'])->assertRedirect();
        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => 'two'])->assertRedirect();
        $this->actingAs($sender)->post(route('messages.send', $conversation), ['body' => 'three'])->assertTooManyRequests();
    }

    public function test_unread_messages_are_counted_until_the_conversation_is_opened(): void
    {
        [$sender, $recipient, $conversation] = $this->conversation();
        $service = app(ConversationService::class);
        $service->send($conversation, $sender, 'First');
        $this->travel(1)->seconds();
        $service->send($conversation, $sender, 'Second');

        $this->assertSame(2, $service->unreadCount($recipient));
        $this->assertSame(0, $service->unreadCount($sender));

        $this->travel(1)->seconds();
        $this->actingAs($recipient)
            ->get(route('messages.show', $conversation))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('messages/Index')
                ->has('active.messages', 2)
                ->where('active.messages.0.body', 'First')
                ->where('active.messages.0.is_mine', false));

        $this->assertSame(0, $service->unreadCount($recipient));
    }

    public function test_the_conversation_list_only_contains_the_users_own_conversations(): void
    {
        [$sender, , $conversation] = $this->conversation();
        $this->conversation();

        $this->actingAs($sender)
            ->get(route('messages.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('messages/Index')
                ->has('conversations', 1)
                ->where('conversations.0.id', $conversation->id)
                ->where('active', null));
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function unlockedPair(): array
    {
        [$sender, $recipient] = $this->matchedPair();
        ProfileUnlock::factory()->create(['user_id' => $sender->id, 'target_user_id' => $recipient->id]);

        return [$sender, $recipient];
    }

    /**
     * @return array{0: User, 1: User, 2: Conversation}
     */
    private function conversation(): array
    {
        [$sender, $recipient] = $this->unlockedPair();

        return [$sender, $recipient, app(ConversationService::class)->start($sender, $recipient)];
    }
}
