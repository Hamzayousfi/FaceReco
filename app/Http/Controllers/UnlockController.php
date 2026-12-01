<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Exceptions\UnlockNotAllowedException;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Services\Matching\MatchingService;
use App\Services\Payments\PaymentService;
use App\Services\Profiles\ProfilePresenter;
use App\Services\Settings\ApplicationSettings;
use App\Services\Unlocks\UnlockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class UnlockController extends Controller
{
    public function __construct(
        private readonly ProfilePresenter $presenter,
        private readonly ApplicationSettings $settings,
    ) {}

    /**
     * Profiles the user has paid to unlock.
     */
    public function index(Request $request): Response
    {
        $unlocks = $request->user()->unlocks()
            ->active()
            ->whereHas('targetUser', fn ($query) => $query->active())
            ->with(['targetUser.profile', 'targetUser.primaryPhoto'])
            ->latest()
            ->paginate(24);

        return Inertia::render('unlocks/Index', [
            'unlocks' => $unlocks->through(fn (ProfileUnlock $unlock): array => [
                'unlocked_at' => $unlock->created_at?->toIso8601String(),
                'profile' => $this->presenter->details($unlock->targetUser, null, true),
            ]),
        ]);
    }

    /**
     * Checkout summary shown before the user is sent to the payment provider.
     */
    public function create(Request $request, User $user, UnlockService $unlocks, MatchingService $matching): Response|RedirectResponse
    {
        if ($request->user()->hasUnlocked($user)) {
            return to_route('matches.show', $user);
        }

        try {
            $unlocks->assertCanUnlock($request->user(), $user);
        } catch (UnlockNotAllowedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('matches.index');
        }

        $match = $matching->visibleResults($request->user())
            ->where('matched_user_id', $user->id)
            ->with('matchedPhoto')
            ->first();

        abort_if($match === null, 404);

        $user->load(['profile', 'primaryPhoto']);

        return Inertia::render('unlocks/Checkout', [
            'profile' => $this->presenter->details($user, $match, false),
            'price' => [
                'amount_minor' => $this->settings->unlockPriceMinor(),
                'currency' => $this->settings->unlockCurrency(),
                'formatted' => $this->settings->formattedUnlockPrice(),
            ],
            'provider' => config('facematch.payments.provider'),
        ]);
    }

    /**
     * Create the payment server-side and hand the browser to the hosted checkout.
     * Nothing from the request body influences the amount.
     */
    public function store(Request $request, User $user, PaymentService $payments): SymfonyResponse
    {
        try {
            $payment = $payments->startUnlockCheckout($request->user(), $user);
        } catch (UnlockNotAllowedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return to_route('matches.index');
        } catch (PaymentGatewayException $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => __('We could not start the payment. You have not been charged.')]);

            return to_route('unlocks.create', $user);
        }

        return Inertia::location((string) $payment->checkout_url);
    }
}
