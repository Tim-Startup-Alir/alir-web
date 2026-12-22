@extends('layouts.komunitas')

@section('title', 'Permintaan Logistik')

@section('content')
<div class="logistics-page mx-auto w-full max-w-screen-2xl space-y-8">
    <header class="flex flex-wrap items-end justify-between gap-5">
        <div>
            <span class="kicker">LOGISTIK KOMUNITAS</span>
            <h2 class="mt-2 text-3xl font-extrabold text-slate-800">Permintaan Logistik</h2>
            <p class="muted mt-2 text-base">Simpan kebutuhan sebagai draft, lalu ajukan saat siap.</p>
        </div>
        <a class="btn btn-navy btn-lg" href="{{ route('komunitas.permintaan-logistik.create') }}">
            <i data-lucide="plus"></i>Buat permintaan
        </a>
    </header>

    <section class="card flat">
        @if ($permintaan->isEmpty())
            <div class="empty text-base">
                <i data-lucide="package-search" class="mx-auto mb-4 h-10 w-10"></i>
                <p>Belum ada permintaan logistik.</p>
                <a class="btn btn-teal mt-5" href="{{ route('komunitas.permintaan-logistik.create') }}">Buat permintaan pertama</a>
            </div>
        @else
            <div class="tbl-wrap">
                <table class="tbl logistics-table logistics-list-table min-w-[1060px]">
                    <colgroup>
                        <col style="width:12%">
                        <col style="width:16.5%">
                        <col style="width:9.5%">
                        <col style="width:18.5%">
                        <col style="width:13%">
                        <col style="width:16%">
                        <col style="width:13%">
                    </colgroup>
                    <thead>
                    <tr>
                        <th>ID</th>
                        <th>Barang</th>
                        <th class="text-center">Jumlah</th>
                        <th>Titik laporan</th>
                        <th>Dibuat</th>
                        <th class="text-center">Status</th>
                        <th class="text-right">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($permintaan as $item)
                        @php
                            $ringkasanBarang = $item->detail->pluck('inventaris.nama_barang')->filter()->implode(', ');
                            $ringkasanJumlah = $item->detail->map(fn ($detail) => number_format($detail->jumlah_diminta, 0, ',', '.').($detail->inventaris->satuan_perlu_diperbarui ? '' : ' '.$detail->inventaris->satuan_tampilan))->implode(', ');
                        @endphp
                        <tr>
                            <td class="whitespace-nowrap">
                                <a class="font-bold text-slate-800 hover:underline" href="{{ route('komunitas.permintaan-logistik.show', $item) }}">{{ $item->kode_permintaan }}</a>
                            </td>
                            <td class="break-words">{{ $ringkasanBarang ?: 'Belum ada barang' }}</td>
                            <td class="break-words text-center">{{ $ringkasanJumlah ?: '—' }}</td>
                            <td>
                                <strong>{{ $item->penugasan->laporanBanjir->kode_pelacakan }}</strong>
                                <div class="muted mt-1">{{ $item->penugasan->laporanBanjir->alamat_singkat }} · {{ $item->penugasan->laporanBanjir->wilayah->nama_kelurahan ?? '-' }}</div>
                            </td>
                            <td class="whitespace-nowrap">{{ $item->created_at->translatedFormat('d M Y, H:i') }}</td>
                            <td class="status-cell"><span class="permintaan-status-badge" data-status="{{ $item->status }}">{{ ucwords(str_replace('_', ' ', $item->status)) }}</span></td>
                            <td class="action-cell">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <a class="btn btn-ghost" href="{{ route('komunitas.permintaan-logistik.show', $item) }}">Detail</a>
                                    @if ($item->status === 'draft')
                                        <a class="btn btn-navy" href="{{ route('komunitas.permintaan-logistik.edit', $item) }}">Edit Draft</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $permintaan->links() }}</div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script>if(window.lucide)window.lucide.createIcons();</script>
@endpush
