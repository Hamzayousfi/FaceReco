<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\File;

class StorePhotoRequest extends FormRequest
{
    /**
     * Type is checked from file content, not the client-supplied name; the
     * image is decoded and re-encoded again by ImageNormalizer afterwards.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'photo' => [
                'required',
                File::types(['jpg', 'jpeg', 'png', 'webp'])->max((int) config('facematch.photos.max_kilobytes')),
                'mimetypes:image/jpeg,image/png,image/webp',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo.mimetypes' => 'Only JPEG, PNG and WebP images are supported.',
        ];
    }
}
