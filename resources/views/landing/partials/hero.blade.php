{{-- HERO Beranda (F-02 Pelaporan Banjir + F-09 Cuaca BMKG, Feed Laporan Terverifikasi & Counter Statistik) --}}
@php
    $kelurahan = $kelurahan ?? collect();
    $daftarKel = $kelurahan->isNotEmpty() ? $kelurahan->join(', ', ' dan ') : 'wilayah cakupan ALIR';
    $cuacaTerkini = $cuacaUtama['terkini'] ?? null;
    $statistik = $statistik ?? [
        'titik_aktif' => 0,
        'jiwa_terdampak' => 0,
        'komunitas_siaga' => 0,
        'relawan_bertugas' => 0,
        'dana_dialokasikan' => 0,
    ];
    $feedLaporan = $feedLaporan ?? [];
    // TODO(S4): Pita ticker hanya menampilkan info wilayah/pelaporan dan data BMKG resmi tanpa peringatan dini buatan ALIR.
    $ticker = array_filter([
        $cuacaTerkini ? "BMKG {$cuacaUtama['nama']}: {$cuacaTerkini['suhu_c']}°C, {$cuacaTerkini['kondisi']}" : null,
        'Cakupan: Kel. '.$daftarKel,
        'Lapor banjir tanpa login, cukup 3 langkah & terima kode ALR-XXXXXX',
        'Darurat jiwa? Hubungi 112',
    ]);
    $statusWarna = [
        'terverifikasi' => '#E5484D',
        'ditugaskan' => '#F5A524',
        'ditangani' => '#569CEB',
        'selesai' => '#14B8A6',
    ];
    $danaJuta = round(($statistik['dana_dialokasikan'] ?? 0) / 1000000, 1);
