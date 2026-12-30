<?php

namespace App\Services;

use App\Enums\StatusLaporan;
use App\Models\Dokumentasi;
use App\Models\KomunitasRelawan;
use App\Models\LaporanBanjir;
use App\Models\NomorDarurat;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\WishlistDonasi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StatistikPublikService
{
    public const CACHE_KEY = 'alir.statistik_publik.v1';

    /**
     * Ringkasan statistik publik (cache singkat 1 menit) dari data nyata database.
     *
     * @return array<string, int>
     */
    public function ringkasan(): array
    {
        return Cache::remember(self::CACHE_KEY, now()->addMinute(), function (): array {
            $titikAktif = LaporanBanjir::query()
                ->whereIn('status', ['terverifikasi', 'ditugaskan', 'ditangani'])
                ->count();

            $jiwaTerdampak = (int) LaporanBanjir::query()
                ->whereIn('status', PetaPublikService::STATUS_TAMPIL)
                ->sum('jumlah_warga');

            $komunitasAktif = KomunitasRelawan::aktif()->count();
            $relawanBertugas = (int) KomunitasRelawan::aktif()->sum('total_anggota');

            $danaMasuk = (int) TransaksiDonasi::query()
                ->where('status_pembayaran', 'berhasil')
                ->sum('nominal');

            $danaDialokasikan = (int) RealisasiPembelian::query()
                ->sum(DB::raw('jumlah * harga_satuan'));

            return [
                'titik_aktif' => $titikAktif,
                'jiwa_terdampak' => $jiwaTerdampak,
                'komunitas_siaga' => $komunitasAktif,
                'relawan_bertugas' => $relawanBertugas,
                'dana_masuk' => $danaMasuk,
                'dana_dialokasikan' => $danaDialokasikan,
            ];
        });
    }

    /**
     * Feed laporan terverifikasi terbaru untuk hero card (tanpa kontak/kode/foto).
     *
     * @return array<int, array<string, mixed>>
     */
    public function feedLaporanTerbaru(int $limit = 4): array
    {
        $presisi = (int) config('alir.peta_publik.presisi_desimal', 3);

        return LaporanBanjir::query()
            ->select(['id', 'wilayah_id', 'severity', 'jumlah_warga', 'status', 'latitude', 'longitude', 'diverifikasi_pada', 'created_at'])
            ->with(['wilayah:id,nama_kelurahan'])
            ->whereIn('status', PetaPublikService::STATUS_TAMPIL)
            ->latest('diverifikasi_pada')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (LaporanBanjir $r) use ($presisi): array {
                $waktu = $r->diverifikasi_pada ?? $r->created_at;

                return [
                    'kelurahan' => $r->wilayah?->nama_kelurahan ?? 'Pekalongan',
                    'status' => $r->status,
                    'status_label' => StatusLaporan::labelDari($r->status),
                    'severity' => $r->severity,
                    'jumlah_warga' => (int) $r->jumlah_warga,
                    'latitude' => round((float) $r->latitude, $presisi),
                    'longitude' => round((float) $r->longitude, $presisi),
                    'waktu_relatif' => $waktu?->locale('id')->diffForHumans() ?? 'Baru saja',
                ];
            })
            ->all();
    }

    /**
     * Top 3 wishlist aktif untuk halaman beranda.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function wishlistPrioritas(int $limit = 3): Collection
    {
        return WishlistDonasi::query()
            ->with(['komunitasRelawan:id,nama'])
            ->withSum(['transaksiDonasi as dana_terkumpul_sum' => fn ($q) => $q->where('status_pembayaran', 'berhasil')], 'nominal')
            ->withSum(['alokasiDonasi as alokasi_umum_sum' => fn ($q) => $q->where('otomatis', false)], 'nominal')
            ->where('status', 'aktif')
            ->orderByRaw("CASE urgensi WHEN 'kritis' THEN 0 WHEN 'mendesak' THEN 1 ELSE 2 END")
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (WishlistDonasi $w): array {
                $targetDana = max(1, $w->harga_satuan * $w->target_jumlah);
                $terkumpul = (int) ($w->dana_terkumpul_sum ?? 0) + (int) ($w->alokasi_umum_sum ?? 0);
                $persen = min(100, (int) round(($terkumpul / $targetDana) * 100));

                return [
                    'id' => $w->id,
                    'nama' => $w->nama_barang,
                    'komunitas' => $w->komunitasRelawan?->nama ?? 'Komunitas Relawan',
                    'urgensi' => $w->urgensi,
                    'kategori' => $w->kategori,
                    'satuan' => $w->satuan,
                    'harga_satuan' => $w->harga_satuan,
                    'target_jumlah' => $w->target_jumlah,
                    'target_dana' => $targetDana,
                    'dana_terkumpul' => $terkumpul,
                    'persen' => $persen,
                ];
            });
    }

    /**
     * Dokumentasi aksi relawan yang sudah lolos moderasi admin.
     *
     * @return Collection<int, Dokumentasi>
     */
    public function galeriTerbaru(int $limit = 8): Collection
    {
        return Dokumentasi::query()
            ->disetujui()
            ->with(['komunitasRelawan:id,nama', 'laporanBanjir.wilayah:id,nama_kelurahan'])
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Daftar nomor darurat resmi aktif dari database (S7: tidak mengarang nomor).
     *
     * @return Collection<int, NomorDarurat>
     */
    public function nomorDarurat(): Collection
    {
        return NomorDarurat::query()
            ->where('is_aktif', true)
            ->orderBy('urutan')
            ->orderBy('id')
            ->get(['id', 'nama', 'nomor', 'keterangan']);
    }
}
