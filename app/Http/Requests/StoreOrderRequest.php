<?php

namespace App\Http\Requests;

use App\Support\OpsiMinuman;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'nomor_wa' => ['required', 'string', 'max:25'],
            'metode_bayar' => ['nullable', 'in:cash,qris'],
            'items' => ['array'],

            // Wajib ada agar `menu_id` dan `qty` tidak terbuang dari validated() saat `items.*` dipakai.
            'items.*.menu_id' => ['nullable'],
            'items.*.qty' => ['nullable'],

            'items.*.level_sugar' => ['nullable', 'string', Rule::in(OpsiMinuman::kodeSugar())],
            'items.*.level_ice' => ['nullable', 'string', Rule::in(OpsiMinuman::kodeIce())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.*.level_sugar.in' => 'level_sugar harus salah satu dari: '.implode(', ', OpsiMinuman::kodeSugar()).'.',
            'items.*.level_ice.in' => 'level_ice harus salah satu dari: '.implode(', ', OpsiMinuman::kodeIce()).'.',
        ];
    }
}
