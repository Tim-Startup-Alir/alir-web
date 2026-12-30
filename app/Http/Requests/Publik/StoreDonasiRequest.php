<?php

namespace App\Http\Requests\Publik;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreDonasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $anonim = $this->boolean('anonim');
        $jenis = $this->input('jenis_donasi');

        if (! is_string($jenis) || $jenis === '') {
            $jenis = filled($this->input('wishlist_donasi_id')) ? 'wishlist' : 'umum';
        }

        $this->merge([
            'jenis_donasi' => $jenis,
            'anonim' => $anonim,
            'wishlist_donasi_id' => $jenis === 'umum' ? null : $this->input('wishlist_donasi_id'),
        ]);
    }

    public function rules(): array
    {
        $minimum = (int) config('alir.donasi.nominal_minimum', 10000);

        return [
            'jenis_donasi' => ['required', 'in:wishlist,umum'],
            'wishlist_donasi_id' => ['nullable', 'integer', 'required_if:jenis_donasi,wishlist', 'exists:wishlist_donasi,id'],
            'nominal' => ['required', 'integer', 'min:'.$minimum, 'max:1000000000'],
            'anonim' => ['required', 'boolean'],
            'nama' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->boolean('anonim') && blank($this->input('nama'))) {
                    $validator->errors()->add('nama', 'Nama donatur wajib diisi atau pilih opsi anonim.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $minimum = number_format((int) config('alir.donasi.nominal_minimum', 10000), 0, ',', '.');

        return [
            'jenis_donasi.required' => 'Pilih jenis donasi (wishlist atau donasi umum).',
            'jenis_donasi.in' => 'Jenis donasi tidak valid.',
            'wishlist_donasi_id.required_if' => 'Pilih wishlist kebutuhan yang ingin didanai.',
            'wishlist_donasi_id.exists' => 'Wishlist yang dipilih tidak ditemukan.',
            'nominal.required' => 'Nominal donasi wajib diisi.',
            'nominal.integer' => 'Nominal donasi harus berupa angka bulat rupiah.',
            'nominal.min' => "Nominal donasi minimal Rp {$minimum}.",
            'nama.max' => 'Nama donatur maksimal :max karakter.',
        ];
    }
}
