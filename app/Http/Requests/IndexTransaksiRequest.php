<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\MemfilterRentangTanggal;
use Illuminate\Foundation\Http\FormRequest;

class IndexTransaksiRequest extends FormRequest
{
    use MemfilterRentangTanggal;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return array_merge($this->aturanRentangTanggal(), [
            'urut' => ['nullable', 'in:terbaru,terlama'],

            'status' => ['nullable', 'in:pending,lunas,batal,batal_sebagian'],
            'sumber' => ['nullable', 'in:kasir,self_order,historis'],
            'metode_bayar' => ['nullable', 'in:cash,qris'],
            'ada_redeem' => ['nullable', 'in:true,false,1,0'],
            'cari' => ['nullable', 'string', 'max:100'],
            'total_min' => ['nullable', 'integer', 'min:0'],
            // Pasang gte hanya bila total_min dikirim.
            'total_max' => array_merge(
                ['nullable', 'integer', 'min:0'],
                $this->filled('total_min') ? ['gte:total_min'] : [],
            ),

            // Tanpa exists:users,id agar histori akun terhapus tetap bisa difilter.
            'user_id' => ['nullable', 'integer'],
            'dibuat_oleh' => ['nullable', 'integer'],
            'dibayar_oleh' => ['nullable', 'integer'],

            'per_page' => ['nullable', 'integer', 'min:1'],
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge($this->pesanRentangTanggal(), [
            'urut.in' => 'urut harus terbaru atau terlama.',
            'status.in' => 'status harus salah satu dari: pending, lunas, batal, batal_sebagian.',
            'sumber.in' => 'sumber harus kasir, self_order, atau historis.',
            'metode_bayar.in' => 'metode_bayar harus cash atau qris.',
            'ada_redeem.in' => 'ada_redeem harus true atau false.',
            'total_max.gte' => 'total_max tidak boleh lebih kecil dari total_min.',
        ]);
    }

    public function urut(): string
    {
        return $this->validated()['urut'] ?? 'terbaru';
    }

    public function adaRedeem(): ?bool
    {
        $nilai = $this->validated()['ada_redeem'] ?? null;

        return $nilai === null ? null : filter_var($nilai, FILTER_VALIDATE_BOOLEAN);
    }

    public function perPage(): int
    {
        return min((int) ($this->validated()['per_page'] ?? 15), 200);
    }

    public function nilai(string $kunci): mixed
    {
        return $this->validated()[$kunci] ?? null;
    }
}
