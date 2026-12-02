<div class="card mb-4">
    <form method="GET" action="{{ $routeDashboard }}" class="grid-alir g4 items-end" dusk="filter-dashboard">
        <label>Wilayah
            <select class="input w-full" name="wilayah_id" dusk="filter-wilayah">
                <option value="">Semua wilayah</option>
                @foreach ($daftarWilayah as $wilayah)
                    <option value="{{ $wilayah->id }}" @selected(($filterAktif['wilayah_id'] ?? '') == $wilayah->id)>{{ $wilayah->nama_kelurahan }}</option>
                @endforeach
            </select>
        </label>
        @if ($admin)
            <label>Komunitas
                <select class="input w-full" name="komunitas_id" dusk="filter-komunitas">
                    <option value="">Semua komunitas</option>
                    @foreach ($daftarKomunitas as $komunitasPilihan)
                        <option value="{{ $komunitasPilihan->id }}" @selected(($filterAktif['komunitas_id'] ?? '') == $komunitasPilihan->id)>{{ $komunitasPilihan->nama }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label>Dari tanggal
            <input class="input w-full" type="date" name="date_from" value="{{ $filterAktif['date_from'] ?? '' }}" dusk="filter-dari">
        </label>
        <label>Sampai tanggal
            <input class="input w-full" type="date" name="date_to" value="{{ $filterAktif['date_to'] ?? '' }}" dusk="filter-sampai">
        </label>
        <div class="row wrapx">
            <button class="btn btn-coral" dusk="filter-terapkan">Terapkan</button>
            <a class="btn btn-ghost" href="{{ $routeDashboard }}" dusk="filter-reset">Reset</a>
        </div>
    </form>
    <div class="row wrapx mt-4">
        @if (\Illuminate\Support\Facades\Route::has($routePrefix.'.ekspor.laporan'))
            <label>Modul ekspor
                <select class="input" dusk="export-modul" data-export-modul>
                    <option value="laporan_banjir">Laporan banjir</option>
                    <option value="penugasan">Penugasan</option>
                    <option value="logistik">Logistik</option>
                </select>
            </label>
            <a class="btn btn-ghost" dusk="export-pdf" data-export-link data-format="pdf" href="{{ route($routePrefix.'.ekspor.laporan', array_merge($filterAktif, ['modul' => 'laporan_banjir', 'format' => 'pdf'])) }}">Ekspor PDF</a>
            <a class="btn btn-ghost" dusk="export-excel" data-export-link data-format="xlsx" href="{{ route($routePrefix.'.ekspor.laporan', array_merge($filterAktif, ['modul' => 'laporan_banjir', 'format' => 'xlsx'])) }}">Ekspor Excel</a>
            <span class="muted" data-export-loading hidden>Menyiapkan berkas...</span>
        @endif
    </div>
</div>

<div class="grid-alir g3 mb-4" dusk="dashboard-kpi">
    <article class="stat hov"><span class="ic" style="background:var(--water-tint);color:var(--water-deep)"><i data-lucide="file-chart-column"></i></span><b dusk="jumlah-laporan">{{ $ringkasan['laporan']['total'] }}</b><span>Status laporan</span></article>
    <article class="stat hov"><span class="ic" style="background:var(--teal-tint);color:var(--teal-ink)"><i data-lucide="truck"></i></span><b dusk="jumlah-penugasan-aktif">{{ $ringkasan['penugasan']['aktif'] }}</b><span>Penugasan aktif</span></article>
    <article class="stat hov"><span class="ic" style="background:var(--amber-tint);color:var(--amber-ink)"><i data-lucide="package-alert"></i></span><b dusk="peringatan-stok">{{ $ringkasan['inventaris']['jumlah']['menipis'] + $ringkasan['inventaris']['jumlah']['kritis'] }}</b><span>Peringatan stok</span></article>
</div>

@php
    $tahapPenugasan = array_keys($ringkasan['penugasan']['stage']);
    $labelTahapPenugasan = array_combine(
        $tahapPenugasan,
        array_map(fn ($tahap) => ucfirst(str_replace('_', ' ', $tahap)), $tahapPenugasan),
    );
@endphp

<div class="grid-alir g2 mb-4">
    <section class="card" aria-labelledby="grafik-status-title">
        <h3 id="grafik-status-title">Distribusi Status Laporan</h3>
        <canvas id="grafik-status-laporan" role="img" aria-label="Grafik batang distribusi status laporan" data-values='@json(array_values($ringkasan["laporan"]["status"]))' data-labels='@json(array_map([\App\Enums\StatusLaporan::class, "labelDari"], array_keys($ringkasan["laporan"]["status"])))' dusk="grafik-status"></canvas>
        <table class="tbl mt-3"><caption class="sr-only">Ringkasan jumlah laporan per status</caption><tbody>@foreach ($ringkasan['laporan']['status'] as $status => $jumlah)<tr><th>{{ \App\Enums\StatusLaporan::labelDari($status) }}</th><td>{{ $jumlah }}</td></tr>@endforeach</tbody></table>
        @if ($ringkasan['laporan']['total'] === 0)<p class="empty">Belum ada data.</p>@endif
    </section>
    <section class="card" aria-labelledby="grafik-stage-title">
        <h3 id="grafik-stage-title">Distribusi Tahap Penugasan</h3>
        <canvas id="grafik-stage-penugasan" role="img" aria-label="Grafik donat distribusi tahap penugasan" data-values='@json(array_values($ringkasan["penugasan"]["stage"]))' data-labels='@json(array_values($labelTahapPenugasan))' dusk="grafik-penugasan"></canvas>
        <table class="tbl mt-3"><caption class="sr-only">Ringkasan jumlah penugasan per tahap</caption><tbody>@foreach ($ringkasan['penugasan']['stage'] as $stage => $jumlah)<tr><th>{{ $labelTahapPenugasan[$stage] }}</th><td>{{ $jumlah }}</td></tr>@endforeach</tbody></table>
        @if (array_sum($ringkasan['penugasan']['stage']) === 0)<p class="empty">Belum ada data.</p>@endif
    </section>
</div>

<div class="grid-alir g2 mb-4">
    <section class="card">
        <h3 class="mb-3">Laporan Mendesak</h3>
        @if ($laporanMendesak->isEmpty()) <p class="empty">Belum ada data.</p>
        @else <div class="overflow-x-auto"><table class="tbl"><thead><tr><th>Laporan</th><th>Wilayah</th><th>Keparahan</th><th>Status</th></tr></thead><tbody>
            @foreach ($laporanMendesak as $laporan)<tr dusk="laporan-mendesak-{{ $laporan->id }}"><td>@if ($admin)<a href="{{ route('admin.laporan.verifikasi.show', $laporan->id) }}">{{ $laporan->kode_pelacakan }}</a>@else{{ $laporan->kode_pelacakan }}@endif</td><td>{{ $laporan->nama_kelurahan }}</td><td>{{ ucfirst($laporan->severity) }}</td><td><span class="tag amber">{{ $laporan->created_at < now()->subHours(config('alir.dashboard.batas_laporan_mendesak_jam')) ? 'Mendesak' : 'Menunggu' }}</span></td></tr>@endforeach
        </tbody></table></div>{{ $laporanMendesak->links() }} @endif
    </section>
    <section class="card">
        <h3 class="mb-3">Penugasan Terlambat</h3>
        @if ($penugasanTerlambat->isEmpty()) <p class="empty">Belum ada data.</p>
        @else <div class="overflow-x-auto"><table class="tbl"><thead><tr><th>Laporan</th><th>Komunitas</th><th>Tahap</th></tr></thead><tbody>
            @foreach ($penugasanTerlambat as $penugasan)<tr dusk="penugasan-terlambat-{{ $penugasan->id }}"><td><a href="{{ $admin ? route('admin.penugasan.show', $penugasan->id) : route('komunitas.penugasan.show', $penugasan->id) }}">{{ $penugasan->laporan_banjir_id }}</a></td><td>{{ $penugasan->nama }}</td><td><span class="tag red">Menunggu</span></td></tr>@endforeach
        </tbody></table></div>{{ $penugasanTerlambat->links() }} @endif
    </section>
</div>

<section class="card mb-4">
    <h3 class="mb-3">Stok Menipis dan Kritis</h3>
    @if ($stokMenipis->isEmpty()) <p class="empty">Belum ada data.</p>
    @else <div class="overflow-x-auto"><table class="tbl"><thead><tr><th>Barang</th><th>Komunitas</th><th>Stok</th><th>Level</th><th>Inventaris</th></tr></thead><tbody>
        @foreach ($stokMenipis as $item)<tr dusk="stok-{{ $item->id }}"><td>{{ $item->nama_barang }}</td><td>{{ $item->nama_komunitas }}</td><td>{{ $item->stok_saat_ini }} {{ $item->satuan }}</td><td><span class="tag {{ $item->level === 'kritis' ? 'red' : 'amber' }}">{{ ucfirst($item->level) }}</span></td><td>@if (\Illuminate\Support\Facades\Route::has($routePrefix.'.inventaris.index'))<a href="{{ route($routePrefix.'.inventaris.index') }}">Buka inventaris</a>@else Halaman inventaris belum tersedia @endif</td></tr>@endforeach
    </tbody></table></div>{{ $stokMenipis->links() }} @endif
</section>

<p class="muted small mb-4">Permintaan diajukan: {{ $ringkasan['logistik']['permintaan_diajukan'] }} · Total distribusi: {{ $ringkasan['logistik']['total_distribusi'] }} · Rata-rata verifikasi: {{ $ringkasan['laporan']['rata_rata_verifikasi_menit'] ?? 'Belum ada data' }} menit.</p>

@push('scripts')
    @vite('resources/js/dashboard-operasional.js')
@endpush
