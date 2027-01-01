@extends('layouts.admin')

@section('title', 'Detail Inventaris')
@section('topbar_title', 'Detail Inventaris')
@section('topbar_subtitle', 'Informasi inventaris mode pemantauan')

@section('content')
<div class="space-y-5">
    @include('admin.inventaris._tabs')
@php
    $satuan = $item->satuan_tampilan;
    $satuanPerluDiperbarui = $item->satuan_perlu_diperbarui;
    $badge = match ($item->level_stok) {
        'kritis' => 'red',
        'menipis' => 'amber',
        default => 'teal',
    };
@endphp
<div class="mx-auto w-full max-w-screen-2xl space-y-5">
    <header>
        <a href="{{ route('admin.inventaris.index') }}" class="text-sm font-bold text-teal-700">← Kembali ke pemantauan</a>
        <p class="kicker mt-3">Detail inventaris</p>
        <h2 class="mt-1 break-words text-2xl font-extrabold text-slate-800 sm:text-3xl">{{ $item->nama_barang }}</h2>
        <p class="muted mt-2">{{ $item->komunitasRelawan->nama }} <span aria-hidden="true">·</span> {{ ucfirst($item->kategori) }}</p>
    </header>

    <section class="card flat p-4 sm:p-5">
        <h3 class="mb-3 font-extrabold text-slate-800">Informasi barang</h3>
        <dl class="divide-y divide-slate-100">
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Nama barang</dt>
                <dd class="font-semibold text-slate-800">{{ $item->nama_barang }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Komunitas pemilik</dt>
                <dd class="text-slate-700">{{ $item->komunitasRelawan->nama }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Kategori</dt>
                <dd class="text-slate-700">{{ ucfirst($item->kategori) }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Satuan</dt>
                <dd class="text-slate-700">{{ $satuanPerluDiperbarui ? 'Satuan perlu diperbarui' : $satuan }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Stok aktual</dt>
                <dd class="font-extrabold tabular-nums text-slate-900">{{ number_format($item->stok, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Batas minimum stok</dt>
                <dd class="font-semibold tabular-nums text-slate-800">{{ number_format($item->stok_minimum, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Status stok</dt>
                <dd><span class="tag {{ $badge }}">{{ ucfirst($item->level_stok) }}</span></dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(180px,240px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Dibuat / diperbarui</dt>
                <dd class="text-slate-700">{{ $item->created_at?->translatedFormat('d M Y, H:i') ?? '-' }} <span aria-hidden="true">·</span> {{ $item->updated_at?->translatedFormat('d M Y, H:i') ?? '-' }}</dd>
            </div>
        </dl>
    </section>

    <section class="card flat min-w-0 p-4 sm:p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="font-extrabold text-slate-800">Riwayat mutasi</h3>
                <p class="muted mt-1 text-sm">Riwayat dicatat oleh komunitas dan ditampilkan read-only.</p>
            </div>
            <span class="tag navy">{{ $mutasi->total() }} catatan</span>
        </div>
        @if ($mutasi->isEmpty())
            <div class="empty rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8">Belum ada riwayat mutasi.</div>
        @else
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jenis Mutasi</th>
                        <th>Jumlah</th>
                        <th>Sumber / tujuan</th>
                        <th>Keterangan</th>
                        <th>Status konfirmasi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($mutasi as $catatan)
                        <tr>
                            <td class="whitespace-nowrap">{{ $catatan->tanggal->format('d M Y, H:i') }}</td>
                            <td><span class="tag {{ $catatan->jenis === 'masuk' ? 'teal' : 'navy' }}">{{ ucfirst($catatan->jenis) }}</span></td>
                            <td class="whitespace-nowrap font-bold tabular-nums">{{ number_format($catatan->jumlah, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</td>
                            <td class="min-w-48 break-words">{{ $catatan->keterangan ?: '-' }}</td>
                            <td>{{ $catatan->permintaanLogistik?->kode_permintaan ? 'Permintaan '.$catatan->permintaanLogistik->kode_permintaan : '-' }}</td>
                            <td>
                                @php
                                    $statusMutasiBadge = match ($catatan->status_konfirmasi) {
                                        'dikonfirmasi' => 'teal',
                                        'ditolak' => 'red',
                                        default => 'amber',
                                    };
                                @endphp
                                <span class="tag {{ $statusMutasiBadge }}">{{ ucwords(str_replace('_', ' ', $catatan->status_konfirmasi)) }}</span>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $mutasi->links() }}</div>
        @endif
    </section>
</div>
</div>
@endsection
