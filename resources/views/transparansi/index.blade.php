@extends('layouts.public')

@section('title', 'Dashboard Transparansi - ALIR')
@section('description', 'Ringkasan sebaran laporan, donasi masuk vs dana dibelanjakan, realisasi wishlist, dan barang tersalur di Kota Pekalongan.')

@push('head')
    @vite('resources/js/landing/transparansi-chart.js')
@endpush

@php
    $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
@endphp

@section('content')
<div class="pg-transparansi pb-20">
    <header class="ld-hero text-paper pt-[128px] pb-16">
        <div class="mx-auto max-w-[1240px] px-(--gutter)">
            <span class="kicker" style="color:#FFB27A">DASHBOARD TRANSPARANSI &middot; FR-20 / FR-21</span>
            <h1 class="mt-2 text-[clamp(34px,5vw,64px)] leading-[.96] tracking-[-.04em]">Donasi masuk, belanja, dan penyaluran terbuka.</h1>
            <p class="mt-4 max-w-[680px] text-s-300">
                Pantau perbandingan dana donasi yang diterima dan dibelanjakan, sebaran titik laporan terverifikasi, serta telusuri alur satu wishlist hingga barang disalurkan ke lokasi banjir.
            </p>
        </div>
    </header>

    <section class="sec-w" style="padding-top:40px">
        <div class="ledger">
            <div class="chip-l">
                <small>Donasi Masuk (Berhasil)</small>
                <b>{{ $rp($ringkasan['dana_masuk']) }}</b>
            </div>
            <div class="chip-l">
                <small>Dana Dibelanjakan</small>
                <b>{{ $rp($ringkasan['dana_dibelanjakan']) }}</b>
            </div>
            <div class="chip-l teal">
                <small>Saldo Siap Belanja</small>
                <b>{{ $rp($ringkasan['saldo_siap_belanja']) }}</b>
            </div>
            <div class="chip-l">
                <small>Transaksi Berhasil</small>
                <b>{{ number_format($ringkasan['total_donatur'], 0, ',', '.') }}</b>
            </div>
            <div class="chip-l">
                <small>Total Barang Tersalur</small>
                <b>{{ number_format($ringkasan['total_barang_tersalur'], 0, ',', '.') }} unit</b>
            </div>
        </div>
        <p class="xs muted mb-6">
            {{-- TODO(S9): Catatan informasi bahwa transaksi donasi mengikuti status pembayaran yang berhasil dicatat sistem. --}}
            Hanya transaksi donasi berstatus <b>berhasil</b> yang dihitung. Identitas donatur anonim ditampilkan sebagai <b>Anonim</b> tanpa informasi kontak pribadi.
        </p>

        <div class="grid gap-6 md:grid-cols-2 mb-12">
            <div class="card flat">
                <h2 class="text-lg mb-3">Donasi Masuk vs Dana Dibelanjakan</h2>
                <div style="height:260px"><canvas id="chart-donasi-belanja" aria-label="Grafik donasi masuk dibandingkan dana dibelanjakan"></canvas></div>
            </div>
            <div class="card flat">
                <h2 class="text-lg mb-3">Sebaran Laporan Terverifikasi per Kelurahan</h2>
                <div style="height:260px"><canvas id="chart-sebaran-laporan" aria-label="Grafik sebaran laporan banjir terverifikasi"></canvas></div>
            </div>
        </div>

        {{-- Penelusuran 1 Wishlist -> Realisasi Pembelian -> Distribusi Bantuan --}}
        <div class="card flat mb-12" id="penelusuran">
            <div class="row between wrapx mb-5" style="gap:16px">
                <div>
                    <span class="kicker">PENELUSURAN DONASI WISHLIST</span>
                    <h2 class="text-2xl mt-1">Telusuri Donasi hingga Penyaluran</h2>
                </div>
                @if ($wishlistList->isNotEmpty())
                    <form method="GET" action="{{ route('transparansi') }}#penelusuran" class="row" style="gap:8px">
                        <select name="wishlist" class="input" style="min-width:240px" aria-label="Pilih wishlist untuk ditelusuri">
                            @foreach ($wishlistList as $wl)
                                <option value="{{ $wl->id }}" @selected($penelusuran && $penelusuran['wishlist']->id === $wl->id)>
                                    {{ $wl->nama_barang }} ({{ $wl->komunitasRelawan?->nama }})
                                </option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn btn-navy btn-sm" dusk="btn-telusuri-wishlist">Telusuri</button>
                    </form>
                @endif
            </div>

            @if ($penelusuran)
                @php $wAktif = $penelusuran['wishlist']; @endphp
                <div class="grid gap-4 md:grid-cols-3 mb-6">
                    <div class="rounded-2xl bg-s-100 p-4">
                        <div class="xs muted font-bold">WISHLIST DIPILIH</div>
                        <div class="font-extrabold text-lg mt-1">{{ $wAktif->nama_barang }}</div>
                        <div class="small muted">{{ $wAktif->komunitasRelawan?->nama }} &middot; Target {{ $wAktif->target_jumlah }} {{ $wAktif->satuan }}</div>
                    </div>
                    <div class="rounded-2xl bg-s-100 p-4">
                        <div class="xs muted font-bold">DANA MASUK</div>
                        <div class="font-extrabold text-lg mt-1 text-teal-ink">{{ $rp($penelusuran['dana_masuk']) }}</div>
                        <div class="small muted">{{ count($penelusuran['donasi']) }} transaksi berhasil terbaru</div>
                    </div>
                    <div class="rounded-2xl bg-s-100 p-4">
                        <div class="xs muted font-bold">DANA DIBELANJAKAN</div>
                        <div class="font-extrabold text-lg mt-1 text-coral-dark">{{ $rp($penelusuran['dana_belanja']) }}</div>
                        <div class="small muted">{{ count($penelusuran['pembelian']) }} catatan realisasi pembelian</div>
                    </div>
                </div>

                <div class="grid gap-6 md:grid-cols-2">
                    <div>
                        <h3 class="text-base mb-3">1. Donatur Berhasil</h3>
                        <div class="tbl-wrap">
                            <table class="tbl">
                                <thead><tr><th>Donatur</th><th>Nominal</th><th>Waktu</th></tr></thead>
                                <tbody>
                                    @forelse ($penelusuran['donasi'] as $don)
                                        <tr>
                                            <td><b>{{ $don['nama'] }}</b></td>
                                            <td class="mono">{{ $rp($don['nominal']) }}</td>
                                            <td class="small muted">{{ $don['waktu'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="3" class="empty">Belum ada donasi berhasil pada wishlist ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <h3 class="text-base mb-3">2. Realisasi Pembelian &amp; Lokasi Penyaluran</h3>
                        @forelse ($penelusuran['pembelian'] as $beli)
                            <div class="rounded-2xl border border-s-200 p-4 mb-3">
                                <div class="row between">
                                    <b>{{ $beli['nama_barang'] }} ({{ $beli['jumlah'] }})</b>
                                    <span class="mono font-bold">{{ $rp($beli['total']) }}</span>
                                </div>
                                <div class="xs muted mt-1">{{ $beli['vendor'] }} &middot; Nota {{ $beli['nomor_invoice'] ?: '-' }} &middot; {{ $beli['tanggal'] }}</div>
                                <div class="mt-3 pt-3 border-t border-s-100">
                                    @forelse ($beli['distribusi'] as $dst)
                                        <div class="small mb-2">
                                            <b>&rarr; {{ $dst['lokasi'] }}</b> ({{ $dst['jumlah'] }} unit, {{ $dst['tanggal'] }}) oleh {{ $dst['komunitas'] }}
                                            @if ($dst['latitude'] !== null && $dst['longitude'] !== null)
                                                <span class="mono xs muted">({{ $dst['latitude'] }}, {{ $dst['longitude'] }})</span>
                                            @endif
                                            @if ($dst['dokumentasi_url'])
                                                &middot; <a href="{{ $dst['dokumentasi_url'] }}" target="_blank" rel="noopener" class="font-bold text-teal-ink underline">Lihat Bukti</a>
                                            @endif
                                        </div>
                                    @empty
                                        <div class="xs muted">Barang sudah dibeli, menunggu distribusi ke lokasi.</div>
                                    @endforelse
                                </div>
                            </div>
                        @empty
                            <div class="empty rounded-2xl bg-s-100">Belum ada realisasi pembelian pada wishlist ini.</div>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="empty">Belum ada wishlist donasi yang tersedia untuk ditelusuri.</div>
            @endif
        </div>

        {{-- Daftar Barang Tersalur per Titik Laporan (NFR-06 pagination + NFR-12 pembulatan koordinat) --}}
        <div class="card flat">
            <h2 class="text-xl mb-4">Daftar Barang Tersalur per Titik Laporan &amp; Posko</h2>
            <div class="tbl-wrap">
                <table class="tbl">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Barang &amp; Jumlah</th>
                            <th>Sumber Wishlist</th>
                            <th>Lokasi (Koordinat Dibulatkan)</th>
                            <th>Penyalur</th>
                            <th>Dokumentasi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($penyaluran as $row)
                            @php
                                $latRaw = $row->laporanBanjir?->latitude ?? $row->posko?->latitude;
                                $lngRaw = $row->laporanBanjir?->longitude ?? $row->posko?->longitude;
                                $doc = $row->dokumentasi->first();
                            @endphp
                            <tr>
                                <td class="small">{{ $row->tanggal?->locale('id')->isoFormat('D MMM YYYY') }}</td>
                                <td><b>{{ $row->item }}</b> ({{ $row->jumlah }})</td>
                                <td class="small muted">{{ $row->realisasiPembelian?->wishlistDonasi?->nama_barang ?? 'Logistik Posko' }}</td>
                                <td class="small">
                                    {{ $row->laporanBanjir?->wilayah?->nama_kelurahan ? 'Kel. '.$row->laporanBanjir->wilayah->nama_kelurahan : ($row->posko?->nama ?? '-') }}
                                    @if ($latRaw !== null && $lngRaw !== null)
                                        <div class="mono xs muted">{{ round((float) $latRaw, $presisi) }}, {{ round((float) $lngRaw, $presisi) }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ $row->komunitasRelawan?->nama ?? '-' }}</td>
                                <td>
                                    @if ($doc)
                                        <a href="{{ route('galeri.media', $doc) }}" target="_blank" rel="noopener" class="tag teal">Terverifikasi</a>
                                    @else
                                        <span class="tag">Proses</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="empty">Belum ada data penyaluran barang bantuan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                {{ $penyaluran->links() }}
            </div>
        </div>
    </section>
</div>
@endsection

@push('data')
    <script type="application/json" id="transparansi-chart-config">{!! json_encode($grafik, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
