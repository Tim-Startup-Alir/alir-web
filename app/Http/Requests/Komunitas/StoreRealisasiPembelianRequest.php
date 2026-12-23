<?php

namespace App\Http\Requests\Komunitas;

use App\Support\BatasUnggah;
use Illuminate\Foundation\Http\FormRequest;

class StoreRealisasiPembelianRequest extends FormRequest
{
    public function authorize(): bool
    {
        $wishlist = $this->route('wishlist');

        return $wishlist !== null && $this->user()?->can('catatRealisasi', $wishlist) === true;
    }

    public function rules(): array
    {
        $fotoKb = BatasUnggah::fotoKb();

        return [
            'nama_barang' => ['required', 'string', 'max:255'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'harga_satuan' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'tanggal' => ['required', 'date'],
            'vendor' => ['nullable', 'string', 'max:255'],
            'nomor_invoice' => ['nullable', 'string', 'max:100'],
            'foto_nota' => ['required', 'file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:'.$fotoKb],
        ];
    }

    public function messages(): array
    {
        $fotoMb = BatasUnggah::mb(BatasUnggah::fotoKb());

        return [
            'nama_barang.required' => 'Nama barang yang dibeli wajib diisi.',
            'jumlah.required' => 'Jumlah pembelian wajib diisi.',
            'jumlah.integer' => 'Jumlah pembelian harus berupa angka bulat.',
            'jumlah.min' => 'Jumlah pembelian harus lebih dari nol.',
            'harga_satuan.required' => 'Harga pembelian per unit wajib diisi.',
            'harga_satuan.integer' => 'Harga pembelian harus berupa angka bulat rupiah.',
            'harga_satuan.min' => 'Harga pembelian harus lebih dari nol.',
            'tanggal.required' => 'Tanggal pembelian wajib diisi.',
            'tanggal.date' => 'Format tanggal pembelian tidak valid.',
            'foto_nota.required' => 'Foto nota atau foto barang wajib diunggah.',
            'foto_nota.file' => 'Berkas foto nota tidak valid.',
            'foto_nota.uploaded' => "Foto nota gagal diunggah. Pastikan ukuran maksimal {$fotoMb} MB.",
            'foto_nota.mimes' => 'Foto nota atau barang harus berformat JPG atau PNG.',
            'foto_nota.mimetypes' => 'Isi berkas foto nota tidak sesuai format gambar yang diizinkan.',
            'foto_nota.max' => "Ukuran foto nota maksimal {$fotoMb} MB.",
        ];
    }
}
