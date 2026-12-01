<?php

namespace App\Http\Controllers;

use App\Exceptions\MessagingNotAllowedException;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Message;
use App\Models\User;
use App\Services\Messaging\ConversationService;
use App\Services\Profiles\ProfilePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ConversationController extends Controller
{
    public function __construct(
        private readonly ConversationService $conversations,
        private readonly ProfilePresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        return Inertia::render('messages/Index', [
            'conversations' => $this->conversationList($request->user()),
            'active' => null,
        ]);
    }

    public function show(Request $request, Conversation $conversation): Response
    {
        Gate::authorize('view', $conversation);

        $user = $request->user();
        $this->conversations->markRead($conversation, $user);

        $conversation->load('users.profile');
        $other = $conversation->otherParticipant($user);

        $messages = $conversation->messages()->latest()->latest('id')->limit(200)->get()->reverse()->values();

        return Inertia::render('messages/Index', [
            'conversations' => $this->conversationList($user),
            'active' => [
                'id' => $conversation->id,
                'other' => $this->participant($user, $other),
                'can_send' => $other !== null && ! $other->isSuspended() && ! $user->isBlockedWith($other),
                'messages' => $messages->map(fn (Message $message): array => [
                    'id' => $message->id,
                    'body' => $message->body,
                    'is_mine' => $message->sender_id === $user->id,
                    'sent_at' => $message->created_at->toIso8601String(),
                ]),
                'other_last_read_at' => $other === null ? null : ConversationParticipant::query()
                    ->where(['conversation_id' => $conversation->id, 'user_id' => $other->id])
                    ->first()?->last_read_at?->toIso8601String(),
            ],
        ]);
    }

    /**
     * Open (or resume) a conversation with an unlocked profile.
     */
    public function store(Request $request, User $user): RedirectResponse
    {
        try {
            $conversation = $this->conversations->start($request->user(), $user);
        } catch (MessagingNotAllowedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        return to_route('messages.show', $conversation);
    }

    public function send(StoreMessageRequest $request, Conversation $conversation): RedirectResponse
    {
        Gate::authorize('send', $conversation);

        try {
            $this->conversations->send($conversation, $request->user(), $request->validated('body'));
        } catch (MessagingNotAllowedException $exception) {
            throw ValidationException::withMessages(['body' => $exception->getMessage()]);
        }

        return to_route('messages.show', $conversation);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function conversationList(User $user): array
    {
        $unreadSince = 'messages.created_at > coalesce((select last_read_at from conversation_participants cp '
            .'where cp.conversation_id = messages.conversation_id and cp.user_id = ?), ?)';

        $conversations = Conversation::query()
            ->forUser($user)
            ->with('users.profile')
            ->withCount(['messages as unread_count' => fn ($query) => $query
                ->where(fn ($query) => $query->whereNull('sender_id')->orWhere('sender_id', '<>', $user->id))
                ->whereRaw($unreadSince, [$user->id, '1970-01-01'])])
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        $latestMessages = Message::query()
            ->whereIn('conversation_id', $conversations->modelKeys())
            ->selectRaw('distinct on (conversation_id) *')
            ->orderBy('conversation_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->keyBy('conversation_id');

        return $conversations
            ->map(function (Conversation $conversation) use ($user, $latestMessages): array {
                /** @var Message|null $latest */
                $latest = $latestMessages->get($conversation->id);

                return [
                    'id' => $conversation->id,
                    'other' => $this->participant($user, $conversation->otherParticipant($user)),
                    'last_message' => $latest === null ? null : [
                        'preview' => str($latest->body)->limit(80)->toString(),
                        'is_mine' => $latest->sender_id === $user->id,
                        'sent_at' => $latest->created_at->toIso8601String(),
                    ],
                    'unread_count' => (int) $conversation->getAttribute('unread_count'),
                ];
            })
            ->all();
    }

    /**
     * How the other person appears to the viewer, respecting their privacy
     * settings and whether the viewer has unlocked them.
     *
     * @return array{user_id: string|null, label: string}
     */
    private function participant(User $viewer, ?User $other): array
    {
        if ($other === null) {
            return ['user_id' => null, 'label' => 'Deleted account'];
        }

        $fields = $this->presenter->visibleFields($other, $viewer->hasUnlocked($other));

        return ['user_id' => $other->id, 'label' => $fields['display_name'] ?? 'FaceMatch member'];
    }
}
