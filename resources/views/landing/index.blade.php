@extends('layouts.public')

@section('title', 'ALIR - Air naik, bantuan bergerak')

@push('head')
    @vite(['resources/js/landing/peta-publik.js', 'resources/js/landing/transparansi-chart.js'])
@endpush

@php
    $rp = fn ($n) => 'Rp'.number_format((int) $n, 0, ',', '.');
    $kelurahan = $kelurahan ?? collect();
    $alur = [
        ['inbox', 'Menunggu Verifikasi', 'Laporan tersimpan dan Anda menerima kode ALR-XXXXXX.', 'bg-amber-tint text-amber-ink'],
        ['shield-check', 'Terverifikasi', 'Tim Startup ALIR memeriksa lokasi, foto, dan laporan sekitar.', 'bg-water-tint text-water-deep'],
        ['users', 'Ditugaskan', 'Komunitas relawan terdekat diminta menangani lokasi.', 'bg-coral-tint text-coral-dark'],
        ['circle-check', 'Selesai', 'Penanganan selesai, kabar dikirim lewat WhatsApp.', 'bg-teal-tint text-teal-ink'],
    ];
    $labelUrgensi = ['kritis' => ['Kritis', 'red', 'var(--red-ink)'], 'mendesak' => ['Mendesak', 'amber', 'var(--coral-dark)'], 'normal' => ['Normal', 'teal', 'var(--teal-ink)']];
@endphp

