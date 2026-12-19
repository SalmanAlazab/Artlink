<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreArtworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Enforced upstream by AdminTokenMiddleware
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'designer_id'      => ['required', 'integer', 'min:1', 'exists:designers,id'],
            'category_id'      => ['required', 'integer', 'min:1', 'exists:categories,id'],
            'slug'             => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'unique:artworks,slug'],
            'title_ar'         => ['required', 'string', 'max:200'],
            'title_en'         => ['required', 'string', 'max:200'],
            'summary_ar'       => ['nullable', 'string', 'max:500'],
            'summary_en'       => ['nullable', 'string', 'max:500'],
            'description_ar'   => ['nullable', 'string', 'max:8000'],
            'description_en'   => ['nullable', 'string', 'max:8000'],
            'cover_image_path' => [
                'nullable',
                'string',
                'max:300',
                'regex:#^(?:/assets/|/uploads/|https://)[^\s\x00]*$#',
            ],
            'is_published'     => ['sometimes', 'boolean'],
            'is_featured'      => ['sometimes', 'boolean'],
        ];
    }
}
