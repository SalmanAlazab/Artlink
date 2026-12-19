<?php

declare(strict_types=1);

namespace App\Modules\Media\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UploadArtworkCoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $maxKb = (int) ceil(((int) config('artlink.uploads.max_bytes', 5 * 1024 * 1024)) / 1024);

        return [
            'cover' => [
                'required',
                'file',
                'max:' . $maxKb,
                'mimetypes:image/jpeg,image/png,image/webp',
            ],
        ];
    }
}
