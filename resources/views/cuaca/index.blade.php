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

                @php
                    $maritim = $maritim ?? ['tersedia' => false];
                    $maritimTersedia = (bool) ($maritim['tersedia'] ?? false);
                    $peringatanRob = $maritim['peringatan_rob'] ?? ['tersedia' => false];
                    $pekalonganRob = (bool) ($peringatanRob['pekalongan_terdampak'] ?? false);
                    $jatengRob = (bool) ($peringatanRob['jateng_terdampak'] ?? false);
                    $fmtDesimal = fn (?float $n, int $dec = 2): string => $n === null ? '-' : number_format($n, $dec, ',', '.');
                @endphp
                {{-- Data resmi BMKG Maritim (Pelabuhan XK018 & banjirrob_combine.json) tanpa nilai prediksi buatan (S4). --}}
                <div class="rob glass-d" style="animation:alirUp .7s .2s both" id="robnow">
                    <div class="rt">
                        <span>PASANG SURUT &amp; ROB &middot; BMKG MARITIM</span>
                        @if (! $maritimTersedia)
                            <span class="rk" style="background:rgba(248,250,252,.14);color:#CBD5E1">Informasi Eksternal</span>
                        @elseif ($pekalonganRob)
                            <span class="rk" style="background:rgba(255,106,61,.24);color:#FFD3C2">Peringatan Rob Pekalongan</span>
                        @elseif ($jatengRob)
                            <span class="rk" style="background:rgba(251,191,36,.2);color:#FDE68A">Pantauan Rob Jateng</span>
                        @else
                            <span class="rk" style="background:rgba(20,184,166,.2);color:#99F6E4">BMKG Maritim Resmi</span>
                        @endif
                    </div>

                    @if ($maritimTersedia)
                        @php
                            $pasangSaatIni = $maritim['saat_ini'] ?? null;
                            $hariPeakSingkat = ($maritim['hari_pasang_tertinggi'] ?? null)
                                ? (string) \Illuminate\Support\Str::of($maritim['hari_pasang_tertinggi'])->before(',')->take(3)
                                : '';
                        @endphp
                        <div class="pk">
                            <b>{{ $fmtDesimal($pasangSaatIni['pasang_m'] ?? ($maritim['pasang_tertinggi_m'] ?? null)) }} m</b>
                            <span>saat ini &middot; {{ $pasangSaatIni['jam_label'] ?? '-' }} WIB</span>
                        </div>

                        <div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:14px;padding:12px 0;border-top:1px solid rgba(248,250,252,.10);border-bottom:1px solid rgba(248,250,252,.10)">
                            <div>
                                <div style="font-size:11px;font-weight:800;letter-spacing:.06em;color:#94A3B8">PUNCAK 24 JAM</div>
                                <div style="font-size:14px;font-weight:800;color:#F8FAFC;margin-top:2px">
                                    {{ $fmtDesimal($maritim['pasang_tertinggi_m'] ?? null) }} m
                                    <span style="font-weight:600;color:#CBD5E1;font-size:12px">({{ $hariPeakSingkat !== '' ? $hariPeakSingkat.' ' : '' }}{{ $maritim['jam_pasang_tertinggi'] ?? '-' }})</span>
                                </div>
                            </div>
                            <div>
                                <div style="font-size:11px;font-weight:800;letter-spacing:.06em;color:#94A3B8">GELOMBANG</div>
                                <div style="font-size:14px;font-weight:800;color:#F8FAFC;margin-top:2px">
                                    {{ $fmtDesimal($maritim['gelombang_maks_m'] ?? null, 1) }} m
                                    <span style="font-weight:600;color:#CBD5E1;font-size:12px">({{ $maritim['kategori_gelombang'] ?: '-' }})</span>
                                </div>
                            </div>
                            <div>
                                <div style="font-size:11px;font-weight:800;letter-spacing:.06em;color:#94A3B8">ARUS MAKS</div>
                                <div style="font-size:14px;font-weight:800;color:#F8FAFC;margin-top:2px">
                                    {{ $fmtDesimal($maritim['arus_maks_ms'] ?? null) }} m/dt
                                    @if ($maritim['arus_arah'] ?? null)
                                        <span style="font-weight:600;color:#CBD5E1;font-size:12px">{{ $maritim['arus_arah'] }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="adv" style="margin-top:12px">
                            {{ $maritim['nama'] ?? 'Pelabuhan Perikanan Nusantara Pekalongan' }} &middot;
                            @if ($pekalonganRob)
                                Peringatan dini rob BMKG aktif untuk wilayah Pekalongan.
                            @elseif ($jatengRob)
                                Pekalongan tidak tercantum di peringatan dini rob BMKG.
                            @elseif ($peringatanRob['tersedia'] ?? false)
                                Tidak ada peringatan dini rob di Jateng saat ini.
                            @endif
                            @if ($maritim['cadangan'] ?? false)
                                <span>(Data tersimpan).</span>
                            @endif
                        </div>
                        <a href="#pasang">
                            Lihat grafik &amp; detail rob<i data-lucide="arrow-down"></i>
                        </a>
                    @else
                        <div class="pk">
                            <b style="font-size:28px;line-height:1.2">Data belum tersedia</b>
                        </div>
                        <div class="adv">
                            Data pasang surut dari BMKG Maritim sedang tidak dapat diakses dan belum ada cadangan lokal.
                            Pantau peringatan resmi banjir pesisir langsung di portal BMKG Maritim.
                        </div>
                        <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer">
                            Buka BMKG Maritim<i data-lucide="external-link"></i>
                        </a>
                    @endif
                </div>
            </div>
        </div>
        <div data-hero-water="#F5F7FA" data-h="130px" aria-hidden="true"></div>
    </header>

    <div class="cw-main">
        {{-- TODO(S3): Prakiraan cuaca darat BMKG (ADM4) tersedia dalam langkah 3 jam (tanpa interpolasi per jam). --}}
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
                    <span class="kicker">PASANG SURUT 24 JAM &middot; BMKG MARITIM</span>
                    <h2 class="h2x">Pasang Surut &amp; Peringatan Dini Rob</h2>
                </div>
                <div class="row wrapx" style="gap:10px">
                    @if ($maritim['diterbitkan_wib'] ?? null)
                        <span class="pill">Terbit BMKG: {{ $maritim['diterbitkan_wib'] }}</span>
                    @endif
                    <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-g btn-sm">
                        Portal BMKG Maritim<i data-lucide="external-link" style="width:15px"></i>
                    </a>
                </div>
            </div>

            @if ($maritimTersedia && ! empty($maritim['per_jam_24']))
                <div class="tc">
                    <div class="row between wrapx" style="gap:14px;align-items:flex-end;margin-bottom:16px">
                        <div>
                            <div class="xs" style="letter-spacing:.08em;color:rgba(248,250,252,.65);font-weight:800">
                                TINGGI PASANG PER JAM &middot; {{ strtoupper($maritim['nama'] ?? 'PPN PEKALONGAN') }}
                            </div>
                            <div id="tide-detail" class="big-t" style="margin-top:6px">
                                {{ $fmtDesimal($pasangSaatIni['pasang_m'] ?? ($maritim['pasang_tertinggi_m'] ?? null)) }} m
                            </div>
                            <div id="tide-meta" class="small" style="color:rgba(248,250,252,.78);margin-top:4px">
                                {{ $pasangSaatIni['hari_label'] ?? '' }}{{ isset($pasangSaatIni['jam_label']) ? ', '.$pasangSaatIni['jam_label'].' WIB' : '' }}
                            </div>
                        </div>
                        <div class="row wrapx" style="gap:8px">
                            <span class="pill" style="background:rgba(255,106,61,.18);color:#FFD3C2;border-color:rgba(255,106,61,.35)">
                                Puncak 24j: {{ $fmtDesimal($maritim['pasang_tertinggi_m'] ?? null) }} m ({{ ($maritim['hari_pasang_tertinggi'] ?? null) ? $maritim['hari_pasang_tertinggi'].' ' : '' }}{{ $maritim['jam_pasang_tertinggi'] ?? '-' }} WIB)
                            </span>
                            <span class="pill" style="background:rgba(248,250,252,.08);color:#CBD5E1;border-color:rgba(248,250,252,.16)">
                                Terendah 24j: {{ $fmtDesimal($maritim['pasang_terendah_m'] ?? null) }} m ({{ $maritim['jam_pasang_terendah'] ?? '-' }} WIB)
                            </span>
                        </div>
                    </div>

                    <svg id="tide" viewBox="0 0 840 240" aria-label="Grafik tinggi pasang surut 24 jam BMKG Maritim"></svg>

                    <div class="row wrapx" style="gap:14px;align-items:center;margin-top:12px">
                        <label for="tslide" class="xs" style="color:rgba(248,250,252,.75);font-weight:700;white-space:nowrap">
                            Geser jam (WIB):
                        </label>
                        <input
                            type="range"
                            class="cw"
                            id="tslide"
                            min="0"
                            max="{{ max(0, count($maritim['per_jam_24']) - 1) }}"
                            value="0"
                            style="flex:1"
                        >
                        <span id="tide-time-badge" class="xs" style="color:#FFD3C2;font-weight:800;min-width:84px;text-align:right">
                            {{ $maritim['per_jam_24'][0]['jam_label'] ?? '00.00' }} WIB
                        </span>
                    </div>

                    <div class="row wrapx" style="gap:12px 20px;margin-top:14px;padding-top:12px;border-top:1px solid rgba(248,250,252,.10);font-size:13px;color:#CBD5E1">
                        <span class="row" style="gap:8px">
                            <i style="width:18px;border-top:2px dashed #E5484D"></i>
                            Batas rob acuan 1,0 m MSL (air masuk permukiman rendah; peringatan resmi merujuk BMKG Maritim)
                        </span>
                        <span class="row" style="gap:8px">
                            <i style="width:18px;border-top:1px dashed rgba(248,250,252,.35)"></i>
                            Muka laut rata-rata (0,0 m MSL)
                        </span>
                        <span class="row" style="gap:6px">
                            <i style="width:10px;height:10px;border-radius:50%;background:#FF6A3D;display:inline-block"></i>
                            Puncak 24 jam ({{ $fmtDesimal($maritim['pasang_tertinggi_m'] ?? null) }} m)
                        </span>
                    </div>
                </div>

                <div class="duo" style="margin-top:20px">
                    <div class="d7">
                        <b style="font-size:16px">Ringkasan Pasang Surut 4 Hari (PPN Pekalongan)</b>
                        <p class="xs muted" style="margin-top:4px">Hari ke-1 resolusi per jam, hari ke-2 s.d. ke-4 langkah 3 jam dari BMKG Maritim.</p>
                        @foreach ($maritim['harian'] ?? [] as $hari)
                            <div class="dy" style="grid-template-columns:minmax(108px,140px) 1fr auto">
                                <b>{{ $hari['hari_label'] }}</b>
                                <span class="small muted">
                                    Gelombang maks {{ $fmtDesimal($hari['gelombang_maks_m'] ?? null, 1) }} m &middot; Puncak {{ $hari['jam_pasang_tertinggi'] ?? '-' }} WIB
                                </span>
                                <b>{{ $fmtDesimal($hari['pasang_terendah_m'] ?? null) }} &ndash; {{ $fmtDesimal($hari['pasang_tertinggi_m'] ?? null) }} m</b>
                            </div>
                        @endforeach
                    </div>

                    <div class="d7" id="peringatan-rob-card">
                        <div class="row between wrapx" style="gap:8px;align-items:center">
                            <b style="font-size:16px">{{ $peringatanRob['judul'] ?? 'Peringatan Dini Banjir Pesisir (Rob)' }}</b>
                            @if ($pekalonganRob)
                                <span class="pill" style="background:rgba(255,106,61,.15);color:var(--coral-dark)">Pekalongan Tercantum</span>
                            @elseif ($jatengRob)
                                <span class="pill" style="background:rgba(245,158,11,.15);color:#92400E">Jateng Aktif (Non-Pekalongan)</span>
                            @else
                                <span class="pill" style="background:rgba(20,184,166,.12);color:var(--teal-ink)">Pekalongan Tidak Tercantum</span>
                            @endif
                        </div>

                        @if ($peringatanRob['tersedia'] ?? false)
                            <p class="xs muted" style="margin-top:8px">
                                Masa berlaku BMKG: <strong>{{ $peringatanRob['berlaku_mulai'] ?? '-' }}</strong> s.d. <strong>{{ $peringatanRob['berlaku_sampai'] ?? '-' }}</strong>
                            </p>
                            @if ($peringatanRob['ringkasan_kondisi'] ?? null)
                                <p class="small" style="margin-top:10px">{{ $peringatanRob['ringkasan_kondisi'] }}</p>
                            @endif
                            @if ($pekalonganRob)
                                <div class="small" style="margin-top:12px">
                                    <strong>Wilayah Pekalongan tercantum:</strong>
                                    {{ collect($peringatanRob['daftar_pekalongan'] ?? [])->pluck('label')->implode(', ') }}
                                </div>
                            @elseif ($jatengRob)
                                <div class="small muted" style="margin-top:12px">
                                    <strong>Pekalongan tidak tercantum</strong> pada periode ini. Wilayah Jawa Tengah yang tercantum di BMKG:
                                    {{ collect($peringatanRob['daftar_jateng'] ?? [])->take(8)->pluck('label')->implode(', ') }}@if (count($peringatanRob['daftar_jateng'] ?? []) > 8), dan lainnya @endif.
                                </div>
                            @else
                                <p class="small muted" style="margin-top:12px">
                                    Tidak ada wilayah pesisir Pekalongan maupun Jawa Tengah yang tercantum dalam peringatan dini rob BMKG berlaku saat ini.
                                </p>
                            @endif
                        @else
                            <p class="small muted" style="margin-top:10px">
                                Feed peringatan dini banjir pesisir BMKG sedang tidak tersedia saat ini. Rujuk portal resmi BMKG Maritim untuk pembaruan terbaru.
                            </p>
                        @endif
                    </div>
                </div>
            @else
                <div class="card flat">
                    <p class="small muted">
                        Data pasang surut maritim belum tersedia saat ini. Silakan rujuk kanal resmi
                        <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="color:var(--coral-dark);font-weight:700;text-decoration:underline">BMKG Maritim</a>
                        untuk informasi tinggi gelombang dan potensi banjir pesisir (rob) terkini.
                    </p>
                </div>
            @endif

            <p class="xs muted row" style="gap:8px;margin-top:20px">
                <i data-lucide="info" style="width:14px"></i>
                <span>
                    Sumber data: <a href="{{ $sumberBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;font-weight:700">BMKG Prakiraan Cuaca (ADM4)</a>
                    &amp; <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;font-weight:700">BMKG Maritim (PPN Pekalongan &amp; Peringatan Dini Banjir Pesisir)</a>.
                    Ditampilkan apa adanya (horizon prakiraan maritim 4 hari; kalender rob 30 hari &amp; prakiraan musim 3 bulan tidak ditampilkan karena belum tersedia pada API resmi BMKG).
                </span>
            </p>
        </section>
    </div>
</div>
@endsection

@push('data')
    <script type="application/json" id="cuaca-config">{!! json_encode(['wilayah' => $wilayahCuaca, 'maritim_url' => $maritimBmkgUrl, 'maritim' => $maritim], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
