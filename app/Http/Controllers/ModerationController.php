<?php

namespace App\Http\Controllers;

use App\Enums\ReportReason;
use App\Http\Requests\StoreReportRequest;
use App\Models\Message;
use App\Models\User;
use App\Services\Moderation\BlockService;
use App\Services\Moderation\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Blocking and reporting other members.
 */
class ModerationController extends Controller
{
    public function block(Request $request, User $user, BlockService $blocks): RedirectResponse
    {
        abort_if($request->user()->is($user), 422, 'You cannot block yourself.');

        $blocks->block($request->user(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('This person has been blocked.')]);

        return to_route('matches.index');
    }

    public function unblock(Request $request, User $user, BlockService $blocks): RedirectResponse
    {
        $blocks->unblock($request->user(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Block removed.')]);

        return back();
    }

    public function report(StoreReportRequest $request, User $user, ReportService $reports): RedirectResponse
    {
        $reporter = $request->user();
        abort_if($reporter->is($user), 422, 'You cannot report yourself.');

        $message = null;

        if ($request->filled('message_id')) {
            // Only a message the reporter actually received from this person can be attached.
            $message = Message::query()
                ->whereKey($request->validated('message_id'))
                ->where('sender_id', $user->id)
                ->whereHas('conversation.participants', fn ($query) => $query->where('user_id', $reporter->id))
                ->firstOrFail();
        }

        $reports->report(
            $reporter,
            $user,
            ReportReason::from($request->validated('reason')),
            $request->validated('details'),
            $message,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. Our team will review this report.')]);

        return back();
    }
}
