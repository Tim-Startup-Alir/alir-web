@extends('layouts.admin')

@section('title', 'Permintaan Logistik')
@section('topbar_title', 'Koordinasi Operasional')
@section('topbar_subtitle', 'Panel Tim Startup ALIR')

@section('content')
<div class="logistics-page mx-auto w-full max-w-screen-2xl space-y-8">
    <header>
        <h2 class="text-3xl font-extrabold text-slate-800">Permintaan Logistik</h2>
        <p class="muted mt-2 text-base">Pantau dan tinjau permintaan logistik yang diajukan oleh komunitas relawan.</p>
    </header>
    @if ($notifikasi->isNotEmpty())
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-200 bg-amber-50 px-5 py-3 text-sm">
            <div class="min-w-0 flex-1">
                @foreach ($notifikasi->take(3) as $itemNotifikasi)
                    <a class="block truncate font-semibold text-slate-800 hover:text-teal-800"
                        href="{{ $itemNotifikasi->data['url'] ?? route('admin.permintaan-logistik.index') }}">
                        {{ $itemNotifikasi->data['pesan'] ?? 'Pembaruan permintaan logistik.' }}
                    </a>
                @endforeach
            </div>
            <span class="rounded-full bg-amber-100 px-3 py-1 font-bold text-amber-800">{{ $notifikasi->count() }} belum dibaca</span>
        </div>
    @endif
    <section class="card flat">
        <form method="GET" action="{{ route('admin.permintaan-logistik.index') }}" class="mb-5 grid gap-4 border-b border-slate-200 pb-5 md:grid-cols-[minmax(280px,1fr)_220px_auto]">
            <div class="field">
                <label for="q">Cari permintaan</label>
                <input id="q" name="q" type="search" class="input" value="{{ request('q') }}" placeholder="Cari kode permintaan atau nama komunitas...">
            </div>
            <div class="field">
                <label for="status">Status</label>
                <select id="status" name="status" class="input">
                    <option value="">Semua status</option>
                    @foreach ([
                        'diajukan' => 'Diajukan',
                        'disetujui' => 'Disetujui',
                        'disetujui_sebagian' => 'Disetujui sebagian',
                        'ditolak' => 'Ditolak',
                        'dibatalkan' => 'Dibatalkan',
                        'didistribusikan' => 'Didistribusikan',
                    ] as $statusValue => $statusLabel)
                        <option value="{{ $statusValue }}" @selected(request('status') === $statusValue)>{{ $statusLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-3">
                <button class="btn btn-navy" type="submit">Cari</button>
                <a class="btn btn-ghost" href="{{ route('admin.permintaan-logistik.index') }}">Reset</a>
            </div>
        </form>
        @if ($permintaan->isEmpty())
            <div class="empty text-base">Tidak ada permintaan yang sesuai dengan pencarian atau filter.</div>
        @else
            <div class="tbl-wrap">
                <table class="tbl logistics-table logistics-list-table min-w-[1060px]">
                    <colgroup>
                        <col style="width:12%">
                        <col style="width:15.5%">
                        <col style="width:17%">
                        <col style="width:15.5%">
                        <col style="width:9.5%">
                        <col style="width:16.5%">
                        <col style="width:14%">
                    </colgroup>
                    <thead><tr><th>ID</th><th>Nama Komunitas</th><th>Titik Laporan</th><th>Tanggal Pengajuan</th><th class="text-center">Jenis Barang</th><th class="text-center">Status</th><th class="text-right">Aksi</th></tr></thead>
                    <tbody>
                    @foreach ($permintaan as $item)
                        @php
                        @endphp
                        <tr>
                            <td>
                                <a class="font-bold text-slate-800 hover:underline whitespace-nowrap" href="{{ route('admin.permintaan-logistik.show', $item) }}">{{ $item->kode_permintaan }}</a>
                            </td>
                            <td class="break-words">{{ $item->komunitasRelawan->nama }}</td>
                            <td>
                                <strong>{{ $item->penugasan->laporanBanjir->kode_pelacakan }}</strong>
                                <div class="muted mt-1">{{ $item->penugasan->laporanBanjir->alamat_singkat }} · {{ $item->penugasan->laporanBanjir->wilayah->nama_kelurahan ?? '-' }}</div>
                            </td>
                            <td class="whitespace-nowrap">{{ ($item->diajukan_pada ?? $item->created_at)->translatedFormat('d M Y, H:i') }}</td>
                            <td class="text-center whitespace-nowrap">{{ $item->detail->count() }} jenis</td>
                            <td class="status-cell"><span class="permintaan-status-badge" data-status="{{ $item->status }}">{{ ucwords(str_replace('_', ' ', $item->status)) }}</span></td>
                            <td class="action-cell"><a class="btn btn-ghost" href="{{ route('admin.permintaan-logistik.show', $item) }}">Tinjau Detail</a></td>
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
