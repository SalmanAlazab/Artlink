<?php

declare(strict_types=1);

namespace App\Modules\Designers\Http\Requests;

use App\Modules\Contact\Models\ContactChannel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class UpdateDesignerContactsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'whatsapp' => [
                'nullable',
                'string',
                'max:25',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }
                    $digits = preg_replace('/\D+/', '', (string) $value) ?? '';
                    if (strlen($digits) < 8 || strlen($digits) > 15) {
                        $fail('WhatsApp number must contain 8 to 15 E.164 digits.');
                    }
                },
            ],
            'email' => [
                'nullable',
                'string',
                'max:254',
                'email:rfc',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && (str_contains($value, "\r") || str_contains($value, "\n"))) {
                        $fail('Email must not contain line breaks.');
                    }
                },
            ],
            'primary' => ['nullable', 'string', 'in:whatsapp,email'],
        ];
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $whatsapp = trim((string) $this->input('whatsapp', ''));
                $email = trim((string) $this->input('email', ''));
                if ($whatsapp === '' && $email === '') {
                    $validator->errors()->add('channels', 'At least one contact channel (whatsapp or email) is required.');
                }
            },
        ];
    }

    /**
     * Return normalized channels ready for transactional persistence.
     *
     * @return list<array{channel_type: string, channel_value: string, is_primary: bool}>
     */
    public function normalizedChannels(): array
    {
        $primary = (string) ($this->validated('primary') ?? ContactChannel::TYPE_WHATSAPP);
        $channels = [];

        $whatsapp = trim((string) ($this->validated('whatsapp') ?? ''));
        if ($whatsapp !== '') {
            $digits = preg_replace('/\D+/', '', $whatsapp) ?? '';
            $channels[] = [
                'channel_type'  => ContactChannel::TYPE_WHATSAPP,
                'channel_value' => $digits,
                'is_primary'    => $primary === ContactChannel::TYPE_WHATSAPP,
            ];
        }

        $email = trim((string) ($this->validated('email') ?? ''));
        if ($email !== '') {
            $channels[] = [
                'channel_type'  => ContactChannel::TYPE_EMAIL,
                'channel_value' => $email,
                'is_primary'    => $primary === ContactChannel::TYPE_EMAIL || $channels === [],
            ];
        }

        return $channels;
    }
}
