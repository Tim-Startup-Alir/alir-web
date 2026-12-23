<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreAlokasiDonasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'wishlist_donasi_id' => ['required', 'integer', 'exists:wishlist_donasi,id'],
            'nominal' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'wishlist_donasi_id.required' => 'Pilih wishlist tujuan alokasi.',
            'wishlist_donasi_id.exists' => 'Wishlist tujuan tidak ditemukan.',
            'nominal.required' => 'Nominal alokasi wajib diisi.',
            'nominal.integer' => 'Nominal alokasi harus berupa angka bulat rupiah.',
            'nominal.min' => 'Nominal alokasi harus lebih dari nol.',
            'catatan.max' => 'Catatan alokasi maksimal :max karakter.',
        ];
    }
}
