<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\ApplicationSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController extends Controller
{
    public function edit(ApplicationSettings $settings): Response
    {
        return Inertia::render('admin/Settings', [
            'settings' => [
                'unlock_price_minor' => $settings->unlockPriceMinor(),
                'unlock_currency' => $settings->unlockCurrency(),
                'supported_currencies' => $settings->supportedCurrencies(),
                'terms_version' => $settings->termsVersion(),
                'privacy_version' => $settings->privacyVersion(),
                'consent_policy_version' => $settings->consentPolicyVersion(),
            ],
            'payment_provider' => config('facematch.payments.provider'),
            'model_version' => config('facematch.embedding.model_version'),
        ]);
    }

    public function update(UpdateSettingsRequest $request, ApplicationSettings $settings, AuditLogger $audit): RedirectResponse
    {
        $changed = [];

        foreach ($request->validated() as $key => $value) {
            if ($settings->get($key) !== $value) {
                $settings->set($key, $value, $request->user());
                $changed[] = $key;
            }
        }

        if ($changed !== []) {
            $audit->record('settings.updated', null, ['keys' => $changed], $request->user());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Settings saved.')]);

        return to_route('admin.settings.edit');
    }
}
