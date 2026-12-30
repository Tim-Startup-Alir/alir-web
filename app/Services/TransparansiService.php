<?php

namespace App\Services;

use App\Enums\StatusLaporan;
use App\Models\DistribusiBantuan;
use App\Models\LaporanBanjir;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\Wilayah;
use App\Models\WishlistDonasi;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TransparansiService
{
    public const CACHE_KEY_RINGKASAN = 'alir.transparansi.ringkasan.v1';

    /**
     * Agregat keuangan & penyaluran publik (cache singkat 2 menit).
     * Hanya menghitung transaksi donasi berstatus 'berhasil'.
     *
     * @return array<string, int>
     */
    public function ringkasan(): array
    {
        return Cache::remember(self::CACHE_KEY_RINGKASAN, now()->addMinutes(2), function (): array {
            $danaMasuk = (int) TransaksiDonasi::query()
                ->where('status_pembayaran', 'berhasil')
                ->sum('nominal');

            $danaDibelanjakan = (int) RealisasiPembelian::query()
                ->sum(DB::raw('jumlah * harga_satuan'));

            $totalDonatur = TransaksiDonasi::query()
                ->where('status_pembayaran', 'berhasil')
                ->count();

            $totalBarangTersalur = (int) DistribusiBantuan::query()->sum('jumlah');

            return [
                'dana_masuk' => $danaMasuk,
                'dana_dibelanjakan' => $danaDibelanjakan,
                'saldo_siap_belanja' => max(0, $danaMasuk - $danaDibelanjakan),
                'total_donatur' => $totalDonatur,
                'total_barang_tersalur' => $totalBarangTersalur,
            ];
        });
    }

    /**
     * Data untuk grafik Chart.js (donasi vs belanja per wishlist & sebaran laporan per kelurahan/status).
     *
     * @return array<string, mixed>
     */
    public function dataGrafik(): array
    {
        $ringkasan = $this->ringkasan();

        $perWishlist = WishlistDonasi::query()
            ->select(['id', 'nama_barang'])
            ->withSum(['transaksiDonasi as masuk_sum' => fn ($q) => $q->where('status_pembayaran', 'berhasil')], 'nominal')
            ->withSum(['alokasiDonasi as alokasi_sum' => fn ($q) => $q->where('otomatis', false)], 'nominal')
            ->get()
            ->map(function (WishlistDonasi $w): array {
                $belanja = (int) $w->realisasiPembelian()->sum(DB::raw('jumlah * harga_satuan'));

                return [
                    'nama' => $w->nama_barang,
                    'masuk' => (int) ($w->masuk_sum ?? 0) + (int) ($w->alokasi_sum ?? 0),
                    'belanja' => $belanja,
                ];
            })
            ->filter(fn (array $x) => $x['masuk'] > 0 || $x['belanja'] > 0)
            ->take(6)
            ->values();

        if ($perWishlist->isEmpty()) {
            $keuanganLabels = ['Dana Masuk', 'Dana Dibelanjakan', 'Saldo Siap Belanja'];
            $keuanganMasuk = [$ringkasan['dana_masuk'], 0, 0];
            $keuanganBelanja = [0, $ringkasan['dana_dibelanjakan'], $ringkasan['saldo_siap_belanja']];
        } else {
            $keuanganLabels = $perWishlist->pluck('nama')->all();
            $keuanganMasuk = $perWishlist->pluck('masuk')->all();
            $keuanganBelanja = $perWishlist->pluck('belanja')->all();
        }

        $wilayah = Wilayah::aktif()->orderBy('nama_kelurahan')->get(['id', 'nama_kelurahan']);
        $counts = LaporanBanjir::query()
            ->selectRaw('wilayah_id, status, COUNT(*) as total')
            ->whereIn('status', PetaPublikService::STATUS_TAMPIL)
            ->groupBy('wilayah_id', 'status')
            ->get();

        $statusSeries = [];
        foreach (PetaPublikService::STATUS_TAMPIL as $st) {
            $statusSeries[] = [
                'status' => $st,
                'label' => StatusLaporan::labelDari($st),
                'data' => $wilayah->map(function (Wilayah $w) use ($counts, $st): int {
                    $hit = $counts->first(fn ($c) => (int) $c->wilayah_id === $w->id && $c->status === $st);

                    return (int) ($hit->total ?? 0);
                })->all(),
            ];
        }

        return [
            'keuangan' => [
                'labels' => $keuanganLabels,
                'masuk' => $keuanganMasuk,
                'belanja' => $keuanganBelanja,
            ],
            'sebaran' => [
                'labels' => $wilayah->pluck('nama_kelurahan')->all(),
                'series' => $statusSeries,
            ],
        ];
    }

    /**
     * Batch distribusi terbaru untuk timeline interaktif di Landing Page (#transparansi).
     *
     * @return array<int, array<string, mixed>>
     */
    public function batchTerbaru(int $limit = 6): array
    {
        $presisi = (int) config('alir.peta_publik.presisi_desimal', 3);

        return DistribusiBantuan::query()
            ->with([
                'realisasiPembelian:id,wishlist_donasi_id,nama_barang,jumlah,harga_satuan,vendor,nomor_invoice,tanggal',
                'realisasiPembelian.wishlistDonasi:id,nama_barang',
                'komunitasRelawan:id,nama',
                'posko:id,nama,latitude,longitude',
                'laporanBanjir:id,wilayah_id,latitude,longitude,severity,status',
                'laporanBanjir.wilayah:id,nama_kelurahan',
                'dokumentasi' => fn ($q) => $q->disetujui()->latest('id'),
            ])
            ->latest('tanggal')
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(function (DistribusiBantuan $d) use ($presisi): array {
                $doc = $d->dokumentasi->first();
                $latSumber = $d->laporanBanjir?->latitude ?? $d->posko?->latitude;
                $lngSumber = $d->laporanBanjir?->longitude ?? $d->posko?->longitude;
                $lokasi = $d->laporanBanjir?->wilayah?->nama_kelurahan
                    ? 'Kel. '.$d->laporanBanjir->wilayah->nama_kelurahan
                    : ($d->posko?->nama ?? 'Wilayah cakupan ALIR');

                return [
                    'kode_batch' => 'DST-'.str_pad((string) $d->id, 4, '0', STR_PAD_LEFT),
                    'item' => $d->item,
                    'jumlah' => $d->jumlah,
                    'tanggal' => $d->tanggal?->locale('id')->isoFormat('D MMM YYYY') ?? '-',
                    'komunitas' => $d->komunitasRelawan?->nama ?? 'Komunitas Relawan',
                    'lokasi' => $lokasi,
                    'latitude' => $latSumber !== null ? round((float) $latSumber, $presisi) : null,
                    'longitude' => $lngSumber !== null ? round((float) $lngSumber, $presisi) : null,
                    'wishlist' => $d->realisasiPembelian?->wishlistDonasi?->nama_barang,
                    'vendor' => $d->realisasiPembelian?->vendor,
                    'invoice' => $d->realisasiPembelian?->nomor_invoice,
                    'dokumentasi_ada' => $doc !== null,
                    'dokumentasi_url' => $doc ? route('galeri.media', $doc) : null,
                    'dokumentasi_ket' => $doc?->keterangan,
                    'is_video' => $doc?->isVideo() ?? false,
                ];
            })
            ->all();
    }

    /**
     * Daftar penyaluran ber-pagination (NFR-06) untuk Dashboard Transparansi.
     */
    public function daftarPenyaluran(int $perPage = 10): LengthAwarePaginator
    {
        return DistribusiBantuan::query()
            ->with([
                'komunitasRelawan:id,nama',
                'posko:id,nama,latitude,longitude',
                'laporanBanjir:id,wilayah_id,severity,status,latitude,longitude',
                'laporanBanjir.wilayah:id,nama_kelurahan',
                'realisasiPembelian:id,wishlist_donasi_id,nama_barang,vendor,nomor_invoice',
                'realisasiPembelian.wishlistDonasi:id,nama_barang',
                'dokumentasi' => fn ($q) => $q->disetujui()->latest('id'),
            ])
            ->latest('tanggal')
            ->latest('id')
            ->paginate($perPage);
    }

    /**
     * Daftar wishlist untuk dropdown/penelusuran donasi sampai penyaluran (PBI-9.3).
     *
     * @return \Illuminate\Support\Collection<int, WishlistDonasi>
     */
    public function daftarWishlist(): \Illuminate\Support\Collection
    {
        return WishlistDonasi::query()
            ->with(['komunitasRelawan:id,nama'])
            ->withSum(['transaksiDonasi as dana_terkumpul_sum' => fn ($q) => $q->where('status_pembayaran', 'berhasil')], 'nominal')
            ->withSum(['alokasiDonasi as alokasi_umum_sum' => fn ($q) => $q->where('otomatis', false)], 'nominal')
            ->latest('id')
            ->get();
    }

    /**
     * Menelusuri 1 wishlist dari donasi berhasil -> realisasi pembelian -> distribusi ke lokasi laporan/posko (NFR-09, NFR-12).
     *
     * @return array<string, mixed>
     */
    public function telusuriWishlist(WishlistDonasi $wishlist): array
    {
        $presisi = (int) config('alir.peta_publik.presisi_desimal', 3);

        $wishlist->load([
            'komunitasRelawan:id,nama',
            'realisasiPembelian' => fn ($q) => $q->latest('tanggal')->latest('id'),
            'realisasiPembelian.distribusiBantuan' => fn ($q) => $q->latest('tanggal')->latest('id'),
            'realisasiPembelian.distribusiBantuan.komunitasRelawan:id,nama',
            'realisasiPembelian.distribusiBantuan.posko:id,nama,latitude,longitude',
            'realisasiPembelian.distribusiBantuan.laporanBanjir:id,wilayah_id,severity,status,latitude,longitude',
            'realisasiPembelian.distribusiBantuan.laporanBanjir.wilayah:id,nama_kelurahan',
            'realisasiPembelian.distribusiBantuan.dokumentasi' => fn ($q) => $q->disetujui()->latest('id'),
        ]);

        // NFR-09: Donatur anonim tampil 'Anonim', tanpa info kontak pribadi
        $donasi = $wishlist->donasiBerhasil()
            ->select(['id', 'wishlist_donasi_id', 'nama', 'nominal', 'anonim', 'metode_pembayaran', 'waktu_bayar'])
            ->limit(25)
            ->get()
            ->map(fn (TransaksiDonasi $t): array => [
                'nama' => $t->namaTampil(),
                'nominal' => $t->nominal,
                'metode' => $t->metode_pembayaran ?? '-',
                'waktu' => $t->waktu_bayar?->locale('id')->isoFormat('D MMM YYYY, H.mm') ?? '-',
            ])
            ->all();

        $danaMasuk = $wishlist->hitungDanaTerkumpul();
        $danaBelanja = (int) $wishlist->realisasiPembelian->sum(fn (RealisasiPembelian $r) => $r->jumlah * $r->harga_satuan);

        $pembelian = $wishlist->realisasiPembelian->map(function (RealisasiPembelian $r) use ($presisi): array {
            return [
                'nama_barang' => $r->nama_barang,
                'jumlah' => $r->jumlah,
                'harga_satuan' => $r->harga_satuan,
                'total' => $r->jumlah * $r->harga_satuan,
                'vendor' => $r->vendor,
                'nomor_invoice' => $r->nomor_invoice,
                'tanggal' => $r->tanggal?->locale('id')->isoFormat('D MMM YYYY') ?? '-',
                'distribusi' => $r->distribusiBantuan->map(function (DistribusiBantuan $d) use ($presisi): array {
                    $lat = $d->laporanBanjir?->latitude ?? $d->posko?->latitude;
                    $lng = $d->laporanBanjir?->longitude ?? $d->posko?->longitude;
                    $doc = $d->dokumentasi->first();

                    return [
                        'item' => $d->item,
                        'jumlah' => $d->jumlah,
                        'tanggal' => $d->tanggal?->locale('id')->isoFormat('D MMM YYYY') ?? '-',
                        'komunitas' => $d->komunitasRelawan?->nama ?? '-',
                        'lokasi' => $d->laporanBanjir?->wilayah?->nama_kelurahan
                            ? 'Titik Laporan Kel. '.$d->laporanBanjir->wilayah->nama_kelurahan
                            : ($d->posko?->nama ?? '-'),
                        'latitude' => $lat !== null ? round((float) $lat, $presisi) : null,
                        'longitude' => $lng !== null ? round((float) $lng, $presisi) : null,
                        'dokumentasi_url' => $doc ? route('galeri.media', $doc) : null,
                    ];
                })->all(),
            ];
        })->all();

        return [
            'wishlist' => $wishlist,
            'dana_masuk' => $danaMasuk,
            'dana_belanja' => $danaBelanja,
            'donasi' => $donasi,
            'pembelian' => $pembelian,
        ];
    }
}
