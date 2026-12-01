<?php

namespace App\Http\Controllers;

use App\Enums\PhotoStatus;
use App\Services\Matching\MatchingService;
use App\Services\Messaging\ConversationService;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, MatchingService $matching, ConversationService $conversations, ApplicationSettings $settings): Response
    {
        $user = $request->user();
        $latestPhoto = $user->photos()->latest()->first();

        return Inertia::render('Dashboard', [
            'onboarding' => [
                'email_verified' => $user->hasVerifiedEmail(),
                'profile_complete' => $user->hasCompletedProfile(),
                'consent_granted' => $user->hasBiometricConsent(),
                'has_matching_photo' => $user->primaryPhoto?->status === PhotoStatus::Processed,
                'latest_photo_status' => $latestPhoto?->status->value,
            ],
            'stats' => [
                'matches' => $matching->summaryFor($user)['count'],
                'unlocked' => $user->unlocks()->active()->count(),
                'unread_messages' => $conversations->unreadCount($user),
            ],
            'unlock_price' => $settings->formattedUnlockPrice(),
        ]);
    }
}
