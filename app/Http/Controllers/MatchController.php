<?php

namespace App\Http\Controllers;

use App\Http\Requests\MatchFilterRequest;
use App\Models\MatchingResult;
use App\Models\User;
use App\Services\Matching\MatchEligibility;
use App\Services\Matching\MatchingService;
use App\Services\Profiles\ProfilePresenter;
use App\Services\Settings\ApplicationSettings;
use App\Support\Countries;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MatchController extends Controller
{
    public function __construct(
        private readonly MatchingService $matching,
        private readonly ProfilePresenter $presenter,
        private readonly ApplicationSettings $settings,
    ) {}

    public function index(MatchFilterRequest $request, MatchEligibility $eligibility): Response
    {
        $user = $request->user();
        $filters = $request->filters();

        $page = $this->matching->visibleResults($user, $filters)
            ->with(['matchedUser.profile', 'matchedUser.primaryPhoto', 'matchedPhoto'])
            ->cursorPaginate(24)
            ->withQueryString();

        $unlocked = $user->unlocks()->active()->pluck('target_user_id')->flip();
        $summary = $this->matching->summaryFor($user);

        return Inertia::render('matches/Index', [
            'matches' => Inertia::merge(fn (): array => collect($page->items())
                ->map(fn (MatchingResult $match): array => $this->presenter->card($match, $unlocked->has($match->matched_user_id)))
                ->all()),
            'next_cursor' => $page->nextCursor()?->encode(),
            'filters' => $filters,
            'summary' => [
                'count' => $summary['count'],
                'countries' => array_map(
                    fn (string $code): array => ['code' => $code, 'name' => (string) Countries::name($code)],
                    $summary['countries'],
                ),
            ],
            'unlock_price' => $this->settings->formattedUnlockPrice(),
            'state' => [
                'is_searchable' => $eligibility->isSearchable($user),
                'has_consent' => $user->hasBiometricConsent(),
                'is_discoverable' => $user->matchingPreference->is_discoverable ?? true,
                'has_photos' => $user->photos()->exists(),
            ],
        ]);
    }

    public function show(Request $request, User $user): Response
    {
        $viewer = $request->user();
        $unlocked = $viewer->hasUnlocked($user);

        $match = $this->matching->visibleResults($viewer)
            ->where('matched_user_id', $user->id)
            ->with('matchedPhoto')
            ->first();

        $isMatch = $match instanceof MatchingResult;

        // A profile is reachable only through a current match or an existing unlock.
        abort_if(! $isMatch && ! $unlocked, 404);
        abort_if($user->isSuspended() || $viewer->isBlockedWith($user), 404);

        if ($isMatch && $match->viewed_at === null) {
            $match->update(['viewed_at' => now()]);
        }
        $user->load(['profile', 'primaryPhoto']);

        return Inertia::render('matches/Show', [
            'profile' => $this->presenter->details($user, $match, $unlocked),
            'unlock_price' => $this->settings->formattedUnlockPrice(),
            // Not unlocked implies a current match, given the guard above.
            'can_unlock' => ! $unlocked,
        ]);
    }
}
