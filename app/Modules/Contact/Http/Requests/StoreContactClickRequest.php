<?php

declare(strict_types=1);

namespace App\Modules\Contact\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreContactClickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'designer_id'  => ['required', 'integer', 'min:1'],
            'artwork_id'   => ['nullable', 'integer', 'min:1'],
            'channel_type' => ['required', 'string', 'in:whatsapp,email'],
            'locale'       => ['nullable', 'string', 'in:ar,en'],
        ];
    }
}
