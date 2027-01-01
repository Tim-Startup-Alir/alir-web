@extends('layouts.admin')

@section('title', 'Detail Verifikasi Mutasi')
@section('topbar_title', 'Detail Mutasi Stok')
@section('topbar_subtitle', 'Pemeriksaan pencatatan komunitas')

@section('content')
@php
    $statusBadge = match ($item->status_konfirmasi) {
        'dikonfirmasi' => 'teal',
        'ditolak' => 'red',
        default => 'amber',
    };
@endphp
<div class="mx-auto w-full max-w-screen-2xl space-y-5">
    @include('admin.inventaris._tabs')

    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0">
            <nav class="text-sm font-semibold text-slate-500" aria-label="Breadcrumb">
                <a class="text-teal-700 hover:underline" href="{{ route('admin.inventaris.index') }}">Pemantauan Inventaris</a>
                <span class="mx-2">/</span>
                <a class="text-teal-700 hover:underline" href="{{ route('admin.verifikasi-mutasi.index') }}">Verifikasi Mutasi</a>
                <span class="mx-2">/</span>
                <span>Detail Mutasi</span>
            </nav>
            <p class="kicker mt-4">Detail mutasi stok</p>
            <h2 class="mt-1 break-words text-2xl font-extrabold text-slate-800 sm:text-3xl">{{ $item->inventaris->nama_barang }}</h2>
        </div>
        <span class="tag {{ $statusBadge }}">{{ ucwords(str_replace('_', ' ', $item->status_konfirmasi)) }}</span>
    </header>

    @if (session('success'))
        <div class="flash ok">{{ session('success') }}</div>
    @endif
    @error('mutasi')<div class="flash err">{{ $message }}</div>@enderror

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(300px,.75fr)]">
        <section class="card flat min-w-0 p-4 sm:p-6">
            <h3 class="mb-4 font-extrabold text-slate-800">Informasi pencatatan</h3>
            <dl class="divide-y divide-slate-100">
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">Nama komunitas</dt>
                    <dd class="font-semibold text-slate-800">{{ $item->inventaris->komunitasRelawan->nama }}</dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">Nama barang</dt>
                    <dd class="font-semibold text-slate-800">{{ $item->inventaris->nama_barang }}</dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">Jenis mutasi</dt>
                    <dd><span class="tag {{ $item->jenis === 'masuk' ? 'teal' : 'navy' }}">{{ $item->jenis === 'masuk' ? 'Masuk' : 'Keluar' }}</span></dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">Jumlah dan satuan</dt>
                    <dd class="font-extrabold tabular-nums text-slate-900">
                        {{ number_format($item->jumlah, 0, ',', '.') }} {{ $item->inventaris->satuan_perlu_diperbarui ? '' : $item->inventaris->satuan_tampilan }}
                    </dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">{{ $item->jenis === 'masuk' ? 'Sumber barang' : 'Tujuan barang' }}</dt>
                    <dd class="break-words text-slate-700">{{ $item->keterangan ?: '-' }}</dd>
                </div>
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">Tanggal pencatatan</dt>
                    <dd class="text-slate-700">{{ $item->tanggal->translatedFormat('d M Y, H:i') }}</dd>
                </div>
                @if ($item->permintaanLogistik)
                    <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                        <dt class="muted text-sm font-semibold">Permintaan terkait</dt>
                        <dd class="font-semibold text-slate-700">{{ $item->permintaanLogistik->kode_permintaan }}</dd>
                    </div>
                @endif
                <div class="grid gap-1 py-3 sm:grid-cols-[220px_minmax(0,1fr)] sm:gap-6">
                    <dt class="muted text-sm font-semibold">Keterangan tambahan</dt>
                    <dd class="break-words text-slate-700">{{ $item->keterangan ?: '-' }}</dd>
                </div>
            </dl>
        </section>

        <aside class="space-y-5">
            @if ($item->status_konfirmasi === 'menunggu')
                <section class="card flat p-4 sm:p-5">
                    <h3 class="font-extrabold text-slate-800">Aksi Verifikasi</h3>
                    <p class="muted mt-1 text-sm">Keputusan admin akan memengaruhi status dan stok inventaris.</p>
                    <form method="POST" action="{{ route('admin.verifikasi-mutasi.konfirmasi', $item) }}" class="mt-5">
                        @csrf
                        <button class="btn btn-teal btn-lg w-full" type="submit" onclick="return confirm('Konfirmasi mutasi stok ini?')">
                            Konfirmasi Mutasi
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.verifikasi-mutasi.tolak', $item) }}" class="mt-5 space-y-3">
                        @csrf
                        <div class="field">
                            <label for="alasan_penolakan">Alasan penolakan <span class="text-red-600">*</span></label>
                            <textarea id="alasan_penolakan" name="alasan_penolakan" class="input" rows="4" minlength="3" maxlength="2000" required>{{ old('alasan_penolakan') }}</textarea>
                            @error('alasan_penolakan')<div class="err-msg">{{ $message }}</div>@enderror
                        </div>
                        <button class="btn btn-red w-full" type="submit" onclick="return confirm('Tolak pencatatan mutasi stok ini?')">Tolak Mutasi</button>
                    </form>
                </section>
            @else
                <section class="card flat p-4 sm:p-5">
                    <h3 class="font-extrabold text-slate-800">Hasil Verifikasi</h3>
                    <dl class="mt-4 space-y-4">
                        <div>
                            <dt class="muted text-sm font-semibold">Status</dt>
                            <dd class="mt-2"><span class="tag {{ $statusBadge }}">{{ ucwords(str_replace('_', ' ', $item->status_konfirmasi)) }}</span></dd>
                        </div>
                        <div>
                            <dt class="muted text-sm font-semibold">Admin penverifikator</dt>
                            <dd class="mt-1 font-semibold text-slate-800">{{ $item->pengonfirmasi?->name ?: '-' }}</dd>
                        </div>
                        <div>
                            <dt class="muted text-sm font-semibold">Waktu verifikasi</dt>
                            <dd class="mt-1 text-slate-700">{{ $item->dikonfirmasi_pada?->translatedFormat('d M Y, H:i') ?: '-' }}</dd>
                        </div>
                        @if ($item->status_konfirmasi === 'ditolak')
                            <div>
                                <dt class="muted text-sm font-semibold">Alasan penolakan</dt>
                                <dd class="mt-1 font-semibold text-red-700">{{ $item->alasan_penolakan ?: '-' }}</dd>
                            </div>
                        @endif
                    </dl>
                </section>
            @endif
        </aside>
    </div>
</div>

@push('styles')
<style>
    .inventory-tabs{display:flex;gap:6px;overflow-x:auto;border-bottom:1px solid #e2e8f0;margin-bottom:4px}
    .inventory-tabs a{white-space:nowrap;padding:11px 14px;border-bottom:3px solid transparent;color:#64748b;font-size:14px;font-weight:800;text-decoration:none}
    .inventory-tabs a.active{color:#0f766e;border-bottom-color:#0f766e}
    .inventory-tabs a:hover{color:#0f766e}
</style>
@endpush
@endsection
