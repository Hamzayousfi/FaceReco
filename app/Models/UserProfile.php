<?php

namespace App\Models;

use App\Enums\ContactMethod;
use App\Enums\FieldVisibility;
use App\Enums\PhotoVisibility;
use Database\Factories\UserProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $user_id
 * @property string $display_name
 * @property string $username
 * @property Carbon|null $date_of_birth
 * @property string|null $gender
 * @property string|null $country
 * @property string|null $city
 * @property string|null $bio
 * @property list<string> $interests
 * @property list<string> $languages
 * @property ContactMethod|null $contact_method
 * @property string|null $contact_value
 * @property bool $accepts_messages
 * @property PhotoVisibility $photo_visibility
 * @property array<string, string> $field_visibility
 * @property Carbon|null $completed_at
 * @property-read User $user
 */
#[Fillable([
    'display_name', 'username', 'date_of_birth', 'gender', 'country', 'city', 'bio', 'interests', 'languages',
    'contact_method', 'contact_value', 'accepts_messages', 'photo_visibility', 'field_visibility', 'completed_at',
])]
#[Hidden(['date_of_birth', 'contact_value'])]
class UserProfile extends Model
{
    /** @use HasFactory<UserProfileFactory> */
    use HasFactory, HasUuids;

    /**
     * Profile fields whose visibility the owner controls, with their defaults.
     *
     * @var array<string, FieldVisibility>
     */
    public const array DEFAULT_FIELD_VISIBILITY = [
        'display_name' => FieldVisibility::Unlocked,
        'age' => FieldVisibility::Unlocked,
        'gender' => FieldVisibility::Hidden,
        'country' => FieldVisibility::Everyone,
        'city' => FieldVisibility::Unlocked,
        'bio' => FieldVisibility::Unlocked,
        'interests' => FieldVisibility::Unlocked,
        'languages' => FieldVisibility::Unlocked,
        'contact' => FieldVisibility::Hidden,
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'interests' => '[]',
        'languages' => '[]',
        'field_visibility' => '{}',
        'accepts_messages' => true,
        'photo_visibility' => 'unlocked',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'interests' => 'array',
            'languages' => 'array',
            'contact_method' => ContactMethod::class,
            'contact_value' => 'encrypted',
            'accepts_messages' => 'boolean',
            'photo_visibility' => PhotoVisibility::class,
            'field_visibility' => 'array',
            'completed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The owner's visibility choice for a profile field.
     */
    public function visibilityFor(string $field): FieldVisibility
    {
        $chosen = FieldVisibility::tryFrom((string) ($this->field_visibility[$field] ?? ''));

        return $chosen ?? self::DEFAULT_FIELD_VISIBILITY[$field] ?? FieldVisibility::Hidden;
    }

    /**
     * The age in whole years; the date of birth itself is never exposed.
     */
    public function age(): ?int
    {
        return $this->date_of_birth?->age;
    }

    /**
     * Share of optional profile details that have been filled in (0-100).
     */
    public function completionPercentage(): int
    {
        $checks = [
            filled($this->display_name),
            $this->date_of_birth !== null,
            filled($this->country),
            filled($this->city),
            filled($this->bio),
            $this->interests !== [],
            $this->languages !== [],
            $this->user->primaryPhoto !== null,
        ];

        return (int) round(count(array_filter($checks)) / count($checks) * 100);
    }
}