@endphp
<header id="top" class="ld-hero relative overflow-hidden text-paper">
    <canvas id="radar" class="pointer-events-none absolute inset-0 size-full" aria-hidden="true"></canvas>

    <div class="relative z-[2] mx-auto max-w-[1240px] px-(--gutter) pt-[118px]">
        <div class="flex max-w-[760px] animate-[alirUp_.6s_both] items-center gap-3 overflow-hidden rounded-full border border-coral/30 bg-coral/12 p-1.5">
            <span class="flex flex-none items-center gap-2 rounded-full bg-coral px-3 py-1.5 text-[11px] font-extrabold tracking-[.1em] text-navy">
                <i class="live-dot size-[7px] rounded-full bg-navy"></i>INFO ALIR
            </span>
            <div class="flex-1 overflow-hidden" aria-label="Info terkini">
                <div class="ld-ticker flex w-max gap-12 text-[13px] font-semibold whitespace-nowrap text-[#FFD3C2]">
                    @foreach (array_merge($ticker, $ticker) as $t)
                        <span @if ($loop->index >= count($ticker)) aria-hidden="true" @endif>{{ $t }}</span>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="mt-11 grid grid-cols-[repeat(auto-fit,minmax(min(100%,440px),1fr))] items-start gap-12">
            <div class="animate-[alirUp_.7s_.1s_both]">
                <h1 class="text-[clamp(52px,8vw,112px)] leading-[.9] font-extrabold tracking-[-.05em]">Air naik.<br><span class="text-coral">Bantuan bergerak.</span></h1>
                <p class="mt-6 mb-8 max-w-[540px] text-[clamp(16px,1.5vw,20px)] leading-[1.55] text-s-300">
                    Laporan warga, relawan, dan donasi transparan dalam satu peta terverifikasi untuk Kelurahan {{ $daftarKel }}, Kota Pekalongan.
                </p>
                <div class="flex flex-wrap gap-2.5">
                    <button type="button" class="ld-pill ld-pill--coral" data-open-lapor dusk="hero-lapor">Lapor Banjir<i data-lucide="arrow-right" class="arr"></i></button>
                    <a href="{{ route('donasi') }}" class="ld-pill ld-pill--line">Berdonasi<i data-lucide="hand-heart" class="arr"></i></a>
                    <a href="{{ route('lacak.index') }}" data-open-lacak class="ld-pill ld-pill--line" dusk="hero-lacak"><i data-lucide="search"></i>Lacak</a>
                </div>
                <p class="mt-5 flex items-center gap-2 text-[13px] font-semibold text-s-400">
                    <i data-lucide="shield-check" class="text-teal"></i>Tanpa login &middot; terhubung ke tim relawan &middot; kabar via WhatsApp
                </p>
                <noscript><p class="mt-4 rounded-2xl bg-coral/15 p-3 text-sm text-[#FFD3C2]">Form laporan membutuhkan JavaScript. Aktifkan JavaScript atau hubungi 112 bila darurat.</p></noscript>
            </div>

            {{-- Kartu kanan hero: ringkasan cuaca BMKG + laporan terverifikasi terbaru --}}
            <div class="ld-glass mt-[clamp(0px,2vw,24px)] animate-[alirUp_.7s_.2s_both] overflow-hidden">
                <a class="wx" href="{{ route('cuaca') }}">
                    <i data-lucide="{{ $cuacaTerkini['ikon'] ?? 'cloud-rain' }}" class="bob"></i>
                    <span class="grow">
                        <small>CUACA &middot; BMKG ({{ strtoupper($cuacaUtama['nama'] ?? 'PEKALONGAN') }})</small>
                        <b>{{ $cuacaTerkini && $cuacaTerkini['suhu_c'] !== null ? $cuacaTerkini['suhu_c'].'°' : '--°' }}
                            <em>{{ $cuacaTerkini['kondisi'] ?? 'Data cuaca belum tersedia' }}</em>
                        </b>
                    </span>
                    <span style="text-align:right">
                        @if (($maritim['tersedia'] ?? false) && (($maritim['saat_ini']['pasang_m'] ?? $maritim['pasang_tertinggi_m'] ?? null) !== null))
                            @php $pasangSaatIni = $maritim['saat_ini'] ?? null; @endphp
                            <small>Pasang surut ({{ $pasangSaatIni['jam_label'] ?? ($maritim['jam_pasang_tertinggi'] ?? '-') }} WIB)</small>
                            <strong>{{ number_format((float) ($pasangSaatIni['pasang_m'] ?? $maritim['pasang_tertinggi_m']), 2, ',', '.') }} m &middot; Puncak {{ number_format((float) $maritim['pasang_tertinggi_m'], 2, ',', '.') }} m</strong>
                        @else
                            <small>Pasang surut &middot; BMKG Maritim</small>
                            <strong>Belum tersedia</strong>
                        @endif
                    </span>
                </a>

                <div class="feed-h">LAPORAN TERVERIFIKASI TERBARU</div>
                <div id="feed" class="pb-2">
                    @forelse ($feedLaporan as $item)
                        <a href="#peta" class="ld-fi">
                            <i class="d size-3 rounded-full" style="background:{{ $statusWarna[$item['status']] ?? '#E5484D' }};box-shadow:0 0 0 4px rgba(255,106,61,.15)"></i>
                            <span>
                                <b class="block text-[15px]">Kel. {{ $item['kelurahan'] }}</b>
                                <span class="text-xs text-s-400">{{ $item['status_label'] }} &middot; {{ ucfirst($item['severity']) }} &middot; {{ $item['waktu_relatif'] }}</span>
                            </span>
                            <span class="text-xl font-extrabold">{{ $item['jumlah_warga'] }}<small class="ml-0.5 text-[11px] font-semibold"> jiwa</small></span>
                        </a>
                    @empty
                        <div class="px-[22px] py-5 text-sm text-s-400">
                            Belum ada laporan banjir terverifikasi saat ini. Gunakan tombol <b>Lapor Banjir</b> bila melihat genangan.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Counter statistik otomatis dari data database --}}
        <div class="counters" id="counters">
            <div>
                <b data-count="{{ $statistik['titik_aktif'] }}">0</b>
                <div class="l">Titik banjir aktif</div>
                <div class="m"><i></i>diverifikasi Tim ALIR</div>
            </div>
            <div>
                <b data-count="{{ $statistik['jiwa_terdampak'] }}">0</b>
                <div class="l">Jiwa terdampak</div>
                <div class="m"><i></i>laporan terverifikasi</div>
            </div>
            <div>
                <b data-count="{{ $statistik['relawan_bertugas'] }}">0</b>
                <div class="l">Personel relawan</div>
                <div class="m"><i></i>{{ $statistik['komunitas_siaga'] }} komunitas aktif</div>
            </div>
            <div>
                <b data-count="{{ $danaJuta }}" data-dec="1" data-pre="Rp" data-suf=" jt">0</b>
                <div class="l">Dana dibelanjakan</div>
                <div class="m"><i></i>realisasi kebutuhan posko</div>
            </div>
        </div>
    </div>

    {{-- air naik 2,8 dtk sampai 190px (mountHeroWater) --}}
    <div data-hero-water="#F5F7FA" data-h="190px" aria-hidden="true"></div>
</header>
