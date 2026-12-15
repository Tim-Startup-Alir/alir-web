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

                    @if ($maritimTersedia && ! empty($maritim['per_jam_24']))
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
                            @elseif ($peringatanRob['aktif'] ?? false)
                                Tidak ada peringatan dini rob di Jateng saat ini.
                            @elseif ($peringatanRob['tersedia'] ?? false)
                                Prakiraan peringatan rob berlaku mulai {{ $peringatanRob['berlaku_mulai'] }}.
                            @else
                                Informasi peringatan rob terkini belum tersedia.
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
                            <b style="font-size:28px;line-height:1.2">{{ ($maritim['kedaluwarsa'] ?? false) ? 'Data perlu diperbarui' : 'Data belum tersedia' }}</b>
                        </div>
                        <div class="adv">
                            Prakiraan pasang surut terkini belum tersedia.
                            @if ($maritim['diambil_label'] ?? null)
                                Data terakhir diambil {{ $maritim['diambil_label'] }}.
                            @endif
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

            @if ($maritim['cadangan'] ?? false)
                <p class="small muted" role="status" dusk="maritim-status">
                    Pembaruan BMKG Maritim belum berhasil.
                    @if ($maritim['kedaluwarsa'] ?? false)
                        Data tersimpan sudah kedaluwarsa dan tidak digunakan sebagai prakiraan terkini.
                    @else
                        Menampilkan data tersimpan yang masih berlaku.
                    @endif
                    @if ($maritim['diambil_label'] ?? null)
                        Terakhir diambil: {{ $maritim['diambil_label'] }}.
                    @endif
                </p>
            @elseif ($maritim['kedaluwarsa'] ?? false)
                <p class="small muted" role="status" dusk="maritim-status">
                    Prakiraan yang diterima dari BMKG sudah kedaluwarsa. Menunggu data terbaru.
                </p>
            @endif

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

            @else
                <div class="card flat">
                    <p class="small muted">Prakiraan pasang surut per jam terkini belum tersedia. Silakan rujuk portal BMKG Maritim.</p>
                </div>
            @endif

                @php
                    $daftarHarian = $maritim['harian'] ?? [];
                    $harianByTanggal = collect($daftarHarian)->keyBy('tanggal');
                    $hariPertama = $daftarHarian[0] ?? null;
                    $tanggalTerpilihAwal = $hariPertama['tanggal'] ?? null;
                    $robStatusPertama = $hariPertama['rob_status'] ?? 'aman';
                    $kalenderBulan = $maritim['kalender_bulan'] ?? [
                        'label_bulan' => now('Asia/Jakarta')->translatedFormat('F Y'),
                        'offset_awal' => now('Asia/Jakarta')->startOfMonth()->dayOfWeekIso - 1,
                        'hari' => [],
                    ];
                    $hariLuarBulan = collect($daftarHarian)->filter(
                        fn ($h) => ! collect($kalenderBulan['hari'] ?? [])->contains('tanggal', $h['tanggal'] ?? '')
                    )->values();
                @endphp
                <div id="kalender-4hari" style="margin-top:32px">
                    <div class="sec-top" style="margin-bottom:18px">
                        <div>
                            <span class="kicker">KALENDER PASANG SURUT &middot; BMKG MARITIM</span>
                            <h3 class="h2x" style="font-size:26px;margin-top:4px">Kalender {{ $kalenderBulan['label_bulan'] ?? '' }}</h3>
                        </div>
                        <span class="pill">{{ count($daftarHarian) ? 'Data tersedia: '.$daftarHarian[0]['hari_label'].' s.d. '.$daftarHarian[count($daftarHarian) - 1]['hari_label'] : 'Menunggu prakiraan terbaru BMKG' }}</span>
                    </div>

                    <div class="cal-w">
                        <div class="calc">
                            <div class="calh">
                                <span>Sen</span><span>Sel</span><span>Rab</span><span>Kam</span><span>Jum</span><span>Sab</span><span>Min</span>
                            </div>
                            <div class="cal" id="rob-cal-bulan" role="grid" aria-label="Kalender bulanan pasang surut BMKG Maritim">
                                @for ($pad = 0; $pad < ($kalenderBulan['offset_awal'] ?? 0); $pad++)
                                    <div class="cd none" aria-hidden="true"></div>
                                @endfor

                                @foreach ($kalenderBulan['hari'] ?? [] as $hb)
                                    @php
                                        $tgl = $hb['tanggal'];
                                        $dataHari = $harianByTanggal->get($tgl);
                                        $adaData = is_array($dataHari);
                                        $robSt = $dataHari['rob_status'] ?? 'aman';
                                        $isSel = $tgl === $tanggalTerpilihAwal;
                                    @endphp
                                    <button
                                        type="button"
                                        class="cd {{ $adaData ? 'has-data s-'.$robSt : 'no-data' }} {{ ($hb['is_hari_ini'] ?? false) ? 'today' : '' }} {{ $isSel ? 'sel' : '' }}"
                                        data-tgl="{{ $tgl }}"
                                        dusk="rob-tgl-{{ $hb['hari_angka'] }}"
                                        aria-selected="{{ $isSel ? 'true' : 'false' }}"
                                        title="{{ $hb['tanggal_panjang'] ?? $tgl }}"
                                    >
                                        <b>{{ $hb['hari_angka'] }}</b>
                                        @if ($adaData)
                                            <small>{{ $fmtDesimal($dataHari['pasang_tertinggi_m'] ?? null) }}m</small>
                                        @endif
                                    </button>
                                @endforeach
                            </div>

                            @if ($hariLuarBulan->isNotEmpty())
                                <div class="row wrapx xs" style="gap:8px;margin-top:12px;align-items:center">
                                    <span class="muted" style="font-weight:700">Awal bulan berikutnya (masih dalam 4 hari BMKG):</span>
                                    @foreach ($hariLuarBulan as $hlb)
                                        <button type="button" class="pill cd-extra" data-tgl="{{ $hlb['tanggal'] }}" style="cursor:pointer;background:#E0F2FE;border-color:#7DD3FC;color:var(--navy)">
                                            {{ $hlb['hari_label'] }} ({{ $fmtDesimal($hlb['pasang_tertinggi_m'] ?? null) }} m)
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div class="row wrapx xs" style="gap:12px 16px;margin-top:16px;font-weight:700;color:var(--s-600)">
                                <span class="row" style="gap:6px"><i class="cal-sw" style="background:#E0F2FE;border:1px solid #7DD3FC"></i>Data BMKG tersedia</span>
                                <span class="row" style="gap:6px"><i class="cal-sw" style="background:#FEF3C7;border:1px solid #F59E0B"></i>Pantauan Rob Jateng</span>
                                <span class="row" style="gap:6px"><i class="cal-sw" style="background:#FFD3C2;border:1px solid #FF6A3D"></i>Peringatan Rob Pekalongan</span>
                                <span class="row" style="gap:6px"><i class="cal-sw" style="background:#F8FAFC;border:1.5px dashed #CBD5E1"></i>Data belum tersedia / lampau</span>
                            </div>

                            <div id="peringatan-rob-card" style="margin-top:14px;padding-top:12px;border-top:1px solid var(--s-100)">
                                <div class="row between wrapx" style="gap:8px;align-items:center">
                                    <b style="font-size:13.5px">{{ $peringatanRob['judul'] ?? 'Peringatan Dini Banjir Pesisir (Rob)' }}</b>
                                    @if ($peringatanRob['tersedia'] ?? false)
                                        <span class="xs muted">Berlaku: <strong>{{ $peringatanRob['berlaku_mulai'] ?? '-' }}</strong> s.d. <strong>{{ $peringatanRob['berlaku_sampai'] ?? '-' }}</strong></span>
                                    @elseif ($peringatanRob['kedaluwarsa'] ?? false)
                                        <span class="xs muted">Peringatan tersimpan sudah berakhir pada {{ $peringatanRob['berlaku_sampai'] }}. Menunggu pembaruan.</span>
                                    @else
                                        <span class="xs muted">Informasi peringatan rob belum tersedia.</span>
                                    @endif
                                </div>
                                <p class="xs muted" style="margin-top:4px">
                                    Klik tanggal pada kalender untuk melihat data yang tersedia. Prakiraan mencakup hingga 4 hari dari penerbitan BMKG; ketersediaannya mengikuti pembaruan yang berhasil diterima.
                                </p>
                            </div>
                        </div>

                        <div class="pick s-{{ $robStatusPertama }}" id="rob-day-pick" dusk="rob-day-pick">
                            @if ($hariPertama)
                                <div class="d">{{ strtoupper($hariPertama['hari_label'] ?? '-') }} &middot; {{ strtoupper($hariPertama['resolusi_label'] ?? 'BMKG MARITIM') }}</div>
                                <div class="p">{{ $fmtDesimal($hariPertama['pasang_tertinggi_m'] ?? null) }} m</div>
                                <div class="small" style="margin-top:4px;opacity:.85">
                                    pasang tertinggi &middot; pukul {{ $hariPertama['jam_pasang_tertinggi'] ?? '-' }} WIB
                                </div>
                                <div class="ch">
                                    <span>{{ $hariPertama['rob_label'] ?? ($pekalonganRob ? 'Peringatan Rob Pekalongan' : ($jatengRob ? 'Pantauan Rob Jateng' : 'Pekalongan Tidak Tercantum')) }}</span>
                                </div>
                                <div class="small" style="margin-top:14px;line-height:1.6">
                                    <div>Surut terendah: <strong>{{ $fmtDesimal($hariPertama['pasang_terendah_m'] ?? null) }} m</strong> ({{ $hariPertama['jam_pasang_terendah'] ?? '-' }} WIB)</div>
                                    <div>Gelombang maks: <strong>{{ $fmtDesimal($hariPertama['gelombang_maks_m'] ?? null, 1) }} m</strong> ({{ $hariPertama['kategori_gelombang'] ?: '-' }})</div>
                                    <div>Arus maks: <strong>{{ $fmtDesimal($hariPertama['arus_maks_ms'] ?? null) }} m/dt</strong>@if ($hariPertama['arus_arah'] ?? null) ke {{ $hariPertama['arus_arah'] }}@endif</div>
                                </div>
                                <p class="xs muted" style="margin-top:12px;line-height:1.55">
                                    @if (! empty($hariPertama['rob_pekalongan_area']))
                                        Tercantum di BMKG pada tanggal ini: {{ implode(', ', $hariPertama['rob_pekalongan_area']) }}.
                                    @elseif (! empty($hariPertama['rob_jateng_area']))
                                        Pekalongan tidak tercantum pada tanggal ini. Wilayah Jateng tercantum: {{ implode(', ', array_slice($hariPertama['rob_jateng_area'], 0, 5)) }}.
                                    @elseif (($hariPertama['rob_status'] ?? '') === 'tidak_tersedia')
                                        Informasi peringatan rob untuk tanggal ini belum tersedia.
                                    @else
                                        Tidak ada wilayah pesisir Jawa Tengah tercantum dalam peringatan dini rob BMKG pada tanggal ini.
                                    @endif
                                </p>
                            @else
                                <div class="p" style="font-size:28px">Data belum tersedia</div>
                                <p class="small muted">Menunggu prakiraan terbaru dari BMKG Maritim.</p>
                            @endif
                        </div>
                    </div>
                </div>

            <p class="xs muted row" style="gap:8px;margin-top:20px">
                <i data-lucide="info" style="width:14px"></i>
                <span>
                    Sumber data: <a href="{{ $sumberBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;font-weight:700">BMKG Prakiraan Cuaca (ADM4)</a>
                    &amp; <a href="{{ $maritimBmkgUrl }}" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;font-weight:700">BMKG Maritim (PPN Pekalongan &amp; Peringatan Dini Banjir Pesisir)</a>.
                    Ditampilkan apa adanya tanpa prediksi buatan ALIR: prakiraan cuaca tersedia 3 hari (langkah 3 jam), sedangkan pasang surut maritim tersedia hingga 4 hari ke depan (kalender bulanan hanya terisi pada jendela 4 hari tersebut, dan prakiraan musim 3 bulan belum ditampilkan karena tidak tersedia melalui API publik resmi BMKG).
                </span>
            </p>
        </section>
    </div>
</div>
@endsection

@push('data')
    <script type="application/json" id="cuaca-config">{!! json_encode(['wilayah' => $wilayahCuaca, 'maritim_url' => $maritimBmkgUrl, 'maritim' => $maritim], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
