<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel Admin') - ALIR</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body data-panel>
<div class="side-backdrop" id="side-backdrop"></div>
<div class="shell">
    <aside class="side" id="side">
        <a class="brand" href="{{ route('admin.dashboard') }}" style="padding:0">
            <span class="logo"><i data-lucide="waves"></i></span>
            <span>ALIR</span>
        </a>
        <div class="role-c">
            <span class="av">{{ strtoupper(substr(auth()->user()->name, 0, 2)) }}</span>
            <span>
                <b>{{ auth()->user()->name }}</b>
                <em><i data-lucide="shield-check"></i>Role: Tim Startup ALIR</em>
            </span>
        </div>

        <a href="{{ route('admin.dashboard') }}" class="{{ request()->routeIs('admin.dashboard') ? 'on' : '' }}">
            <i data-lucide="layout-dashboard"></i>Ringkasan
        </a>

        @php
            $jumlahNotifikasiBelumDibaca = auth()->user()->unreadNotifications()->count();
            $jumlahKabarBelumDikabari = \Illuminate\Support\Facades\Cache::remember('admin.sidebar.kabar_count', 30, function () {
                return \App\Models\LaporanBanjir::query()
                    ->where('setuju_dihubungi', true)
                    ->where('sudah_dikabari', false)
                    ->count();
            });
        @endphp
        <a href="{{ route('admin.notifikasi.index') }}" class="{{ request()->routeIs('admin.notifikasi.*') ? 'on' : '' }}" dusk="nav-notifikasi">
            <i data-lucide="bell"></i>Notifikasi
            @if ($jumlahNotifikasiBelumDibaca > 0)
                <span class="badge" dusk="badge-notifikasi">{{ $jumlahNotifikasiBelumDibaca > 99 ? '99+' : $jumlahNotifikasiBelumDibaca }}</span>
            @endif
        </a>
        <a href="{{ route('admin.kabar-whatsapp.index') }}" class="{{ request()->routeIs('admin.kabar-whatsapp.*') ? 'on' : '' }}" dusk="nav-kabar-whatsapp">
            <i data-lucide="message-circle"></i>Kabar WhatsApp
            @if ($jumlahKabarBelumDikabari > 0)
                <span class="badge" dusk="badge-kabar-whatsapp">{{ $jumlahKabarBelumDikabari > 99 ? '99+' : $jumlahKabarBelumDikabari }}</span>
            @endif
        </a>
        <a href="{{ route('admin.template-whatsapp.index') }}" class="{{ request()->routeIs('admin.template-whatsapp.*') ? 'on' : '' }}" dusk="nav-template-whatsapp">
            <i data-lucide="file-text"></i>Template WhatsApp
        </a>

        {{-- F-02, F-03, F-04 & F-05 Grup Laporan --}}
        @php
            $laporanGroupActive = request()->routeIs('admin.laporan.*', 'admin.peta-laporan.*', 'admin.penugasan.*', 'admin.permintaan-logistik.*', 'admin.inventaris.*', 'admin.verifikasi-mutasi.*');
            $verifikasiCount = \Illuminate\Support\Facades\Cache::remember('admin.sidebar.verifikasi_count', 30, function () {
                return \App\Models\LaporanBanjir::where('status', 'menunggu_verifikasi')->count();
            });
            $penugasanCount = \Illuminate\Support\Facades\Cache::remember('admin.sidebar.penugasan_count', 30, function () {
                return \App\Models\LaporanBanjir::where('status', 'terverifikasi')
                    ->whereDoesntHave('penugasan', fn ($q) => $q->whereNotIn('stage', ['ditolak', 'dibatalkan']))
                    ->count();
            });
            $laporanBaruBelumDibaca = auth()->user()->unreadNotifications()
                ->where('type', \App\Notifications\LaporanBaruAdminNotification::class)->count();
            $totalLaporanBadge = $verifikasiCount + $penugasanCount;
            $permintaanLogistikCount = \App\Models\PermintaanLogistik::where('status', 'diajukan')->count();
            $permintaanLogistikBelumDibaca = auth()->user()->unreadNotifications()
                ->where('type', \App\Notifications\PermintaanLogistikNotification::class)->count();
            $formatBadge = fn (int $n): string => $n > 99 ? '99+' : (string) $n;
        @endphp
        <div class="ng {{ $laporanGroupActive ? 'open has-on' : '' }}" id="nav-group-laporan">
            <button type="button" class="ng-h nav-parent" aria-expanded="{{ $laporanGroupActive ? 'true' : 'false' }}" aria-controls="submenu-laporan" dusk="nav-laporan-toggle">
                <i data-lucide="siren"></i><span>Laporan</span>
                @if ($totalLaporanBadge > 0)
                    <span class="badge nav-total-badge" dusk="nav-laporan-total-badge">{{ $formatBadge($totalLaporanBadge) }}</span>
                @endif
                <i data-lucide="chevron-down" class="chev"></i>
            </button>
            <div class="ng-b" id="submenu-laporan" @if(! $laporanGroupActive) inert @endif><div>
                <a href="{{ route('admin.laporan.verifikasi.index') }}" class="{{ request()->routeIs('admin.laporan.verifikasi.*') ? 'on' : '' }}" dusk="nav-verifikasi">
                    <i data-lucide="shield-check"></i>Verifikasi
                    @if ($verifikasiCount > 0)
                        <span class="badge badge-navy" dusk="nav-verifikasi-badge">{{ $formatBadge($verifikasiCount) }}</span>
                    @endif
                </a>
                <a href="{{ Route::has('admin.penugasan.index') ? route('admin.penugasan.index') : '#' }}" class="{{ request()->routeIs('admin.penugasan.*') ? 'on' : '' }}" dusk="nav-penugasan" aria-label="Penugasan Relawan, {{ $penugasanCount }} laporan belum ditugaskan">
                    <i data-lucide="git-branch"></i>Penugasan Relawan
                    @if ($penugasanCount > 0)
                        <span class="badge badge-yellow" dusk="nav-penugasan-badge">{{ $formatBadge($penugasanCount) }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.peta-laporan.index') }}" class="{{ request()->routeIs('admin.peta-laporan.*') ? 'on' : '' }}" dusk="nav-peta-laporan">
                    <i data-lucide="map"></i>Peta Laporan
                </a>
                <a href="{{ route('admin.laporan.cari') }}" class="{{ request()->routeIs('admin.laporan.cari') ? 'on' : '' }}" dusk="menu-cari-laporan">
                    <i data-lucide="search"></i>Cari Kode Laporan
                    @if ($laporanBaruBelumDibaca > 0)
                        <span class="badge">{{ $laporanBaruBelumDibaca }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.permintaan-logistik.index') }}" class="{{ request()->routeIs('admin.permintaan-logistik.*') ? 'on' : '' }}">
                    <i data-lucide="package-check"></i>Permintaan Logistik
                    @if ($permintaanLogistikCount > 0)
                        <span class="badge badge-yellow" title="{{ $permintaanLogistikCount }} permintaan menunggu tindakan admin" aria-label="{{ $permintaanLogistikCount }} permintaan menunggu tindakan admin" dusk="nav-permintaan-logistik-notification-badge">{{ $formatBadge($permintaanLogistikCount) }}</span>
                    @endif
                </a>
                <a href="{{ route('admin.inventaris.index') }}" class="{{ request()->routeIs('admin.inventaris.*', 'admin.verifikasi-mutasi.*') ? 'on' : '' }}" dusk="nav-pemantauan-inventaris">
                    <i data-lucide="boxes"></i>Pemantauan Inventaris
                    @php
                        $mutasiMenungguCount = \App\Models\MutasiStok::where('status_konfirmasi', 'menunggu')->count();
                    @endphp
                    @if ($mutasiMenungguCount > 0)
                        <span class="badge badge-yellow">{{ $formatBadge($mutasiMenungguCount) }}</span>
                    @endif
                </a>
            </div></div>
        </div>

        @php
            $dataMasterActive = request()->routeIs('admin.wilayah.*', 'admin.komunitas.*', 'admin.jadwal.*');
        @endphp
        <div class="ng {{ $dataMasterActive ? 'open has-on' : '' }}">
            <button type="button" class="ng-h" aria-expanded="{{ $dataMasterActive ? 'true' : 'false' }}">
                <i data-lucide="layers"></i>
                <span>Master &amp; Relawan</span>
                <i data-lucide="chevron-down" class="chev"></i>
            </button>
            <div class="ng-b">
                <div>
                    @if (Route::has('admin.wilayah.index'))
                        <a href="{{ route('admin.wilayah.index') }}" class="{{ request()->routeIs('admin.wilayah.*') ? 'on' : '' }}">
                            <i data-lucide="map"></i>Wilayah
                        </a>
                    @endif
                    @if (Route::has('admin.komunitas.index'))
                        @php
                            $jumlahAntreanKomunitas = \App\Models\KomunitasRelawan::siapDitinjau()->count();
                        @endphp
                        <a href="{{ route('admin.komunitas.index') }}" class="{{ request()->routeIs('admin.komunitas.*') ? 'on' : '' }}">
                            <i data-lucide="users"></i>Komunitas Relawan
                            @if ($jumlahAntreanKomunitas > 0)
                                <span class="badge">{{ $jumlahAntreanKomunitas }}</span>
                            @endif
                        </a>
                    @endif
                    @if (Route::has('admin.jadwal.index'))
                        <a href="{{ route('admin.jadwal.index') }}" class="{{ request()->routeIs('admin.jadwal.*') ? 'on' : '' }}">
                            <i data-lucide="calendar-clock"></i>Jadwal Siaga
                        </a>
                    @endif
                </div>
            </div>
        </div>

        {{-- F-08 Dokumentasi dan Edukasi --}}
        @php
            $konten08Active = request()->routeIs('admin.dokumentasi.*', 'admin.edukasi.*');
            $antreanDokumentasi = \App\Models\Dokumentasi::menunggu()->count();
        @endphp
        <div class="ng {{ $konten08Active ? 'open has-on' : '' }}">
            <button type="button" class="ng-h" aria-expanded="{{ $konten08Active ? 'true' : 'false' }}">
                <i data-lucide="camera"></i><span>Dokumentasi &amp; Edukasi</span><i data-lucide="chevron-down" class="chev"></i>
            </button>
            <div class="ng-b"><div>
                <a href="{{ route('admin.dokumentasi.index') }}" class="{{ request()->routeIs('admin.dokumentasi.*') ? 'on' : '' }}">
                    <i data-lucide="image-play"></i>Moderasi Dokumentasi
                    @if ($antreanDokumentasi > 0)<span class="badge">{{ $antreanDokumentasi }}</span>@endif
                </a>
                <a href="{{ route('admin.edukasi.index') }}" class="{{ request()->routeIs('admin.edukasi.*') ? 'on' : '' }}">
                    <i data-lucide="book-open"></i>Konten Edukasi
                </a>
            </div></div>
        </div>

        {{-- F-07 Wishlist dan Donasi --}}
        @if (Route::has('admin.donasi.index'))
            @php
                $antreanAlokasiUmum = \App\Models\TransaksiDonasi::query()
                    ->whereNull('wishlist_donasi_id')
                    ->where('status_pembayaran', 'berhasil')
                    ->withSum('alokasiDonasi as total_teralokasi_sum', 'nominal')
                    ->get()
                    ->filter(fn ($t) => (int) $t->nominal > (int) ($t->total_teralokasi_sum ?? 0))
                    ->count();
            @endphp
            <a href="{{ route('admin.donasi.index') }}" class="{{ request()->routeIs('admin.donasi.*') ? 'on' : '' }}">
                <i data-lucide="heart-handshake"></i>Donasi &amp; Alokasi
                @if ($antreanAlokasiUmum > 0)<span class="badge badge-yellow">{{ $antreanAlokasiUmum }}</span>@endif
            </a>
        @endif

        <div style="margin-top:auto;padding-top:20px">
            <a href="{{ url('/') }}">
                <i data-lucide="globe"></i>Lihat situs publik
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="side-link" dusk="logout-button">
                    <i data-lucide="log-out"></i>Keluar
                </button>
            </form>
        </div>
    </aside>

    <div class="main">
        <header class="top">
            <button type="button" class="btn btn-icon btn-ghost side-toggle" id="menu" aria-label="Menu">
                <i data-lucide="menu"></i>
            </button>
            <div>
                <div class="font-bold text-sm">@yield('topbar_title', 'Panel Tim Startup ALIR')</div>
                <div class="xs muted">@yield('topbar_subtitle', 'Koordinasi penanganan banjir rob Kota Pekalongan')</div>
            </div>
            <div class="row" style="margin-left:auto">
                <span class="tag navy hide-m" style="height:34px;padding:0 14px">Tim Startup ALIR</span>
            </div>
        </header>

        <main class="content panel-anim">
            <x-flash-message />
            @yield('content')
        </main>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/nprogress/0.2.0/nprogress.min.js"></script>
<script src="https://unpkg.com/lucide@0.469.0/dist/umd/lucide.min.js"></script>
@stack('scripts')
</body>
</html>
