<?php

namespace App\Http\Requests;

use App\Enums\ContactMethod;
use App\Enums\FieldVisibility;
use App\Enums\PhotoVisibility;
use App\Models\UserProfile;
use App\Support\Countries;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DiscoveryProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('username'))) {
            $this->merge(['username' => strtolower(trim($this->input('username')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'display_name' => ['required', 'string', 'min:2', 'max:60'],
            'username' => [
                'required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_]+$/',
                Rule::unique(UserProfile::class, 'username')->ignore($this->user()->id, 'user_id'),
            ],
            'date_of_birth' => ['required', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString(), 'after:1900-01-01'],
            'gender' => ['nullable', 'string', 'max:30'],
            'country' => ['required', 'string', Rule::in(Countries::codes())],
            'city' => ['nullable', 'string', 'max:80'],
            'bio' => ['nullable', 'string', 'max:500'],
            'interests' => ['present', 'array', 'max:12'],
            'interests.*' => ['string', 'min:1', 'max:30', 'distinct'],
            'languages' => ['present', 'array', 'max:8'],
            'languages.*' => ['string', 'min:1', 'max:30', 'distinct'],
            'contact_method' => ['nullable', Rule::enum(ContactMethod::class)],
            'contact_value' => [
                'nullable', 'string', 'max:120',
                Rule::requiredIf(fn (): bool => ! in_array($this->input('contact_method'), [null, '', ContactMethod::InApp->value], true)),
                Rule::when($this->input('contact_method') === ContactMethod::Email->value, ['email']),
            ],
            'accepts_messages' => ['required', 'boolean'],
            'photo_visibility' => ['required', Rule::enum(PhotoVisibility::class)],
            'field_visibility' => ['present', 'array:'.implode(',', array_keys(UserProfile::DEFAULT_FIELD_VISIBILITY))],
            'field_visibility.*' => [Rule::enum(FieldVisibility::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_of_birth.before_or_equal' => 'You must be at least 18 years old to use this service.',
            'username.regex' => 'The username may only contain lowercase letters, numbers and underscores.',
        ];
    }
}
