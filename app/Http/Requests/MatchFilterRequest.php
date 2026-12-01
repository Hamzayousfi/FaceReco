<?php

namespace App\Http\Requests;

use App\Support\Countries;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MatchFilterRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'country' => ['nullable', 'string', Rule::in(Countries::codes())],
            'min_age' => ['nullable', 'integer', 'min:18', 'max:120'],
            'max_age' => ['nullable', 'integer', 'min:18', 'max:120', 'gte:min_age'],
            'hide_viewed' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['similarity', 'newest'])],
            'cursor' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array{country: string|null, min_age: int|null, max_age: int|null, hide_viewed: bool, sort: string}
     */
    public function filters(): array
    {
        return [
            'country' => $this->validated('country'),
            'min_age' => $this->filled('min_age') ? (int) $this->validated('min_age') : null,
            'max_age' => $this->filled('max_age') ? (int) $this->validated('max_age') : null,
            'hide_viewed' => $this->has('hide_viewed')
                ? $this->boolean('hide_viewed')
                : (bool) ($this->user()->matchingPreference->hide_viewed ?? false),
            'sort' => $this->validated('sort') ?? 'similarity',
        ];
    }
}
