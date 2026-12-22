@extends('layouts.komunitas')

@section('title', 'Catat Distribusi Logistik')

@section('content')
<div class="logistics-page mx-auto w-full max-w-screen-2xl space-y-8">
    <header>
        <a href="{{ route('komunitas.permintaan-logistik.show', $permintaan) }}" class="text-sm font-bold text-teal-700">← Kembali ke permintaan</a>
        <h2 class="mt-3 text-3xl font-extrabold text-slate-800">Catat distribusi {{ $permintaan->kode_permintaan }}</h2>
        <p class="muted mt-2 text-base">Distribusi hanya dapat dicatat satu kali dan harus mengikuti jumlah yang disetujui admin.</p>
    </header>
    @error('permintaan')<div class="flash err text-base">{{ $message }}</div>@enderror
    @error('jumlah')<div class="flash err text-base">{{ $message }}</div>@enderror
    @if ($errors->has('items'))
        <div class="flash err text-base">{{ $errors->first('items') }}</div>
    @endif

    <section class="card flat">
        <h3 class="mb-5 text-xl font-extrabold text-slate-800">Informasi distribusi</h3>
        <dl class="logistics-details">
            <dt>Kode Permintaan</dt><dd class="font-semibold">{{ $permintaan->kode_permintaan }}</dd>
            <dt>Titik laporan</dt><dd class="font-semibold">{{ $permintaan->penugasan->laporanBanjir->kode_pelacakan }} · {{ $permintaan->penugasan->laporanBanjir->alamat_singkat }} · {{ $permintaan->penugasan->laporanBanjir->wilayah->nama_kelurahan ?? '-' }}</dd>
            <dt>Tanggal persetujuan</dt><dd class="font-semibold">{{ $permintaan->diproses_pada?->translatedFormat('d M Y, H:i') ?? '—' }}</dd>
        </dl>
    </section>

    <section class="card flat">
        <form method="POST" action="{{ route('komunitas.permintaan-logistik.distribusi.store', $permintaan) }}" class="space-y-7">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="field">
                    <label for="tujuan">Tujuan distribusi <span class="text-red-600">*</span></label>
                    <input id="tujuan" name="tujuan" class="input" maxlength="255" required value="{{ old('tujuan', $permintaan->penugasan->laporanBanjir->alamat_singkat) }}">
                    @error('tujuan')<div class="err-msg">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="tanggal">Tanggal distribusi <span class="text-red-600">*</span></label>
                    <input id="tanggal" name="tanggal" type="date" class="input" required value="{{ old('tanggal', now()->toDateString()) }}">
                    @error('tanggal')<div class="err-msg">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="tbl-wrap">
                <table class="tbl logistics-table min-w-[900px]">
                    <thead><tr><th>Nama barang</th><th>Jumlah diminta</th><th>Jumlah disetujui</th><th>Satuan</th><th>Jumlah didistribusikan</th></tr></thead>
                    <tbody>
                    @foreach ($permintaan->detail as $detail)
                        @php
                            $satuan = $detail->inventaris->satuan_tampilan;
                            $satuanPerluDiperbarui = $detail->inventaris->satuan_perlu_diperbarui;
                        @endphp
                        <tr>
                            <td>{{ $detail->inventaris->nama_barang }}</td>
                            <td>{{ number_format($detail->jumlah_diminta, 0, ',', '.') }}</td>
                            <td>{{ number_format($detail->jumlah_disetujui, 0, ',', '.') }}</td>
                            <td>{{ $satuanPerluDiperbarui ? 'Satuan perlu diperbarui' : $satuan }}</td>
                            <td>
                                {{ number_format($detail->jumlah_disetujui, 0, ',', '.') }}
                                <input name="items[{{ $detail->id }}]" type="hidden" value="{{ $detail->jumlah_disetujui }}">
                                @error("items.{$detail->id}")<div class="err-msg">{{ $message }}</div>@enderror
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @error('items')<div class="err-msg">{{ $message }}</div>@enderror
            <div class="flex justify-end gap-3">
                <a class="btn btn-ghost" href="{{ route('komunitas.permintaan-logistik.show', $permintaan) }}">Batal</a>
                <button class="btn btn-navy btn-lg" type="submit" onclick="return confirm('Catat seluruh jumlah yang disetujui ini dan kurangi stok inventaris?')">Konfirmasi &amp; Catat Distribusi</button>
            </div>
        </form>
    </section>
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