@section('content')
<div class="pg-landing">
    @include('landing.partials.hero', [
        'kelurahan' => $kelurahan,
        'cuacaUtama' => $cuacaUtama ?? null,
        'maritim' => $maritim ?? null,
        'statistik' => $statistik ?? [],
        'feedLaporan' => $feedLaporan ?? [],
    ])

    {{-- PBI-9.1 & PBI-9.2: PETA PUBLIK TITIK BANJIR & POSKO RELAWAN --}}
    <section id="peta" class="sec-w">
        <div class="sec-top">
            <div>
                <span class="kicker">PETA BANJIR &middot; LANGSUNG</span>
                <h2 class="h2x" style="max-width:760px">Titik banjir &amp; cakupan relawan.</h2>
            </div>
            <div class="row wrapx" style="gap:8px">
                <button type="button" class="tgl on" id="tg-posko" dusk="toggle-posko"><i data-lucide="tent"></i>Posko relawan</button>
                <button type="button" class="tgl on" id="tg-zone" dusk="toggle-zona"><i data-lucide="radius"></i>Zona cakupan</button>
            </div>
        </div>

        <div class="mapbox">
            <div id="map" class="mapcv" aria-label="Peta sebaran titik banjir terverifikasi dan posko komunitas"></div>
            <aside class="mpanel" aria-label="Filter dan daftar titik banjir terverifikasi">
                <div class="mtabs" id="mtabs"></div>
                <div class="mlist" id="mlist"></div>
                <button type="button" class="mnew" id="mnew">Laporkan titik baru<i data-lucide="plus"></i></button>
            </aside>
            <div class="mfocus" id="mfocus" hidden></div>
        </div>
    </section>

    {{-- PBI-9.3: WISHLIST DONASI --}}
    <section id="wishlist" class="sec-w" data-reveal>
        <div class="sec-top">
            <div>
                <span class="kicker">WISHLIST DONASI</span>
                <h2 class="h2x">Paling dibutuhkan hari ini.</h2>
            </div>
            <a class="ld-btn-dark" href="{{ route('donasi') }}">Lihat semua kebutuhan<i data-lucide="arrow-right" class="arr"></i></a>
        </div>

        @if (($wishlistPrioritas ?? collect())->isNotEmpty())
            <div class="grid-auto" id="wish">
                @foreach ($wishlistPrioritas as $w)
                    @php
                        [$urgLabel, $urgTag, $urgCol] = $labelUrgensi[$w['urgensi']] ?? ['Normal', 'teal', 'var(--teal-ink)'];
                    @endphp
                    <article class="w-card">
                        <div class="flex items-center justify-between bg-s-100 px-6 py-4">
                            <span class="tag {{ $urgTag }}">{{ $urgLabel }}</span>
                            <span class="xs muted font-bold uppercase">{{ $w['kategori'] }}</span>
                        </div>
                        <div class="flex flex-1 flex-col gap-2 p-6">
                            <b class="text-[22px] tracking-[-.02em]">{{ $w['nama'] }}</b>
                            <span class="small muted">{{ $w['komunitas'] }}</span>
                            <div class="row between mt-3" style="align-items:flex-end">
                                <span class="text-2xl font-extrabold" style="color:{{ $urgCol }}">{{ $w['persen'] }}%</span>
                                <span class="xs muted mono" style="text-align:right">
                                    {{ $rp($w['dana_terkumpul']) }}<br>dari {{ $rp($w['target_dana']) }}
                                </span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-s-100">
                                <div class="h-full rounded-full" style="width:{{ $w['persen'] }}%;background:{{ $urgCol }}"></div>
                            </div>
                        </div>
                        <a class="m-4 mt-0 flex items-center justify-between rounded-full bg-navy px-5 py-3.5 text-sm font-extrabold text-white transition hover:bg-coral hover:text-navy" href="{{ route('donasi') }}">
                            <span>Donasi</span><i data-lucide="arrow-right" class="arr"></i>
                        </a>
                    </article>
                @endforeach
            </div>
        @else
            <div class="card flat text-center py-10">
                <p class="font-bold text-navy">Belum ada wishlist kebutuhan aktif saat ini.</p>
                <p class="small muted mt-1">Kebutuhan logistik posko akan tampil otomatis ketika komunitas mengajukan wishlist aktif.</p>
            </div>
        @endif
    </section>

    {{-- PBI-9.3: RINGKASAN & PELACAKAN TRANSPARANSI --}}
    <section id="transparansi" class="sec-w" data-reveal>
        <div class="sec-top">
            <div>
                <span class="kicker">TRANSPARANSI &middot; BARANG &rarr; LOKASI &rarr; DOKUMENTASI</span>
                <h2 class="h2x" style="max-width:860px">Lacak setiap bantuan.</h2>
            </div>
            <a class="ld-btn-dark" href="{{ route('transparansi') }}" dusk="link-dashboard-transparansi">
                Dashboard Transparansi<i data-lucide="arrow-right" class="arr"></i>
            </a>
        </div>

        <div class="ledger">
            <span class="chip-l">
                <small>Dana masuk</small>
                <b data-count="{{ $transparansiRingkasan['dana_masuk'] ?? 0 }}" data-pre="Rp">0</b>
            </span>
            <span class="chip-l">
                <small>Dana dibelanjakan</small>
                <b data-count="{{ $transparansiRingkasan['dana_dibelanjakan'] ?? 0 }}" data-pre="Rp">0</b>
            </span>
            <span class="chip-l teal">
                <small>Saldo siap belanja</small>
                <b data-count="{{ $transparansiRingkasan['saldo_siap_belanja'] ?? 0 }}" data-pre="Rp">0</b>
            </span>
        </div>

        <div class="grid gap-5 md:grid-cols-2 mb-8">
            <div class="card flat">
                <h3 class="text-base mb-3">Donasi Masuk vs Dana Dibelanjakan</h3>
                <div style="height:230px"><canvas id="chart-donasi-belanja" aria-label="Grafik perbandingan donasi masuk dan dana dibelanjakan"></canvas></div>
            </div>
            <div class="card flat">
                <h3 class="text-base mb-3">Sebaran Titik Laporan Terverifikasi</h3>
                <div style="height:230px"><canvas id="chart-sebaran-laporan" aria-label="Grafik sebaran laporan banjir per kelurahan"></canvas></div>
            </div>
        </div>

        @if (! empty($batchTerbaru))
            <div class="btabs" id="btabs"></div>
            <div class="bdet" id="bdet"></div>
        @else
            <div class="card flat text-center py-10">
                <p class="font-bold text-navy">Belum ada catatan batch distribusi bantuan.</p>
                <p class="small muted mt-1">Setiap realisasi pembelian hingga distribusi barang dan dokumentasinya akan otomatis terlacak di sini.</p>
            </div>
        @endif
    </section>

    {{-- Setelah melapor: kode laporan & alur status (dipertahankan dari Fitur 2) --}}
    <section class="sec-w" aria-labelledby="alur-judul">
        <div class="flex flex-wrap items-end justify-between gap-6" data-reveal>
            <div class="max-w-[640px]">
                <span class="kicker">SETELAH MELAPOR</span>
                <h2 id="alur-judul" class="h2x">Simpan kodenya,<br>kami kabari prosesnya.</h2>
            </div>
            <p class="max-w-[420px] text-[15px] text-s-600">Sebutkan kode laporan saat menghubungi Tim Startup ALIR agar laporan Anda langsung ditemukan. Nomor WhatsApp tidak pernah ditampilkan ke publik.</p>
        </div>

        <ol class="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($alur as [$ikon, $judul, $teks, $warna])
                <li class="ld-card-lift rounded-[28px] bg-white p-6 shadow-[0_1px_2px_rgba(11,30,51,.08)]" data-reveal style="--i: {{ $loop->index }}">
                    <div class="flex items-center justify-between">
                        <span class="grid size-12 place-items-center rounded-full {{ $warna }}"><i data-lucide="{{ $ikon }}"></i></span>
                        <span class="text-sm font-extrabold text-s-400">0{{ $loop->iteration }}</span>
                    </div>
                    <b class="mt-5 block text-lg">{{ $judul }}</b>
                    <p class="mt-1.5 text-sm text-s-600">{{ $teks }}</p>
                    @if ($loop->first)
                        <span class="mt-4 inline-block rounded-xl bg-navy px-3 py-1.5 font-mono text-sm font-extrabold tracking-[.06em] text-coral">ALR-7K2M9P</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    {{-- PBI-9.3: EDUKASI MITIGASI --}}
    <section id="edukasi" class="sec-w" style="max-width:1360px">
        <div class="sec-top">
            <div>
                <span class="kicker">EDUKASI MITIGASI</span>
                <h2 class="h2x" style="max-width:760px">Belajar siaga sambil bermain.</h2>
            </div>
            <a class="ld-btn-dark" href="{{ route('edukasi') }}">Buka pusat edukasi<i data-lucide="arrow-right" class="arr"></i></a>
        </div>
        <div class="bento">
            <a class="bt big" href="{{ route('edukasi') }}#sim">
                <span class="wv-b" aria-hidden="true">
                    <svg viewBox="0 0 2880 100" preserveAspectRatio="none"><path d="M0 50 Q 360 0 720 50 T 1440 50 T 2160 50 T 2880 50 V 100 H 0 Z" fill="rgba(86,156,235,.2)"/></svg>
                </span>
                <span class="k" style="color:#FF8A63">SIMULATOR</span>
                <span style="position:relative"><b>Seberapa dalam itu berbahaya?</b><small>Geser ketinggian air 0&ndash;150 cm dan lihat dampaknya.</small></span>
            </a>
            <a class="bt coral" href="{{ route('edukasi') }}#fase"><i data-lucide="list-checks"></i><span><b>Pencegahan &amp; saat banjir</b><small>Panduan sebelum, saat, setelah.</small></span></a>
            <a class="bt teal" href="{{ route('edukasi') }}#mitos"><i data-lucide="scale"></i><span><b>Mitos atau fakta?</b><small>Tebak pernyataan soal banjir.</small></span></a>
            <a class="bt sm" href="{{ route('edukasi') }}#bag"><span class="ci"><i data-lucide="backpack"></i></span><span><b>Checklist tas siaga</b><small>12 barang wajib</small></span></a>
            <a class="bt sm" href="{{ route('edukasi') }}#fakta"><span class="ci"><i data-lucide="sparkles"></i></span><span><b>Fun facts rob Pekalongan</b><small>Hal yang jarang diketahui</small></span></a>
            <a class="bt sm" href="{{ route('edukasi') }}#kuis"><span class="ci"><i data-lucide="award"></i></span><span><b>Kuis siaga</b><small>Uji kesiapan &middot; dapatkan lencana</small></span></a>
        </div>
    </section>

    {{-- PBI-9.3: DOKUMENTASI LAPANGAN --}}
    <section id="dokumentasi" class="sec-w" style="max-width:1360px">
        <div class="sec-top">
            <div>
                <span class="kicker">DOKUMENTASI LAPANGAN</span>
                <h2 class="h2x">Bukti aksi relawan</h2>
            </div>
            <a class="ld-btn-dark" href="{{ route('galeri') }}">Buka galeri lengkap<i data-lucide="arrow-right" class="arr"></i></a>
        </div>

        @if (($galeriTerbaru ?? collect())->isNotEmpty())
            <div class="masonry" id="gallery">
                @foreach ($galeriTerbaru as $doc)
                    @php
                        $mediaUrl = route('galeri.media', $doc);
                        $caption = $doc->keterangan ?: ($doc->komunitasRelawan?->nama ?? 'Aksi Relawan');
                    @endphp
                    <figure>
                        <div class="im" @unless ($doc->isVideo()) data-media="{{ $mediaUrl }}" data-caption="{{ $caption }}" @endunless>
                            @if ($doc->isVideo())
                                <video src="{{ $mediaUrl }}" controls class="w-full rounded-[20px]"></video>
                            @else
                                <img class="gs" src="{{ $mediaUrl }}" alt="{{ $caption }}" loading="lazy">
                            @endif
                        </div>
                        <figcaption>
                            <span style="font-weight:700">{{ \Illuminate\Support\Str::limit($caption, 42) }}</span>
                            <span>{{ $doc->created_at?->locale('id')->isoFormat('D MMM') }}</span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
        @else
            <div class="card flat text-center py-10">
                <p class="font-bold text-navy">Belum ada dokumentasi aksi relawan yang terbit.</p>
                <p class="small muted mt-1">Dokumentasi lapangan yang telah lolos moderasi admin akan tampil di galeri ini.</p>
            </div>
        @endif
    </section>

    {{-- PBI-9.3: JADI RELAWAN --}}
    <section id="relawan" class="sec-w" style="max-width:1360px" data-reveal>
        <div class="vol">
            <div class="vol-l">
                <span class="kicker">JADI RELAWAN</span>
                <h2 class="h2x">Punya komunitas atau tim? Gabung bersama kami.</h2>
                <p>Daftarkan komunitas Anda agar bisa menerima penugasan evakuasi, mengelola posko, dan mendokumentasikan bantuan di lapangan.</p>
                <a class="ld-btn-dark" href="{{ route('register') }}">Daftar sebagai relawan<i data-lucide="arrow-right" class="arr"></i></a>
            </div>
            <ul class="vol-r">
                <li><span class="ci"><i data-lucide="file-pen-line"></i></span><div><b>1. Isi formulir</b><small>Data komunitas, penanggung jawab, posko, dan kapasitas tim.</small></div></li>
                <li><span class="ci"><i data-lucide="shield-check"></i></span><div><b>2. Verifikasi email &amp; admin</b><small>Setelah email terverifikasi, Tim Startup ALIR meninjau pendaftaran Anda.</small></div></li>
                <li><span class="ci"><i data-lucide="life-buoy"></i></span><div><b>3. Mulai bertugas</b><small>Terima penugasan terdekat dan konfirmasi lapangan dari portal komunitas.</small></div></li>
            </ul>
        </div>
    </section>

    {{-- PBI-9.3: KONTAK DARURAT (S7: dari database nomor_darurat) --}}
    <section id="kontak" class="sec-w" style="max-width:1360px">
        <span class="kicker">KONTAK DARURAT</span>
        <h2 class="h2x" style="margin-bottom:28px">Satu ketukan, langsung tersambung.</h2>

        @if (($nomorDarurat ?? collect())->isNotEmpty())
            <div class="grid-ct" id="contacts">
                @foreach ($nomorDarurat as $darurat)
                    <a class="ct" href="tel:{{ preg_replace('/[^0-9+]/', '', $darurat->nomor) }}">
                        <span class="ic"><i data-lucide="phone-call"></i></span>
                        <span class="t">
                            <b>{{ $darurat->nama }}</b>
                            @if ($darurat->keterangan)
                                <small>{{ $darurat->keterangan }}</small>
                            @endif
                        </span>
                        <span class="n">{{ $darurat->nomor }}</span>
                    </a>
                @endforeach
            </div>
        @else
            <div class="card flat text-center py-8">
                <p class="small muted">Daftar nomor darurat resmi belum tersedia di database.</p>
            </div>
        @endif
    </section>

    @include('landing.partials.cta')
</div>
@endsection

@push('data')
    <script type="application/json" id="peta-publik-config">{!! json_encode([
        'urlLaporan' => route('publik.peta.laporan'),
        'urlPosko' => route('publik.peta.posko'),
        'urlDonasi' => route('donasi'),
        'center' => config('alir.peta.pusat_default', [-6.8845858, 109.6704618]),
        'zoom' => config('alir.peta.zoom_default', 13),
        'wilayah' => ($wilayahAktif ?? collect())->map(fn ($w) => ['id' => $w->id, 'nama_kelurahan' => $w->nama_kelurahan])->values()->all(),
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script type="application/json" id="transparansi-chart-config">{!! json_encode($grafikTransparansi ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
    <script type="application/json" id="transparansi-batch-config">{!! json_encode($batchTerbaru ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush
