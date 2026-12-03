@extends('layouts.admin')

@section('title', 'Pratinjau Kabar WhatsApp')
@section('topbar_title', 'Pratinjau Kabar WhatsApp')
@section('topbar_subtitle', 'Periksa pesan sebelum membuka WhatsApp')

@section('content')
    <div class="pg-h">
        <div>
            <span class="kicker">{{ $laporan->kode_pelacakan }}</span>
            <h1>{{ $laporan->wilayah?->nama_kelurahan ?? $laporan->alamat_singkat }}</h1>
            <p class="muted">Status: {{ \App\Enums\StatusLaporan::labelDari($laporan->status) }} · Nomor: {{ $nomorTersamar }}</p>
        </div>
        <a class="btn btn-ghost" href="{{ route('admin.kabar-whatsapp.index') }}">Kembali ke daftar</a>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="card">
            <h2 class="font-bold">Pesan kabar</h2>
            @if ($galatTemplate)
                <div class="flash warn" role="alert">{{ $galatTemplate }}</div>
            @endif
            @if (! $laporan->setuju_dihubungi)
                <div class="flash err" role="alert">Pelapor tidak menyetujui untuk dihubungi. Kabar WhatsApp tidak dapat dikirim.</div>
            @endif
            @if ($draf)
                <form id="form-kirim-kabar" method="POST" action="{{ route('admin.kabar-whatsapp.kirim', $laporan) }}" target="_blank" class="grid gap-4 mt-4">
                    @csrf
                    <label class="grid gap-1 small font-bold" for="keterangan-kabar">Keterangan (opsional)
                        <textarea class="input" id="keterangan-kabar" name="keterangan" rows="3" maxlength="300" dusk="keterangan-kabar">{{ old('keterangan', $keterangan) }}</textarea>
                    </label>
                    <label class="grid gap-1 small font-bold" for="pesan-kabar">Pesan · maksimal 1000 karakter
                        <textarea class="input" id="pesan-kabar" name="pesan" rows="7" maxlength="1000" required dusk="pesan-kabar">{{ old('pesan', $draf['pesan']) }}</textarea>
                    </label>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <span class="xs muted"><span id="hitung-pesan">{{ mb_strlen(old('pesan', $draf['pesan'])) }}</span>/1000 karakter</span>
                        <button class="btn btn-coral" type="submit" dusk="kirim-via-whatsapp" @disabled(! $laporan->setuju_dihubungi)>
                            <i data-lucide="send"></i>Kirim via WhatsApp
                        </button>
                    </div>
                </form>
            @endif
        </section>

        <section class="card">
            <h2 class="font-bold">Riwayat kabar</h2>
            @forelse ($riwayat as $kabar)
                <article class="border-b border-slate-200 py-3" dusk="riwayat-kabar-{{ $kabar->id }}">
                    <p class="font-bold">{{ \App\Enums\StatusLaporan::labelDari($kabar->status_laporan) }}</p>
                    <p class="xs muted">
                        @if ($kabar->status_pengiriman === 'terkirim')
                            Terkirim · {{ $kabar->dikirim_pada?->format('d-m-Y H:i') }}
                        @elseif ($kabar->status_laporan !== $laporan->status)
                            Tidak berlaku · status laporan berubah setelah tautan dibuka
                        @else
                            Menunggu Konfirmasi · tautan dibuka {{ $kabar->dibuka_pada?->format('d-m-Y H:i') }}
                        @endif
                        · {{ $kabar->pengirim?->name ?? 'Admin' }}
                    </p>
                    @if ($kabar->status_pengiriman === 'menunggu_konfirmasi' && $kabar->status_laporan === $laporan->status && $laporan->setuju_dihubungi)
                        <form method="POST" action="{{ route('admin.kabar-whatsapp.konfirmasi', $kabar) }}" class="mt-2">
                            @csrf
                            <button class="btn btn-ghost btn-sm" type="submit" dusk="konfirmasi-terkirim-{{ $kabar->id }}">Konfirmasi Terkirim</button>
                        </form>
                    @endif
                    <p class="mt-2 whitespace-pre-line">{{ $kabar->pesan }}</p>
                </article>
            @empty
                <div class="empty" dusk="riwayat-kabar-kosong">Belum ada kabar.</div>
            @endforelse
        </section>
    </div>
@endsection

@push('scripts')
<script>
    const isiPesanKabar = document.getElementById('pesan-kabar');
    const hitungPesanKabar = document.getElementById('hitung-pesan');

    isiPesanKabar?.addEventListener('input', () => {
        hitungPesanKabar.textContent = String(isiPesanKabar.value.length);
    });
</script>
@endpush
