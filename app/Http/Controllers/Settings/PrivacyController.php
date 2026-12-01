<?php

namespace App\Http\Controllers\Settings;

use App\Enums\FieldVisibility;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DiscoveryProfileController;
use App\Http\Requests\PrivacySettingsRequest;
use App\Jobs\RefreshMatchesJob;
use App\Models\UserBlock;
use App\Models\UserProfile;
use App\Services\Matching\MatchEligibility;
use App\Services\Profiles\ProfilePresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PrivacyController extends Controller
{
    public function edit(Request $request, ProfilePresenter $presenter): Response
    {
        $user = $request->user();
        $profile = $user->profile;
        $options = DiscoveryProfileController::options();

        return Inertia::render('settings/Privacy', [
            'settings' => [
                'is_discoverable' => $user->matchingPreference->is_discoverable ?? true,
                'hide_viewed' => $user->matchingPreference->hide_viewed ?? false,
                'accepts_messages' => $profile->accepts_messages ?? true,
                'photo_visibility' => $profile?->photo_visibility->value,
                'field_visibility' => collect(UserProfile::DEFAULT_FIELD_VISIBILITY)
                    ->map(fn (FieldVisibility $default, string $field): string => ($profile?->visibilityFor($field) ?? $default)->value)
                    ->all(),
            ],
            'options' => [
                'visibility_fields' => $options['visibility_fields'],
                'field_visibility_options' => $options['field_visibility_options'],
                'photo_visibility_options' => $options['photo_visibility_options'],
            ],
            'blocked_users' => $user->blocks()->with('blocked.profile')->latest()->get()->map(fn (UserBlock $block): array => [
                'user_id' => $block->blocked_id,
                'label' => $presenter->visibleFields($block->blocked, $user->hasUnlocked($block->blocked))['display_name'] ?? 'FaceMatch member',
                'blocked_at' => $block->created_at?->toIso8601String(),
            ]),
        ]);
    }

    public function update(PrivacySettingsRequest $request, MatchEligibility $eligibility): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $user->matchingPreference()->updateOrCreate([], [
            'is_discoverable' => $data['is_discoverable'],
            'hide_viewed' => $data['hide_viewed'],
        ]);

        $user->profile?->update([
            'accepts_messages' => $data['accepts_messages'],
            'photo_visibility' => $data['photo_visibility'],
            'field_visibility' => $data['field_visibility'],
        ]);

        $eligibility->sync($user);

        if ($eligibility->isSearchable($user)) {
            RefreshMatchesJob::dispatch($user->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Privacy settings saved.')]);

        return to_route('privacy.edit');
    }
}
