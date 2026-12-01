<?php

namespace App\Http\Requests;

use App\Enums\FieldVisibility;
use App\Enums\PhotoVisibility;
use App\Models\UserProfile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PrivacySettingsRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'is_discoverable' => ['required', 'boolean'],
            'hide_viewed' => ['required', 'boolean'],
            'accepts_messages' => ['required', 'boolean'],
            'photo_visibility' => ['required', Rule::enum(PhotoVisibility::class)],
            'field_visibility' => ['present', 'array:'.implode(',', array_keys(UserProfile::DEFAULT_FIELD_VISIBILITY))],
            'field_visibility.*' => [Rule::enum(FieldVisibility::class)],
        ];
    }
}
