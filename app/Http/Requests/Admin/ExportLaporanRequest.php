<?php

namespace App\Http\Requests\Admin;

use App\Enums\StatusLaporan;
use App\Models\Penugasan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ExportLaporanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'admin';
    }

    public function rules(): array
    {
        return [
            'modul' => ['required', 'in:laporan_banjir,penugasan,logistik'],
            'format' => ['required', 'in:pdf,xlsx'],
            'wilayah_id' => ['nullable', 'integer', 'exists:wilayah,id'],
            'komunitas_id' => ['nullable', 'integer', 'exists:komunitas_relawan,id'],
            'status' => ['nullable', 'string'],
            'severity' => ['nullable', 'in:ringan,sedang,berat'],
            'q' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $modul = $this->input('modul');
            $statusSah = match ($modul) {
                'laporan_banjir' => StatusLaporan::values(),
                'penugasan' => Penugasan::STAGE,
                default => [],
            };

            if (filled($this->input('status')) && ! in_array($this->input('status'), $statusSah, true)) {
                $validator->errors()->add('status', 'Status tidak sesuai dengan modul yang dipilih.');
            }
            if (filled($this->input('severity')) && $modul !== 'laporan_banjir') {
                $validator->errors()->add('severity', 'Keparahan hanya berlaku untuk modul laporan banjir.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'modul.required' => 'Pilih modul laporan.',
            'modul.in' => 'Modul laporan tidak valid.',
            'format.required' => 'Pilih format berkas.',
            'format.in' => 'Format berkas harus PDF atau Excel.',
            'wilayah_id.exists' => 'Wilayah tidak ditemukan.',
            'komunitas_id.exists' => 'Komunitas tidak ditemukan.',
            'date_from.date_format' => 'Tanggal awal harus berformat YYYY-MM-DD.',
            'date_to.date_format' => 'Tanggal akhir harus berformat YYYY-MM-DD.',
            'date_to.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal awal.',
            'severity.in' => 'Tingkat keparahan tidak valid.',
        ];
    }
}
