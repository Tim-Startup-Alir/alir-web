@extends('layouts.public')

@section('title', 'Cuaca & Rob - ALIR')
@section('description', 'Prakiraan cuaca resmi BMKG per 3 jam untuk wilayah cakupan ALIR Kota Pekalongan.')

@push('head')
    @vite('resources/js/publik/cuaca.js')
@endpush

@php
    $pertama = $wilayahCuaca[0] ?? null;
    $terkini = $pertama['terkini'] ?? null;
@endphp

@section('content')
<div class="pg-cuaca">
    <header class="cw-hero">
        <canvas id="rain" class="cw-rain" aria-hidden="true"></canvas>
        <div class="cw-in">
            {{-- TODO(S2): Pilihan wilayah mengikuti kelurahan aktif di tabel wilayah (kode_adm4 BMKG). --}}
            <div class="locs" id="locs" style="animation:alirUp .6s both">
                @foreach ($wilayahCuaca as $i => $w)
                    <button type="button" class="loc {{ $i === 0 ? 'on' : '' }}" data-i="{{ $i }}" dusk="cuaca-loc-{{ $w['wilayah_id'] }}">
                        <i data-lucide="map-pin"></i>Kel. {{ $w['nama'] }}
                    </button>
                @endforeach
            </div>

            <div class="cw-grid">
                <div style="animation:alirUp .7s .1s both">
                    <div class="upd">
                        <i></i>
                        <span>
                            BMKG &middot; diperbarui <span id="upd">{{ $pertama['diperbarui_label'] ?? 'Belum tersedia' }}</span>
                            <span id="upd-badge">
                                @if ($pertama && $pertama['cadangan'] && $pertama['tersedia'])
                                    &middot; data terakhir tersimpan
                                @endif
                            </span>
                        </span>
                    </div>
                    <div class="tmp">
                        <span class="deg"><span id="temp">{{ $terkini && $terkini['suhu_c'] !== null ? $terkini['suhu_c'].'°' : '--°' }}</span></span>
                        <span id="hero-icon-wrap">
                            <i data-lucide="{{ $terkini['ikon'] ?? 'cloud' }}" class="bob big-ic"></i>
                        </span>
                    </div>
                    <div class="cond" id="cond">{{ $terkini['kondisi'] ?? 'Data cuaca BMKG belum tersedia' }}</div>
                    <div class="hl" id="hl">
                        @if ($terkini)
                            Kelembapan {{ $terkini['kelembaban'] ?? '-' }}% &middot; Angin {{ $terkini['kecepatan_angin_kmh'] ?? '-' }} km/j &middot; Hujan {{ $terkini['curah_hujan_mm'] ?? 0 }} mm
                        @else
                            Menunggu pembaruan data prakiraan dari API terbuka BMKG.
                        @endif
                    </div>
                </div>

                {{-- TODO(S1, S4): Sumber API terbuka pasang surut maritim belum disepakati; tidak menampilkan prediksi atau nilai rob buatan. --}}
                <div class="rob glass-d" style="animation:alirUp .7s .2s both" id="robnow">
                    <div class="rt">
                        <span>PASANG SURUT &amp; ROB &middot; BMKG MARITIM</span>
                        <span class="rk" style="background:rgba(248,250,252,.14);color:#CBD5E1">Informasi Eksternal</span>
                    </div>
                    <div class="pk">
                        <b style="font-size:28px;line-height:1.2">Data belum tersedia</b>
                    </div>
                    <div class="adv">
                        Data tinggi dan jam pasang tertinggi dari API terbuka belum tersedia di portal ini. ALIR tidak menghitung prediksi atau status siaga secara mandiri.
                        Pantau peringatan resmi banjir pesisir langsung di BMKG Maritim.
                    </div>
                    <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer">
                        Buka BMKG Maritim<i data-lucide="external-link"></i>
                    </a>
                </div>
            </div>
        </div>
        <div data-hero-water="#F5F7FA" data-h="130px" aria-hidden="true"></div>
    </header>

    <div class="cw-main">
        {{-- TODO(S3): Prakiraan BMKG tersedia dalam langkah 3 jam (tanpa interpolasi per jam). --}}
        <section class="hour-c" aria-labelledby="prakiraan-3jam-judul">
            <div class="row between wrapx" style="padding:0 16px 14px;gap:8px">
                <b id="prakiraan-3jam-judul">Prakiraan per 3 jam</b>
                <span class="small muted">24 jam ke depan &middot; langkah 3 jam dari BMKG</span>
            </div>
            <div class="hourly" id="hourly"></div>
        </section>

        <section class="duo" data-reveal>
            <div class="d7">
                <b style="font-size:16px">Prakiraan 3 hari (BMKG)</b>
                <div id="daily"></div>
            </div>
            <div class="tiles" id="tiles"></div>
        </section>

        <section id="pasang" style="margin-top:80px" data-reveal>
            <div class="sec-top">
                <div>
                    <span class="kicker">PASANG SURUT &middot; BMKG MARITIM</span>
                    <h2 class="h2x">Informasi Pasang Surut Pesisir</h2>
                </div>
            </div>
            <div class="card flat">
                <p class="small muted">
                    Data pasang surut maritim belum tersedia secara otomatis di sistem saat ini. Silakan rujuk kanal resmi
                    <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="color:var(--coral-dark);font-weight:700;text-decoration:underline">BMKG Maritim</a>
                    untuk informasi tinggi gelombang dan potensi banjir pesisir (rob) terkini.
                </p>
            </div>
            <p class="xs muted row" style="gap:8px;margin-top:20px">
                <i data-lucide="info" style="width:14px"></i>
                <span>
                    Sumber data prakiraan cuaca: <a href="{{ $sumberBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;font-weight:700">Badan Meteorologi, Klimatologi, dan Geofisika (BMKG)</a>.
                    Ditampilkan apa adanya tanpa prediksi atau peringatan dini buatan ALIR.
                </span>
            </p>
        </section>
    </div>
</div>
@endsection

@push('data')
    <script type="application/json" id="cuaca-config">{!! json_encode(['wilayah' => $wilayahCuaca, 'maritim_url' => $maritimBmkgUrl], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
