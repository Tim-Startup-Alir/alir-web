<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi aturan bisnis ALIR
|--------------------------------------------------------------------------
| Nilai-nilai ambang yang menurut proposal "dapat disesuaikan setelah uji coba".
| Semua dapat diubah lewat .env tanpa mengubah kode.
*/

return [

    // F-03 Pemetaan Titik Banjir
    'peta' => [
        'batas_marker' => (int) env('ALIR_PETA_BATAS_MARKER', 500),
        'pusat_default' => [(float) env('ALIR_PETA_PUSAT_LAT', -6.8845858), (float) env('ALIR_PETA_PUSAT_LNG', 109.6704618)],
        'zoom_default' => (int) env('ALIR_PETA_ZOOM_DEFAULT', 13),
    ],

    // FR-25 / FR-26: laporan sekitar dan tingkat kepercayaan
    'kepercayaan' => [
        'radius_m' => (int) env('ALIR_KLUSTER_RADIUS_M', 500),
        'rentang_jam' => (int) env('ALIR_KLUSTER_RENTANG_JAM', 24),
        // independen = nomor WA pelapor berbeda; laporan yang digabung tetap dihitung untuk induknya
        // tinggi: konfirmasi lapangan terkonfirmasi ATAU >= laporan_tinggi pelapor independen
        'laporan_tinggi' => (int) env('ALIR_KEPERCAYAAN_LAPORAN_TINGGI', 3),
        // sedang: >= laporan_sedang pelapor independen.
        'laporan_sedang' => (int) env('ALIR_KEPERCAYAAN_LAPORAN_SEDANG', 2),
    ],

    // F-03 Pemetaan Titik Banjir
    'konfirmasi' => [
        'radius_terdekat_m' => (int) env('ALIR_KONFIRMASI_RADIUS_M', 3000),
        'foto_maks_kb' => (int) env('ALIR_KONFIRMASI_FOTO_MAKS_KB', 5120),
    ],

    // F-08 Dokumentasi dan Edukasi (PBI-022)
    'dokumentasi' => [
        'foto_maks_kb' => (int) env('ALIR_DOKUMENTASI_FOTO_MAKS_KB', 5120),
        'video_maks_kb' => (int) env('ALIR_DOKUMENTASI_VIDEO_MAKS_KB', 51200),
        'keterangan_maks' => 1000,
    ],

    // F-02 Pelaporan Banjir (PBI-004)
    'laporan' => [
        'foto_maks_kb' => (int) env('ALIR_LAPORAN_FOTO_MAKS_KB', 5120),
        // NFR-02: batas kirim laporan per IP
        'batas_per_menit' => (int) env('ALIR_LAPORAN_BATAS_PER_MENIT', 5),
        'batas_per_jam' => (int) env('ALIR_LAPORAN_BATAS_PER_JAM', 20),
        // pelacakan laporan lewat kode: batas pencarian per IP
        'lacak_per_menit' => (int) env('ALIR_LACAK_PER_MENIT', 10),
        'lacak_per_jam' => (int) env('ALIR_LACAK_PER_JAM', 60),
    ],

    // FR-24: radius cadangan cakupan kelurahan bila batas_wilayah (GeoJSON) belum diisi
    'wilayah' => [
        'radius_cakupan_default_m' => (int) env('ALIR_RADIUS_CAKUPAN_M', 1500),
    ],

    // F-05: rekomendasi dan penugasan relawan
    'penugasan' => [
        'bobot' => [
            'jarak' => 40,
            'kapasitas' => 25,
            'wilayah' => 20,
            'jadwal' => 15,
        ],
        'radius_rekomendasi_km' => (float) env('ALIR_PENUGASAN_RADIUS_KM', 5),
        'kecepatan_eta_kmh' => (float) env('ALIR_PENUGASAN_KECEPATAN_ETA_KMH', 15),
        'batas_kandidat_per_kelurahan' => 3,
    ],

    // FR-10 / mockup Inventaris: level stok aman, menipis, kritis
    'stok' => [
        // kritis jika stok <= persen_kritis% dari stok_minimum (atau stok habis)
        'persen_kritis' => (int) env('ALIR_STOK_PERSEN_KRITIS', 50),
    ],

    'dashboard' => [
        'batas_penugasan_menunggu_jam' => (int) env('ALIR_DASHBOARD_PENUGASAN_TERLAMBAT_JAM', 2),
        'batas_laporan_mendesak_jam' => (int) env('ALIR_DASHBOARD_LAPORAN_MENDESAK_JAM', 3),
        'per_halaman' => (int) env('ALIR_DASHBOARD_PER_HALAMAN', 10),
    ],

    'ekspor' => [
        'batas_per_menit' => (int) env('ALIR_EKSPOR_PER_MENIT', 10),
        'baris_maks_pdf' => (int) env('ALIR_EKSPOR_BARIS_MAKS_PDF', 500),
    ],

    // FR-14: batas minimum nominal donasi (rupiah); donasi hanya lewat wishlist
    'donasi' => [
        'nominal_minimum' => (int) env('ALIR_DONASI_MINIMUM', 10000),
    ],

    // FR-29: batas radius layanan posko komunitas relawan (meter)
    'posko' => [
        'radius_min_m' => (int) env('ALIR_POSKO_RADIUS_MIN_M', 100),
        'radius_max_m' => (int) env('ALIR_POSKO_RADIUS_MAX_M', 10000),
    ],

    // F-09 Cuaca & Rob (BMKG): driver 'bmkg' atau 'fake' (untuk Dusk/pengujian terisolasi)
    'cuaca' => [
        'driver' => env('ALIR_CUACA_DRIVER', 'bmkg'),
        'bmkg_url' => env('ALIR_BMKG_CUACA_URL', 'https://api.bmkg.go.id/publik/prakiraan-cuaca'),
        'bmkg_maritim_url' => env('ALIR_BMKG_MARITIM_URL', 'https://maritim.bmkg.go.id/'),
        'maritim_pelabuhan_url' => env('ALIR_BMKG_MARITIM_PELABUHAN_URL', 'https://dataweb.bmkg.go.id/maritim/fisp/multi-api/pelabuhan'),
        'maritim_pelabuhan_kode' => env('ALIR_BMKG_PELABUHAN_KODE', 'XK018'),
        'maritim_rob_url' => env('ALIR_BMKG_MARITIM_ROB_URL', 'https://dataweb.bmkg.go.id/maritim/fisp/api/warning/banjirrob/banjirrob_combine.json'),
        'timeout_detik' => (int) env('ALIR_BMKG_TIMEOUT', 4),
        'cache_menit' => (int) env('ALIR_CUACA_CACHE_MENIT', 180),
    ],

    // F-09 Peta Publik (NFR-12 / NFR-13)
    'peta_publik' => [
        'presisi_desimal' => (int) env('ALIR_PETA_PUBLIK_PRESISI', 3),
        'batas_marker' => (int) env('ALIR_PETA_PUBLIK_BATAS', 300),
    ],

];
