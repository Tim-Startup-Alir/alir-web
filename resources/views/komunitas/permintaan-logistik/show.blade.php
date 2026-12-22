@extends('layouts.komunitas')

@section('title', 'Detail Permintaan Logistik')

@section('content')
<div class="logistics-page mx-auto w-full max-w-screen-2xl space-y-8">
    <header class="flex flex-wrap items-end justify-between gap-5">
        <div>
            <a href="{{ route('komunitas.permintaan-logistik.index') }}" class="text-base font-bold text-teal-700">← Kembali ke permintaan</a>
            <h2 class="mt-4 text-3xl font-extrabold text-slate-800">Permintaan {{ $permintaan->kode_permintaan }}</h2>
            <p class="muted mt-2 text-base">Dibuat {{ $permintaan->created_at->translatedFormat('d M Y, H:i') }}</p>
        </div>
        <span class="permintaan-status-badge" data-status="{{ $permintaan->status }}">{{ ucwords(str_replace('_', ' ', $permintaan->status)) }}</span>
    </header>

    @if (session('success'))
        <div class="flash ok text-base">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="flash err text-base">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($permintaan->status === 'draft')
        <div class="flash info text-base">Draft belum dikirim ke admin. Periksa stok dan ajukan saat permintaan siap.</div>
    @elseif ($permintaan->status === 'dibatalkan')
        <div class="flash warn text-base">Permintaan ini dibatalkan dan tersimpan sebagai riwayat. Permintaan tidak dapat diedit atau diajukan kembali.</div>
    @endif

    <section class="card flat">
        <h3 class="mb-5 text-xl font-extrabold text-slate-800">Informasi permintaan</h3>
        <dl class="logistics-details">
            <dt>Komunitas pengaju</dt><dd class="font-semibold">{{ $permintaan->komunitasRelawan->nama }}</dd>
            <dt>Titik laporan</dt>
            <dd class="font-semibold">{{ $permintaan->penugasan->laporanBanjir->kode_pelacakan }} · {{ $permintaan->penugasan->laporanBanjir->alamat_singkat }} · {{ $permintaan->penugasan->laporanBanjir->wilayah->nama_kelurahan ?? '-' }}</dd>
            <dt>Status</dt><dd><span class="permintaan-status-badge" data-status="{{ $permintaan->status }}">{{ ucwords(str_replace('_', ' ', $permintaan->status)) }}</span></dd>
            <dt>Dibuat</dt><dd class="font-semibold">{{ $permintaan->created_at->translatedFormat('d M Y, H:i') }}</dd>
            <dt>Keterangan</dt><dd>{{ $permintaan->keterangan ?: '—' }}</dd>
            @if ($permintaan->status === 'ditolak')
                <dt>Alasan penolakan</dt><dd class="font-semibold text-red-700">{{ $permintaan->alasan }}</dd>
            @endif
        </dl>
    </section>

    <section class="card flat">
        <h3 class="mb-5 text-xl font-extrabold text-slate-800">Barang permintaan</h3>
        <div class="tbl-wrap">
            <table class="tbl logistics-table min-w-[760px]">
                <thead><tr><th>Barang</th><th>Stok saat ini</th><th>Diminta</th><th>Disetujui</th></tr></thead>
                <tbody>
                @foreach ($permintaan->detail as $detail)
                    @php
                        $satuan = $detail->inventaris->satuan_tampilan;
                        $satuanPerluDiperbarui = $detail->inventaris->satuan_perlu_diperbarui;
                    @endphp
                    <tr>
                        <td>{{ $detail->inventaris->nama_barang }} <span class="muted">({{ $satuan }})</span></td>
                        <td>{{ number_format($detail->inventaris->stok, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</td>
                        <td>{{ number_format($detail->jumlah_diminta, 0, ',', '.') }}@unless ($satuanPerluDiperbarui) {{ $satuan }}@endunless</td>
                        <td>{{ $detail->jumlah_disetujui === null ? 'Menunggu keputusan' : number_format($detail->jumlah_disetujui, 0, ',', '.') }}@if ($detail->jumlah_disetujui !== null && ! $satuanPerluDiperbarui) {{ $satuan }}@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <div class="flex flex-wrap justify-end gap-4">
        @if ($permintaan->status === 'draft')
            <a class="btn btn-ghost btn-lg" href="{{ route('komunitas.permintaan-logistik.edit', $permintaan) }}">Edit Draft</a>
            <form method="POST" action="{{ route('komunitas.permintaan-logistik.submit', $permintaan) }}" onsubmit="return confirm('Ajukan draft ini ke Tim Startup ALIR? Stok akan divalidasi sebelum diajukan.')">
                @csrf
                @method('PATCH')
                <button class="btn btn-navy btn-lg" type="submit">Ajukan Permintaan</button>
            </form>
        @elseif ($permintaan->status === 'diajukan')
            <form method="POST" action="{{ route('komunitas.permintaan-logistik.cancel', $permintaan) }}" onsubmit="return confirm('Batalkan pengajuan ini? Permintaan tidak dapat diajukan kembali.')">
                @csrf
                @method('PATCH')
                <button class="btn btn-red btn-lg" type="submit">Batalkan Pengajuan</button>
            </form>
            <form method="POST" action="{{ route('komunitas.permintaan-logistik.revert-to-draft', $permintaan) }}" onsubmit="return confirm('Kembalikan pengajuan ke draft untuk direvisi? Admin akan diberi tahu.')">
                @csrf
                @method('PATCH')
                <button class="btn btn-ghost btn-lg" type="submit">Kembalikan ke Draft</button>
            </form>
        @elseif (in_array($permintaan->status, ['disetujui', 'disetujui_sebagian'], true))
            <a class="btn btn-navy btn-lg" href="{{ route('komunitas.permintaan-logistik.distribusi.create', $permintaan) }}">Catat Distribusi</a>
        @endif
    </div>
</div>
@endsection

@push('styles')
<style>
    .logistics-details{display:grid;grid-template-columns:minmax(180px,260px) minmax(0,1fr);column-gap:28px;row-gap:18px;font-size:16px}
    .logistics-details dt{color:var(--s-500);font-weight:700}
    .logistics-details dd{margin:0;overflow-wrap:anywhere}
    @media(max-width:700px){.logistics-details{grid-template-columns:1fr;row-gap:6px}.logistics-details dd{margin-bottom:14px}}
</style>
@endpush
