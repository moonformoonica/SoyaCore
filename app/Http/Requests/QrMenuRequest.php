<?php

namespace App\Http\Requests;

use App\Support\QrMenu;
use Illuminate\Foundation\Http\FormRequest;

class QrMenuRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // role manager dijaga middleware di route
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'format' => ['nullable', 'in:svg,png'],
            'ukuran' => ['nullable', 'integer', 'min:64', 'max:'.QrMenu::UKURAN_MAKS],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'format.in' => 'format harus svg atau png.',
            'ukuran.max' => 'ukuran maksimal '.QrMenu::UKURAN_MAKS.' px.',
        ];
    }

    // Bukan `format()` karena bentrok dengan Illuminate\Http\Request::format().
    public function formatGambar(): string
    {
        return $this->validated()['format'] ?? 'svg';
    }

    public function ukuran(): int
    {
        return (int) ($this->validated()['ukuran'] ?? QrMenu::UKURAN_DEFAULT);
    }
}
