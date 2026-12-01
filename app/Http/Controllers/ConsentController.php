<?php

namespace App\Http\Controllers;

use App\Services\Privacy\ConsentService;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ConsentController extends Controller
{
    public function show(Request $request, ApplicationSettings $settings): Response
    {
        $user = $request->user();
        $active = $user->activeBiometricConsent()->first();
        $lastWithdrawal = $user->consents()->whereNotNull('withdrawn_at')->latest('withdrawn_at')->first();

        return Inertia::render('consent/Show', [
            'consent' => [
                'granted' => $active !== null,
                'granted_at' => $active?->granted_at->toIso8601String(),
                'policy_version' => $active?->policy_version,
                'current_policy_version' => $settings->consentPolicyVersion(),
                'last_withdrawn_at' => $lastWithdrawal?->withdrawn_at?->toIso8601String(),
                'biometric_data_deleted_at' => $lastWithdrawal?->biometric_data_deleted_at?->toIso8601String(),
            ],
            'has_photos' => $user->photos()->exists(),
        ]);
    }

    public function store(Request $request, ConsentService $consents): RedirectResponse
    {
        $request->validate(
            ['accepted' => ['accepted']],
            ['accepted.accepted' => 'You must explicitly agree before your photos can be analysed.'],
        );

        $consents->grant($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Thank you. Face matching is now enabled.')]);

        return $request->user()->photos()->exists() ? to_route('consent.show') : to_route('photos.index');
    }

    public function destroy(Request $request, ConsentService $consents): RedirectResponse
    {
        $result = $consents->withdraw($request->user());

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $result['withdrawn']
                ? __('Consent withdrawn. Your face data has been deleted and matching is off.')
                : __('You had no active consent.'),
        ]);

        return to_route('consent.show');
    }
}
