<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront;

use Illuminate\Foundation\Http\FormRequest;

class ShippingCostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'origin' => ['nullable', 'integer', 'min:1'],
            'destination' => ['required', 'integer', 'min:1'],
            'weight' => ['nullable', 'integer', 'min:1', 'max:500000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'origin.integer' => 'Lokasi asal pengiriman tidak valid.',
            'origin.min' => 'Kota atau kecamatan asal pengiriman belum dipilih.',
            'destination.required' => 'Kota atau kecamatan tujuan pengiriman wajib dipilih.',
            'destination.integer' => 'Kota atau kecamatan tujuan pengiriman tidak valid.',
            'destination.min' => 'Kota atau kecamatan tujuan pengiriman wajib dipilih.',
            'weight.integer' => 'Berat keranjang belanja tidak valid.',
            'weight.min' => 'Berat keranjang belanja harus lebih dari 0 gram.',
            'weight.max' => 'Berat keranjang belanja melebihi batas maksimal pengiriman.',
        ];
    }
}
