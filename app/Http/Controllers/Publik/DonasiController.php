<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Http\Requests\Publik\StoreDonasiRequest;
use App\Models\KomunitasRelawan;
use App\Models\RealisasiPembelian;
use App\Models\TransaksiDonasi;
use App\Models\WishlistDonasi;
use App\Services\DonasiService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DonasiController extends Controller
{
    public function index(): View
    {
        $wishlistModels = WishlistDonasi::query()
            ->with(['komunitasRelawan:id,nama'])
            ->withSum(['transaksiDonasi as dana_terkumpul_sum' => fn ($q) => $q->where('status_pembayaran', 'berhasil')], 'nominal')
            ->withSum(['alokasiDonasi as alokasi_umum_sum' => fn ($q) => $q->where('otomatis', false)], 'nominal')
            ->withCount(['transaksiDonasi as donasi_berhasil_count' => fn ($q) => $q->where('status_pembayaran', 'berhasil')])
            ->withCount(['alokasiDonasi as alokasi_umum_count' => fn ($q) => $q->where('otomatis', false)])
            ->where('status', 'aktif')
            ->orderByRaw("CASE urgensi WHEN 'kritis' THEN 0 WHEN 'mendesak' THEN 1 ELSE 2 END")
            ->latest('id')
            ->get();

        $fotoFallback = [
            'pangan' => 'sembako-bnpb.jpg',
            'sandang' => 'relawan-padang-2.jpg',
            'papan' => 'heli-bantuan.jpg',
        ];

        $wishlist = $wishlistModels->map(function (WishlistDonasi $w) use ($fotoFallback): array {
            $danaTerkumpul = (int) ($w->dana_terkumpul_sum ?? 0) + (int) ($w->alokasi_umum_sum ?? 0);
            $harga = max(1, (int) $w->harga_satuan);
            $terkumpulUnit = min((int) $w->target_jumlah, (int) floor($danaTerkumpul / $harga));
            $fotoUrl = filled($w->gambar_path) && Storage::disk('local')->exists($w->gambar_path)
                ? route('donasi.wishlist.gambar', $w)
                : asset('img/publik/'.($fotoFallback[$w->kategori] ?? 'sembako-bnpb.jpg'));

            return [
                'id' => $w->id,
                'nama' => $w->nama_barang,
                'foto_url' => $fotoUrl,
                'urgensi' => ucfirst($w->urgensi),
                'harga' => $harga,
                'target' => (int) $w->target_jumlah,
                'terkumpul' => $terkumpulUnit,
                'dana_terkumpul' => $danaTerkumpul,
                'target_dana' => $w->target_dana,
                'donatur_count' => (int) ($w->donasi_berhasil_count ?? 0) + (int) ($w->alokasi_umum_count ?? 0),
                'satuan' => $w->satuan,
                'oleh' => $w->komunitasRelawan?->nama ?? 'Komunitas Relawan',
                'kategori' => ucfirst($w->kategori),
                'tenggat' => $w->tenggat?->translatedFormat('d M Y'),
            ];
        })->values()->all();

        $donatur = TransaksiDonasi::query()
            ->with('wishlistDonasi:id,nama_barang,harga_satuan')
            ->where('status_pembayaran', 'berhasil')
            ->latest('waktu_bayar')
            ->latest('id')
            ->limit(12)
            ->get()
            ->map(function (TransaksiDonasi $t): array {
                $wl = $t->wishlistDonasi;
                $harga = max(1, (int) ($wl?->harga_satuan ?? $t->nominal));
                $jumlah = $wl ? max(1, (int) floor($t->nominal / $harga)) : 1;

                return [
                    'nama' => $t->namaTampil(),
                    'anonim' => (bool) $t->anonim,
                    'barang' => $wl ? $wl->nama_barang : 'Donasi Umum ALIR',
                    'jumlah' => $jumlah,
                    'nominal' => (int) $t->nominal,
                    'waktu' => ($t->waktu_bayar ?? $t->created_at)?->toIso8601String(),
                ];
            })->all();

        $danaMasuk = (int) TransaksiDonasi::query()->where('status_pembayaran', 'berhasil')->sum('nominal');
        $danaDialokasikan = (int) RealisasiPembelian::query()->sum(DB::raw('jumlah * harga_satuan'));
        $persenAlokasi = $danaMasuk > 0 ? min(100, (int) round(($danaDialokasikan / $danaMasuk) * 100)) : 0;

        $statistik = [
            'dana_masuk_jt' => round($danaMasuk / 1_000_000, 1),
            'dialokasikan_jt' => round($danaDialokasikan / 1_000_000, 1),
            'persen' => $persenAlokasi,
            'donatur' => TransaksiDonasi::query()->where('status_pembayaran', 'berhasil')->count(),
            'relawan' => (int) KomunitasRelawan::aktif()->sum('total_anggota'),
            'kebutuhan' => count($wishlist),
        ];

        $nominalMinimum = (int) config('alir.donasi.nominal_minimum', 10000);

        return view('donasi.index', compact('statistik', 'wishlist', 'donatur', 'nominalMinimum'));
    }

    public function store(StoreDonasiRequest $request, DonasiService $service): JsonResponse
    {
        try {
            $hasil = $service->buatTransaksi($request->validated());
        } catch (DomainException $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $transaksi = $hasil['transaksi'];

        return response()->json([
            'ok' => true,
            'id' => $transaksi->id,
            'order_id' => $transaksi->order_id,
            'status' => $transaksi->status_pembayaran,
            'status_label' => 'Menunggu Pembayaran',
            'snap_token' => $hasil['snap_token'],
            'redirect_url' => $hasil['redirect_url'],
            'client_key' => config('services.midtrans.client_key'),
            'is_production' => (bool) config('services.midtrans.is_production', false),
        ], 201);
    }

    public function gambar(WishlistDonasi $wishlist): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        $path = $wishlist->gambar_path;
        abort_if(blank($path) || ! $disk->exists($path), 404, 'Gambar tidak ditemukan.');

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };
        abort_if($mime === null, 404);

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}
