<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCheckoutRequest extends FormRequest
{
    public const string PHONE_REGEX = '/^(?=(?:\D*\d){6,})[0-9+\-\s().]+$/';

    public static function sanitizeString(string $value): string
    {
        $withoutInvisible = preg_replace(
            '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u',
            '',
            $value,
        ) ?? $value;

        $normalizedSpaces = preg_replace('/[\x{00A0}\x{202F}]/u', ' ', $withoutInvisible) ?? $withoutInvisible;

        return trim($normalizedSpaces);
    }

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $stringFields = [
            'customer_name',
            'customer_email',
            'customer_phone',
            'street_line1',
            'street_line2',
            'city',
            'province',
            'postal_code',
            'rajaongkir_destination_id',
            'shipping_courier',
            'shipping_service',
            'notes',
            'idempotency_key',
        ];

        $normalized = [];
        foreach ($stringFields as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);
            if (! is_string($value)) {
                continue;
            }

            $trimmed = self::sanitizeString($value);
            $normalized[$field] = $trimmed === '' ? null : $trimmed;
        }

        if ($normalized !== []) {
            $this->merge($normalized);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $user = $this->user();

        return [
            'customer_name' => ['required', 'string', 'min:2', 'max:120'],
            'customer_email' => ['required', 'string', 'email', 'max:150'],
            'customer_phone' => ['required', 'string', 'min:6', 'max:32', 'regex:'.self::PHONE_REGEX],
            'street_line1' => ['required', 'string', 'min:5', 'max:255'],
            'street_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'province' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['required', 'string', 'min:3', 'max:20'],
            'rajaongkir_destination_id' => ['required', 'string', 'max:32'],
            'shipping_courier' => ['required', 'string', 'max:32'],
            'shipping_service' => ['required', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
            'address_id' => $user !== null
                ? [
                    'nullable',
                    'integer',
                    Rule::exists('addresses', 'id')->where('user_id', $user->id),
                ]
                : ['nullable', 'prohibited'],
            'save_address' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $isEnglish = $this->route('lang') === 'en';

        if ($isEnglish) {
            return [
                'customer_name.required' => 'Full name is required.',
                'customer_name.min' => 'Full name must be at least :min characters.',
                'customer_name.max' => 'Full name may not exceed :max characters.',
                'customer_email.required' => 'Email address is required.',
                'customer_email.email' => 'Please enter a valid email address.',
                'customer_email.max' => 'Email address may not exceed :max characters.',
                'customer_phone.required' => 'WhatsApp / phone number is required.',
                'customer_phone.min' => 'WhatsApp / phone number must be at least :min characters.',
                'customer_phone.max' => 'WhatsApp / phone number may not exceed :max characters.',
                'customer_phone.regex' => 'WhatsApp / phone number must contain at least 6 digits and only digits, spaces, +, -, ., or parentheses.',
                'street_line1.required' => 'Street address is required.',
                'street_line1.min' => 'Street address must be at least :min characters.',
                'street_line1.max' => 'Street address may not exceed :max characters.',
                'city.required' => 'City / regency is required.',
                'city.min' => 'City / regency must be at least :min characters.',
                'city.max' => 'City / regency may not exceed :max characters.',
                'postal_code.required' => 'Postal code is required.',
                'postal_code.min' => 'Postal code must be at least :min characters.',
                'postal_code.max' => 'Postal code may not exceed :max characters.',
                'rajaongkir_destination_id.required' => 'Please search and select your shipping district or city first.',
                'shipping_courier.required' => 'Please select a shipping courier first.',
                'shipping_service.required' => 'Please select a shipping service first.',
                'address_id.exists' => 'The selected saved address is no longer available. Please choose another address or enter a new one.',
                'address_id.integer' => 'Invalid saved address selection.',
                'address_id.prohibited' => 'Saved addresses are only available for signed-in accounts.',
            ];
        }

        return [
            'customer_name.required' => 'Nama lengkap wajib diisi.',
            'customer_name.min' => 'Nama lengkap minimal :min karakter.',
            'customer_name.max' => 'Nama lengkap maksimal :max karakter.',
            'customer_email.required' => 'Email wajib diisi.',
            'customer_email.email' => 'Format email tidak valid.',
            'customer_email.max' => 'Email maksimal :max karakter.',
            'customer_phone.required' => 'Nomor WhatsApp / HP wajib diisi.',
            'customer_phone.min' => 'Nomor WhatsApp / HP minimal :min karakter.',
            'customer_phone.max' => 'Nomor WhatsApp / HP maksimal :max karakter.',
            'customer_phone.regex' => 'Nomor WhatsApp / HP harus memuat minimal 6 angka dan hanya boleh berisi angka, spasi, tanda +, -, titik, atau kurung.',
            'street_line1.required' => 'Alamat lengkap wajib diisi.',
            'street_line1.min' => 'Alamat lengkap minimal :min karakter.',
            'street_line1.max' => 'Alamat lengkap maksimal :max karakter.',
            'city.required' => 'Kota / kabupaten wajib diisi.',
            'city.min' => 'Kota / kabupaten minimal :min karakter.',
            'city.max' => 'Kota / kabupaten maksimal :max karakter.',
            'postal_code.required' => 'Kode pos wajib diisi.',
            'postal_code.min' => 'Kode pos minimal :min karakter.',
            'postal_code.max' => 'Kode pos maksimal :max karakter.',
            'rajaongkir_destination_id.required' => 'Kecamatan atau kota tujuan pengiriman wajib dipilih.',
            'shipping_courier.required' => 'Kurir pengiriman wajib dipilih.',
            'shipping_service.required' => 'Layanan pengiriman wajib dipilih.',
            'address_id.exists' => 'Alamat tersimpan yang dipilih sudah tidak tersedia. Silakan pilih alamat lain atau isi alamat baru.',
            'address_id.integer' => 'Pilihan alamat tersimpan tidak valid.',
            'address_id.prohibited' => 'Alamat tersimpan hanya tersedia untuk akun yang sedang masuk.',
        ];
    }
}
