<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateArtworkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category_id'      => ['sometimes', 'integer', 'min:1', 'exists:categories,id'],
            'title_ar'         => ['sometimes', 'string', 'max:200'],
            'title_en'         => ['sometimes', 'string', 'max:200'],
            'summary_ar'       => ['nullable', 'string', 'max:500'],
            'summary_en'       => ['nullable', 'string', 'max:500'],
            'description_ar'   => ['nullable', 'string', 'max:8000'],
            'description_en'   => ['nullable', 'string', 'max:8000'],
            'cover_image_path' => [
                'sometimes',
                'string',
                'max:300',
                'regex:#^(?:/assets/|/uploads/|https://)[^\s\x00]*$#',
            ],
            'is_published'     => ['sometimes', 'boolean'],
            'is_featured'      => ['sometimes', 'boolean'],
        ];
    }
}
