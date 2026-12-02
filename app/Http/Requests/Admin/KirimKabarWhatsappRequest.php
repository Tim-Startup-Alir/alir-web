<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class KirimKabarWhatsappRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        return [
            'pesan' => ['required', 'string', 'max:1000'],
            'keterangan' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return [
            'pesan.required' => 'Pesan kabar wajib diisi.',
            'pesan.max' => 'Pesan kabar maksimal 1000 karakter.',
            'keterangan.max' => 'Keterangan maksimal 300 karakter.',
        ];
    }
}
