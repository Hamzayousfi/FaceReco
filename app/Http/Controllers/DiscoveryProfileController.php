<?php

namespace App\Http\Controllers;

use App\Enums\ContactMethod;
use App\Enums\FieldVisibility;
use App\Enums\PhotoVisibility;
use App\Http\Requests\DiscoveryProfileRequest;
use App\Jobs\RefreshMatchesJob;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\Matching\MatchEligibility;
use App\Support\Countries;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DiscoveryProfileController extends Controller
{
    /**
     * First-run profile wizard.
     */
    public function setup(Request $request): Response|RedirectResponse
    {
        if ($request->user()->hasCompletedProfile()) {
            return to_route('discovery-profile.edit');
        }

        return Inertia::render('profile/Setup', $this->formProps($request->user()));
    }

    public function edit(Request $request): Response|RedirectResponse
    {
        if (! $request->user()->hasCompletedProfile()) {
            return to_route('discovery-profile.setup');
        }

        return Inertia::render('settings/DiscoveryProfile', $this->formProps($request->user()));
    }

    public function update(DiscoveryProfileRequest $request, MatchEligibility $eligibility): RedirectResponse
    {
        $user = $request->user();
        $isFirstCompletion = ! $user->hasCompletedProfile();
        $data = $request->validated();

        if (in_array($data['contact_method'] ?? null, [null, ContactMethod::InApp->value], true)) {
            $data['contact_value'] = null;
        }

        $profile = $user->profile ?? $user->profile()->make();
        $profile->fill([...$data, 'completed_at' => $profile->completed_at ?? now()])->save();

        $user->matchingPreference()->firstOrCreate([]);
        $user->unsetRelation('profile');

        $eligibility->sync($user);

        if ($eligibility->isSearchable($user)) {
            RefreshMatchesJob::dispatch($user->id);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile saved.')]);

        return $isFirstCompletion ? to_route('consent.show') : to_route('discovery-profile.edit');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(User $user): array
    {
        $profile = $user->profile;

        return [
            'profile' => [
                'display_name' => $profile->display_name ?? $user->name,
                'username' => $profile->username ?? '',
                'date_of_birth' => $profile?->date_of_birth?->toDateString(),
                'gender' => $profile?->gender,
                'country' => $profile?->country,
                'city' => $profile?->city,
                'bio' => $profile?->bio,
                'interests' => $profile->interests ?? [],
                'languages' => $profile->languages ?? [],
                'contact_method' => $profile?->contact_method?->value,
                'contact_value' => $profile?->contact_value,
                'accepts_messages' => $profile->accepts_messages ?? true,
                'photo_visibility' => ($profile->photo_visibility ?? PhotoVisibility::Unlocked)->value,
                'field_visibility' => collect(UserProfile::DEFAULT_FIELD_VISIBILITY)
                    ->map(fn (FieldVisibility $default, string $field): string => ($profile?->visibilityFor($field) ?? $default)->value)
                    ->all(),
            ],
            'options' => self::options(),
        ];
    }

    /**
     * Choices offered by the profile and privacy forms.
     *
     * @return array<string, list<array<string, string>>>
     */
    public static function options(): array
    {
        return [
            'countries' => Countries::options(),
            'contact_methods' => [
                ['value' => ContactMethod::InApp->value, 'label' => 'In-app messages only'],
                ['value' => ContactMethod::Email->value, 'label' => 'Email'],
                ['value' => ContactMethod::Phone->value, 'label' => 'Phone'],
                ['value' => ContactMethod::Instagram->value, 'label' => 'Instagram'],
                ['value' => ContactMethod::Telegram->value, 'label' => 'Telegram'],
                ['value' => ContactMethod::Other->value, 'label' => 'Other'],
            ],
            'visibility_fields' => [
                ['key' => 'display_name', 'label' => 'Display name'],
                ['key' => 'age', 'label' => 'Age'],
                ['key' => 'gender', 'label' => 'Gender'],
                ['key' => 'country', 'label' => 'Country'],
                ['key' => 'city', 'label' => 'City'],
                ['key' => 'bio', 'label' => 'Biography'],
                ['key' => 'interests', 'label' => 'Interests'],
                ['key' => 'languages', 'label' => 'Languages'],
                ['key' => 'contact', 'label' => 'Contact details'],
            ],
            'field_visibility_options' => [
                ['value' => FieldVisibility::Everyone->value, 'label' => 'Visible to my matches'],
                ['value' => FieldVisibility::Unlocked->value, 'label' => 'Only after unlocking'],
                ['value' => FieldVisibility::Hidden->value, 'label' => 'Never shown'],
            ],
            'photo_visibility_options' => [
                ['value' => PhotoVisibility::Matches->value, 'label' => 'Visible to my matches for free'],
                ['value' => PhotoVisibility::Unlocked->value, 'label' => 'Only after unlocking'],
                ['value' => PhotoVisibility::Hidden->value, 'label' => 'Never shown'],
            ],
        ];
    }
}
