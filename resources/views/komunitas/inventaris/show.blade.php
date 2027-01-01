@extends('layouts.komunitas')

@section('title', 'Detail Inventaris')

@section('content')
@php
    $satuan = $item->satuan_tampilan;
    $satuanPerluDiperbarui = $item->satuan_perlu_diperbarui;
    $badge = match ($item->level_stok) {
        'kritis' => 'red',
        'menipis' => 'amber',
        default => 'teal',
    };
@endphp
<div class="space-y-4 sm:space-y-5">
    <header class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <a href="{{ route('komunitas.inventaris.index') }}" class="inline-flex items-center gap-2 text-sm font-bold text-teal-700">
                <span aria-hidden="true">←</span> Inventaris
            </a>
            <p class="kicker mt-3">Detail inventaris</p>
            <h2 class="mt-1 break-words text-2xl font-extrabold text-slate-800 sm:text-3xl">{{ $item->nama_barang }}</h2>
            <p class="muted mt-2">{{ ucfirst($item->kategori) }} <span aria-hidden="true">·</span> {{ $satuan }}</p>
        </div>
        <div class="flex flex-wrap gap-2" role="group" aria-label="Aksi inventaris">
            <a class="btn btn-teal btn-sm" href="{{ route('komunitas.inventaris.mutasi.form', [$item, 'masuk']) }}">Stok Masuk</a>
            <a class="btn btn-navy btn-sm" href="{{ route('komunitas.inventaris.mutasi.form', [$item, 'keluar']) }}">Stok Keluar</a>
            <a class="btn btn-ghost btn-sm" href="{{ route('komunitas.inventaris.edit', $item) }}">Ubah Item</a>
            <form method="POST" action="{{ route('komunitas.inventaris.destroy', $item) }}" onsubmit="return confirm('Hapus item inventaris ini?')">
                @csrf
                @method('DELETE')
                <button class="btn btn-red btn-sm" type="submit">Hapus</button>
            </form>
        </div>
    </header>

    <section class="card flat p-4 sm:p-5">
        <div class="mb-3">
            <h3 class="font-extrabold text-slate-800">Informasi inventaris</h3>
            <p class="muted mt-1 text-sm">Ringkasan item dan ketersediaan stok saat ini.</p>
        </div>
        <dl class="divide-y divide-slate-100">
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(160px,220px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Nama item</dt>
                <dd class="break-words font-semibold text-slate-800">{{ $item->nama_barang }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(160px,220px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Kategori</dt>
                <dd class="text-slate-700">{{ ucfirst($item->kategori) }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(160px,220px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Satuan</dt>
                <dd class="text-slate-700">{{ $satuan }}</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(160px,220px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Stok tersedia</dt>
                <dd class="font-extrabold tabular-nums text-slate-900">{{ number_format($item->stok, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(160px,220px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Batas stok minimum</dt>
                <dd class="font-semibold tabular-nums text-slate-800">{{ number_format($item->stok_minimum, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</dd>
            </div>
            <div class="grid gap-1 py-3 sm:grid-cols-[minmax(160px,220px)_minmax(0,1fr)] sm:gap-6">
                <dt class="muted text-sm font-semibold">Kondisi stok</dt>
                <dd><span class="tag {{ $badge }}">{{ ucfirst($item->level_stok) }}</span></dd>
            </div>
        </dl>
    </section>

    <section class="card flat min-w-0 p-4 sm:p-5">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="font-extrabold text-slate-800">Riwayat mutasi</h3>
                <p class="muted mt-1 text-sm">Mutasi terbaru ditampilkan lebih dahulu.</p>
            </div>
            <span class="tag navy">{{ $mutasi->total() }} catatan</span>
        </div>
        @if ($mutasi->isEmpty())
            <div class="empty rounded-xl border border-dashed border-slate-200 bg-slate-50 px-4 py-8" role="status">
                <p class="font-bold text-slate-700">Belum ada riwayat mutasi</p>
                <p class="mt-1 text-sm font-normal">Catat stok masuk atau stok keluar untuk mulai membuat riwayat item ini.</p>
            </div>
        @else
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                    <tr>
                        <th>Tanggal</th>
                        <th>Jenis mutasi</th>
                        <th>Jumlah</th>
                        <th>Sumber / tujuan</th>
                        <th>Status konfirmasi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($mutasi as $catatan)
                        <tr>
                            <td class="whitespace-nowrap">{{ $catatan->tanggal->format('d M Y') }}</td>
                            <td><span class="tag {{ $catatan->jenis === 'masuk' ? 'teal' : 'navy' }}">{{ ucfirst($catatan->jenis) }}</span></td>
                            <td class="whitespace-nowrap font-bold tabular-nums">{{ number_format($catatan->jumlah, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</td>
                            <td class="min-w-48 break-words">{{ $catatan->keterangan }}</td>
                            <td>
                                @php
                                    $statusMutasiBadge = match ($catatan->status_konfirmasi) {
                                        'dikonfirmasi' => 'teal',
                                        'ditolak' => 'red',
                                        default => 'amber',
                                    };
                                @endphp
                                <span class="tag {{ $statusMutasiBadge }}">{{ ucwords(str_replace('_', ' ', $catatan->status_konfirmasi)) }}</span>
                                @if ($catatan->status_konfirmasi === 'ditolak' && $catatan->alasan_penolakan)
                                    <div class="mt-1 text-xs text-red-700">{{ $catatan->alasan_penolakan }}</div>
                                @endif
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
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush
