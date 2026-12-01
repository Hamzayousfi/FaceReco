<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'unlock_currency' => strtoupper((string) $this->input('unlock_currency')),
            'supported_currencies' => array_map(
                fn (mixed $currency): string => strtoupper(trim((string) $currency)),
                (array) $this->input('supported_currencies', []),
            ),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'unlock_price_minor' => ['required', 'integer', 'min:50', 'max:100000'],
            'supported_currencies' => ['required', 'array', 'min:1', 'max:20'],
            'supported_currencies.*' => ['string', 'regex:/^[A-Z]{3}$/', 'distinct'],
            'unlock_currency' => ['required', 'string', Rule::in((array) $this->input('supported_currencies'))],
            'terms_version' => ['required', 'string', 'max:40'],
            'privacy_version' => ['required', 'string', 'max:40'],
            'consent_policy_version' => ['required', 'string', 'max:40'],
        ];
    }
}
