<?php

namespace App\Http\Requests\Komunitas;

use App\Support\BatasUnggah;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateWishlistDonasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        $wishlist = $this->route('wishlist');

        return $wishlist !== null && $this->user()?->can('update', $wishlist) === true;
    }

    public function rules(): array
    {
        $fotoKb = BatasUnggah::fotoKb();

        return [
            'nama_barang' => ['required', 'string', 'max:255'],
            'kategori' => ['required', 'in:pangan,sandang,papan'],
            'urgensi' => ['required', 'in:kritis,mendesak,normal'],
            'target_jumlah' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'satuan' => ['required', 'string', 'max:30'],
            'harga_satuan' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'tenggat' => ['required', 'date'],
            'gambar' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:'.$fotoKb],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $jumlah = (int) $this->input('target_jumlah', 0);
                $harga = (int) $this->input('harga_satuan', 0);
                if ($jumlah > 0 && $harga > 0 && ($jumlah * $harga) <= 0) {
                    $validator->errors()->add('harga_satuan', 'Target dana harus lebih dari nol.');
                }
            },
        ];
    }

    public function messages(): array
    {
        $fotoMb = BatasUnggah::mb(BatasUnggah::fotoKb());

        return [
            'nama_barang.required' => 'Nama item kebutuhan wajib diisi.',
            'kategori.required' => 'Pilih kategori kebutuhan.',
            'kategori.in' => 'Kategori yang dipilih tidak valid.',
            'urgensi.required' => 'Pilih tingkat urgensi.',
            'urgensi.in' => 'Tingkat urgensi tidak valid.',
            'target_jumlah.required' => 'Jumlah kebutuhan wajib diisi.',
            'target_jumlah.integer' => 'Jumlah kebutuhan harus berupa angka bulat.',
            'target_jumlah.min' => 'Jumlah kebutuhan harus lebih dari nol.',
            'satuan.required' => 'Satuan wajib diisi.',
            'satuan.max' => 'Satuan maksimal :max karakter.',
            'harga_satuan.required' => 'Estimasi harga satuan wajib diisi agar target dana lebih dari nol.',
            'harga_satuan.integer' => 'Harga satuan harus berupa angka bulat rupiah.',
            'harga_satuan.min' => 'Target dana harus lebih dari nol (harga satuan minimal Rp 1).',
            'tenggat.required' => 'Tenggat kebutuhan wajib diisi.',
            'tenggat.date' => 'Format tanggal tenggat tidak valid.',
            'gambar.mimes' => 'Foto item harus berformat JPG atau PNG.',
            'gambar.mimetypes' => 'Isi berkas foto item tidak valid.',
            'gambar.max' => "Ukuran foto item maksimal {$fotoMb} MB.",
        ];
    }
}
