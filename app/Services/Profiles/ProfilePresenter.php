<?php

namespace App\Services\Profiles;

use App\Enums\ContactMethod;
use App\Enums\FieldVisibility;
use App\Enums\PhotoVisibility;
use App\Models\MatchingResult;
use App\Models\User;
use App\Models\UserPhoto;
use App\Services\Photos\PhotoService;

/**
 * Builds the only representation of another user's profile that may leave
 * the server. Every field passes through the owner's visibility settings and
 * the viewer's unlock state here, so locked data is never sent to a browser.
 */
class ProfilePresenter
{
    private const array LABELS = [
        'display_name' => 'Name',
        'age' => 'Age',
        'gender' => 'Gender',
        'country' => 'Country',
        'city' => 'City',
        'bio' => 'Biography',
        'interests' => 'Interests',
        'languages' => 'Languages',
        'contact' => 'Contact details',
    ];

    public function __construct(private readonly PhotoService $photos) {}

    /**
     * Compact card for the matches grid.
     *
     * @return array<string, mixed>
     */
    public function card(MatchingResult $match, bool $unlocked): array
    {
        $target = $match->matchedUser;
        $fields = $this->visibleFields($target, $unlocked);

        return [
            'user_id' => $target->id,
            'label' => $fields['display_name'] ?? 'Anonymous match',
            'photo_url' => $this->photoUrl($target, $match->matchedPhoto, $unlocked),
            'similarity' => ['level' => $match->level->value, 'label' => $match->level->label()],
            'country' => $fields['country'] ?? null,
            'city' => $fields['city'] ?? null,
            'age' => $fields['age'] ?? null,
            'profile_completion' => $target->profile?->completionPercentage() ?? 0,
            'is_unlocked' => $unlocked,
            'is_viewed' => $match->viewed_at !== null,
        ];
    }

    /**
     * Full profile view for a match, before or after unlocking.
     *
     * @return array<string, mixed>
     */
    public function details(User $target, ?MatchingResult $match, bool $unlocked): array
    {
        $fields = $this->visibleFields($target, $unlocked);

        return [
            'user_id' => $target->id,
            'label' => $fields['display_name'] ?? 'Anonymous match',
            'photo_url' => $this->photoUrl($target, $match->matchedPhoto ?? $target->primaryPhoto, $unlocked, thumbnail: false),
            'similarity' => $match === null ? null : ['level' => $match->level->value, 'label' => $match->level->label()],
            'fields' => $fields,
            'locked_fields' => $unlocked ? [] : $this->lockedFieldLabels($target),
            'profile_completion' => $target->profile?->completionPercentage() ?? 0,
            'is_unlocked' => $unlocked,
            'accepts_messages' => $unlocked && ($target->profile->accepts_messages ?? false),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function visibleFields(User $target, bool $unlocked): array
    {
        $profile = $target->profile;

        if ($profile === null) {
            return [];
        }

        $profile->setRelation('user', $target);

        $values = [
            'display_name' => $profile->display_name,
            'age' => $profile->age(),
            'gender' => $profile->gender,
            'country' => $profile->country,
            'city' => $profile->city,
            'bio' => $profile->bio,
            'interests' => $profile->interests,
            'languages' => $profile->languages,
            'contact' => $this->contact($target),
        ];

        $visible = [];

        foreach ($values as $field => $value) {
            $visibility = $profile->visibilityFor($field);
            $allowed = $visibility === FieldVisibility::Everyone || ($unlocked && $visibility === FieldVisibility::Unlocked);

            if ($allowed && $value !== null && $value !== '' && $value !== []) {
                $visible[$field] = $value;
            }
        }

        return $visible;
    }

    /**
     * Names (never values) of the details that unlocking would reveal.
     *
     * @return list<string>
     */
    public function lockedFieldLabels(User $target): array
    {
        $before = $this->visibleFields($target, false);
        $after = $this->visibleFields($target, true);

        return array_map(
            fn (string $field): string => self::LABELS[$field],
            array_keys(array_diff_key($after, $before)),
        );
    }

    /**
     * A short-lived signed URL for the match photo, or null when the owner
     * has not made it visible at the viewer's access level.
     */
    public function photoUrl(User $target, ?UserPhoto $photo, bool $unlocked, bool $thumbnail = true): ?string
    {
        $visibility = $target->profile->photo_visibility ?? PhotoVisibility::Hidden;

        $allowed = $visibility === PhotoVisibility::Matches || ($unlocked && $visibility === PhotoVisibility::Unlocked);

        return $allowed && $photo !== null ? $this->photos->temporaryUrl($photo, $thumbnail) : null;
    }

    /**
     * @return array{method: string, value: string}|null
     */
    private function contact(User $target): ?array
    {
        $profile = $target->profile;

        if ($profile?->contact_method === null || $profile->contact_method === ContactMethod::InApp || blank($profile->contact_value)) {
            return null;
        }

        return ['method' => $profile->contact_method->value, 'value' => (string) $profile->contact_value];
    }
}
