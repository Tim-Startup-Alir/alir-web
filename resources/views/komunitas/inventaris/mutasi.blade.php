@extends('layouts.komunitas')

@section('title', $jenis === 'masuk' ? 'Mutasi Stok Masuk' : 'Mutasi Stok Keluar')

@section('content')
@php
    $satuan = $item->satuan_tampilan;
    $satuanPerluDiperbarui = $item->satuan_perlu_diperbarui;
    $labelJumlah = $satuanPerluDiperbarui ? 'Jumlah' : "Jumlah ({$satuan})";
@endphp
<div class="mx-auto max-w-3xl space-y-5">
    <header>
        <a href="{{ route('komunitas.inventaris.show', $item) }}" class="text-sm font-bold text-teal-700">← Kembali ke detail item</a>
        <h2 class="mt-3 text-2xl font-extrabold text-slate-800">Catat stok {{ $jenis }}</h2>
        <p class="muted mt-1">{{ $item->nama_barang }} · Stok tersedia {{ number_format($item->stok, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</p>
        @if ($satuanPerluDiperbarui)
            <p class="mt-1 text-sm font-semibold text-amber-700">Satuan mengandung angka. Perbarui nama unit melalui edit inventaris agar mutasi memiliki satuan yang jelas.</p>
        @endif
        <p class="mt-2 text-sm font-semibold text-amber-700">Pencatatan ini belum mengubah stok. Stok akan berubah setelah dikonfirmasi Admin ALIR.</p>
    </header>
    <section class="card flat">
        <form method="POST" action="{{ route('komunitas.inventaris.mutasi.store', [$item, $jenis]) }}" class="space-y-5">
            @csrf
            <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">
            <div class="grid-alir g2">
                <div class="field">
                    <label for="keterangan">{{ $jenis === 'masuk' ? 'Sumber barang' : 'Tujuan barang' }} <span class="text-red-600">*</span></label>
                    <input id="keterangan" name="keterangan" type="text" maxlength="255" required
                        class="input {{ $errors->has('keterangan') ? 'err' : '' }}" value="{{ old('keterangan') }}">
                    @error('keterangan')<div class="err-msg">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="jumlah">{{ $labelJumlah }} <span class="text-red-600">*</span></label>
                    <input id="jumlah" name="jumlah" type="number" min="1" max="4294967295" step="1" required
                        class="input {{ $errors->has('jumlah') ? 'err' : '' }}" value="{{ old('jumlah') }}">
                    @if ($satuanPerluDiperbarui)
                        <p class="muted text-sm">Masukkan jumlah sebagai angka; satuan inventaris perlu diperbarui.</p>
                    @endif
                    @error('jumlah')<div class="err-msg">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="tanggal">Tanggal mutasi <span class="text-red-600">*</span></label>
                    <input id="tanggal" name="tanggal" type="date" required
                        class="input {{ $errors->has('tanggal') ? 'err' : '' }}" value="{{ old('tanggal', now()->toDateString()) }}">
                    @error('tanggal')<div class="err-msg">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-3">
                <a class="btn btn-ghost" href="{{ route('komunitas.inventaris.show', $item) }}">Batal</a>
                <button class="btn {{ $jenis === 'masuk' ? 'btn-teal' : 'btn-navy' }}" type="submit">Simpan mutasi</button>
            </div>
        </form>
    </section>
</div>
@endsection
