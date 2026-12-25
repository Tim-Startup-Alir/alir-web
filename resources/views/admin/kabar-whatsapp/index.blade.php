@extends('layouts.admin')

@section('title', 'Kabar WhatsApp')
@section('topbar_title', 'Kabar WhatsApp')
@section('topbar_subtitle', 'Kirim kabar status secara manual melalui WhatsApp')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">KOMUNIKASI PELAPOR</span>
            <h1>Kabar WhatsApp</h1>
            <p class="muted">Nomor pelapor disamarkan. Pengiriman dibuka manual melalui wa.me.</p>
        </div>
    </div>

    <div class="card">
        <form method="GET" action="{{ route('admin.kabar-whatsapp.index') }}" class="flex flex-wrap items-end gap-3 mb-5">
            <label class="grid gap-1 small font-bold">Kabar
                <select class="input" name="filter" dusk="filter-kabar">
                    <option value="belum_dikirim" @selected($jenis === 'belum_dikirim')>Belum Dikirim</option>
                    <option value="menunggu_konfirmasi" @selected($jenis === 'menunggu_konfirmasi')>Menunggu Konfirmasi</option>
                    <option value="terkirim" @selected($jenis === 'terkirim')>Terkirim</option>
                    <option value="semua" @selected($jenis === 'semua')>Semua status kabar</option>
                </select>
            </label>
            <label class="grid gap-1 small font-bold">Status laporan
                <select class="input" name="status" dusk="filter-status-kabar">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(($filter['status'] ?? '') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 small font-bold">Wilayah
                <select class="input" name="wilayah_id" dusk="filter-wilayah-kabar">
                    <option value="">Semua wilayah</option>
                    @foreach ($wilayah as $item)
                        <option value="{{ $item->id }}" @selected((string) ($filter['wilayah_id'] ?? '') === (string) $item->id)>{{ $item->nama_kelurahan }}</option>
                    @endforeach
                </select>
            </label>
            <label class="grid gap-1 small font-bold">Kode pelacakan
                <input class="input" type="search" name="q" value="{{ $filter['q'] ?? '' }}" dusk="cari-kode-kabar">
            </label>
            <button class="btn btn-navy btn-sm" type="submit" dusk="terapkan-filter-kabar">Terapkan</button>
        </form>

        @if ($laporans->isEmpty())
            <div class="empty" dusk="kabar-kosong">Belum ada data kabar untuk filter ini.</div>
        @else
            <div class="tbl-wrap" style="overflow-x:auto">
                <table class="tbl">
                    <thead><tr><th>Kode</th><th>Lokasi</th><th>Status</th><th>Nomor pelapor</th><th>Kabar</th><th>Waktu terakhir</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @foreach ($laporans as $laporan)
                            <tr dusk="kabar-row-{{ $laporan->id }}">
                                <td class="mono font-bold">{{ $laporan->kode_pelacakan }}</td>
                                <td>{{ $laporan->wilayah?->nama_kelurahan ?? $laporan->alamat_singkat }}</td>
                                <td>{{ \App\Enums\StatusLaporan::labelDari($laporan->status) }}</td>
                                <td>{{ $laporan->setuju_dihubungi ? $laporan->nomor_wa_tersamar : '—' }}</td>
                                <td>
                                    @if (! $laporan->setuju_dihubungi)
                                        <span class="tag coral">Tidak bersedia dihubungi</span>
                                    @elseif ($laporan->sudah_dikabari)
                                        <span class="tag teal">Terkirim</span>
                                    @elseif ($laporan->kabarWhatsappTerakhir?->status_pengiriman === 'menunggu_konfirmasi' && $laporan->kabarWhatsappTerakhir?->status_laporan === $laporan->status)
                                        <span class="tag amber">Menunggu Konfirmasi</span>
                                    @else
                                        <span class="tag amber">Belum Dikirim</span>
                                    @endif
                                </td>
                                <td>{{ $laporan->kabarWhatsappTerakhir?->dikirim_pada?->format('d-m-Y H:i') ?? $laporan->kabarWhatsappTerakhir?->dibuka_pada?->format('d-m-Y H:i') ?? '—' }}</td>
                                <td>
                                    @if ($laporan->setuju_dihubungi)
                                        <a class="btn btn-ghost btn-sm" href="{{ route('admin.kabar-whatsapp.show', $laporan) }}" dusk="buka-kabar-{{ $laporan->id }}">Kirim kabar</a>
                                    @else
                                        <button class="btn btn-ghost btn-sm" type="button" disabled>Kirim kabar</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($laporans->hasPages())<div class="mt-5">{{ $laporans->links() }}</div>@endif
        @endif
    </div>
@endsection
