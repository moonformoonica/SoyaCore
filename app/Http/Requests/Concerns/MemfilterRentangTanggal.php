<?php

namespace App\Http\Requests\Concerns;

use App\Support\WaktuToko;
use Illuminate\Validation\Rule;

trait MemfilterRentangTanggal
{
    /** @return array<string, list<mixed>> */
    protected function aturanRentangTanggal(): array
    {
        return [
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'tanggal_mulai' => ['nullable', 'date_format:Y-m-d'],
            // Pasang after_or_equal hanya bila tanggal_mulai dikirim.
            'tanggal_selesai' => array_merge(
                ['nullable', 'date_format:Y-m-d'],
                $this->filled('tanggal_mulai') ? ['after_or_equal:tanggal_mulai'] : [],
            ),
            'preset' => ['nullable', Rule::in(WaktuToko::PRESET)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function pesanRentangTanggal(): array
    {
        return [
            'tanggal_selesai.after_or_equal' => 'tanggal_selesai tidak boleh lebih awal dari tanggal_mulai.',
            'preset.in' => 'preset harus salah satu dari: '.implode(', ', WaktuToko::PRESET).'.',
            'tanggal.date_format' => 'tanggal harus berformat YYYY-MM-DD.',
            'tanggal_mulai.date_format' => 'tanggal_mulai harus berformat YYYY-MM-DD.',
            'tanggal_selesai.date_format' => 'tanggal_selesai harus berformat YYYY-MM-DD.',
        ];
    }

    /** @return array{0: ?string, 1: ?string} */
    public function rentang(): array
    {
        $data = $this->validated();

        $mulai = $data['tanggal_mulai'] ?? null;
        $selesai = $data['tanggal_selesai'] ?? null;

        if ($mulai !== null || $selesai !== null) {
            return [$mulai, $selesai];
        }

        if (isset($data['preset'])) {
            return WaktuToko::rentangPreset($data['preset']) ?? [null, null];
        }

        if (isset($data['tanggal'])) {
            return [$data['tanggal'], $data['tanggal']];
        }

        return [null, null];
    }
}
