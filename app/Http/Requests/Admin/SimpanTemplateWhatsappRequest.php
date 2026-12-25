<?php

namespace App\Http\Requests\Admin;

use App\Enums\StatusLaporan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SimpanTemplateWhatsappRequest extends FormRequest
{
    private const PLACEHOLDER_SAH = ['kode', 'lokasi', 'keterangan'];

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    public function rules(): array
    {
        $template = $this->route('templateWhatsapp');

        return [
            'judul' => ['required', 'string', 'max:100'],
            'status_laporan' => [
                'required',
                Rule::in(StatusLaporan::values()),
                Rule::unique('template_whatsapp', 'status_laporan')->ignore($template?->id),
            ],
            'isi_pesan' => ['required', 'string', 'max:1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            preg_match_all('/\{([^{}]+)\}/', (string) $this->input('isi_pesan'), $cocok);

            foreach (array_unique($cocok[1] ?? []) as $placeholder) {
                if (! in_array($placeholder, self::PLACEHOLDER_SAH, true)) {
                    $validator->errors()->add('isi_pesan', "Placeholder {{$placeholder}} tidak dikenal. Gunakan {kode}, {lokasi}, atau {keterangan}.");
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'judul.required' => 'Judul wajib diisi.',
            'judul.max' => 'Judul maksimal 100 karakter.',
            'status_laporan.required' => 'Status laporan wajib dipilih.',
            'status_laporan.in' => 'Status laporan tidak sah.',
            'status_laporan.unique' => 'Template untuk status ini sudah tersedia.',
            'isi_pesan.required' => 'Isi pesan wajib diisi.',
            'isi_pesan.max' => 'Isi pesan maksimal 1000 karakter.',
        ];
    }
}
