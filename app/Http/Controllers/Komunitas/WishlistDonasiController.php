<?php

namespace App\Http\Controllers\Komunitas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Komunitas\StoreRealisasiPembelianRequest;
use App\Http\Requests\Komunitas\StoreWishlistDonasiRequest;
use App\Http\Requests\Komunitas\UpdateWishlistDonasiRequest;
use App\Models\KomunitasRelawan;
use App\Models\RealisasiPembelian;
use App\Models\User;
use App\Models\WishlistDonasi;
use App\Services\WishlistDonasiService;
use App\Support\BatasUnggah;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class WishlistDonasiController extends Controller
{
    public function __construct(private readonly WishlistDonasiService $service) {}

    public function index(Request $request): View
    {
        $komunitas = $this->komunitas($request);
        Gate::authorize('viewAny', WishlistDonasi::class);

        $wishlist = $komunitas->wishlistDonasi()
            ->withSum(['transaksiDonasi as dana_terkumpul_sum' => fn ($q) => $q->where('status_pembayaran', 'berhasil')], 'nominal')
            ->withSum(['alokasiDonasi as alokasi_umum_sum' => fn ($q) => $q->where('otomatis', false)], 'nominal')
            ->withCount(['transaksiDonasi as donasi_berhasil_count' => fn ($q) => $q->where('status_pembayaran', 'berhasil')])
            ->withCount(['transaksiDonasi', 'alokasiDonasi', 'realisasiPembelian'])
            ->with(['realisasiPembelian:id,wishlist_donasi_id,jumlah,harga_satuan'])
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('komunitas.wishlist.index', compact('wishlist'));
    }

    public function create(Request $request): View
    {
        $this->komunitas($request);
        Gate::authorize('create', WishlistDonasi::class);

        return view('komunitas.wishlist.create', [
            'fotoMb' => BatasUnggah::mb(BatasUnggah::fotoKb()),
        ]);
    }

    public function store(StoreWishlistDonasiRequest $request): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $pelaku = $request->user();
        abort_unless($pelaku instanceof User, 403);

        try {
            $wishlist = $this->service->buat(
                $komunitas,
                $request->safe()->except('gambar'),
                $request->file('gambar'),
                $pelaku
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['harga_satuan' => $e->getMessage()]);
        }

        return redirect()
            ->route('komunitas.wishlist.show', $wishlist)
            ->with('success', 'Wishlist kebutuhan berhasil diposting.');
    }

    public function show(Request $request, WishlistDonasi $wishlist): View
    {
        $this->komunitas($request);
        Gate::authorize('view', $wishlist);

        $wishlist->load([
            'donasiBerhasil',
            'alokasiDonasi' => fn ($q) => $q->where('otomatis', false)->with('transaksiDonasi:id,order_id,nama,anonim,waktu_bayar')->latest('id'),
            'realisasiPembelian' => fn ($q) => $q->latest('tanggal')->latest('id'),
        ])->loadCount(['transaksiDonasi', 'alokasiDonasi', 'realisasiPembelian']);

        $danaTerkumpul = $wishlist->dana_terkumpul;
        $danaTerpakai = $wishlist->dana_terpakai;
        $sisaDana = max(0, $danaTerkumpul - $danaTerpakai);
        $fotoMb = BatasUnggah::mb(BatasUnggah::fotoKb());

        return view('komunitas.wishlist.show', compact(
            'wishlist',
            'danaTerkumpul',
            'danaTerpakai',
            'sisaDana',
            'fotoMb'
        ));
    }

    public function edit(Request $request, WishlistDonasi $wishlist): View
    {
        $this->komunitas($request);
        Gate::authorize('update', $wishlist);

        return view('komunitas.wishlist.edit', [
            'wishlist' => $wishlist,
            'fotoMb' => BatasUnggah::mb(BatasUnggah::fotoKb()),
        ]);
    }

    public function update(UpdateWishlistDonasiRequest $request, WishlistDonasi $wishlist): RedirectResponse
    {
        $this->komunitas($request);
        $pelaku = $request->user();
        abort_unless($pelaku instanceof User, 403);

        try {
            $wishlist = $this->service->ubah(
                $wishlist,
                $request->safe()->except('gambar'),
                $request->file('gambar'),
                $pelaku
            );
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('komunitas.wishlist.show', $wishlist)
            ->with('success', 'Wishlist kebutuhan berhasil diperbarui.');
    }

    public function tutup(Request $request, WishlistDonasi $wishlist): RedirectResponse
    {
        $this->komunitas($request);
        Gate::authorize('tutup', $wishlist);
        $pelaku = $request->user();
        abort_unless($pelaku instanceof User, 403);

        try {
            $this->service->tutup($wishlist, $pelaku);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('komunitas.wishlist.show', $wishlist)
            ->with('success', 'Wishlist berhasil ditutup.');
    }

    public function destroy(Request $request, WishlistDonasi $wishlist): RedirectResponse
    {
        $this->komunitas($request);
        Gate::authorize('delete', $wishlist);
        $pelaku = $request->user();
        abort_unless($pelaku instanceof User, 403);

        try {
            $this->service->hapus($wishlist, $pelaku);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('komunitas.wishlist.index')
            ->with('success', 'Wishlist berhasil dihapus.');
    }

    public function catatRealisasi(StoreRealisasiPembelianRequest $request, WishlistDonasi $wishlist): RedirectResponse
    {
        $this->komunitas($request);
        $pelaku = $request->user();
        abort_unless($pelaku instanceof User, 403);

        try {
            $this->service->catatRealisasi(
                $wishlist,
                $request->safe()->except('foto_nota'),
                $request->file('foto_nota'),
                $pelaku
            );
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['realisasi' => $e->getMessage()])->with('error', $e->getMessage());
        }

        return redirect()
            ->route('komunitas.wishlist.show', $wishlist)
            ->with('success', 'Realisasi pembelian dan foto nota berhasil dicatat.');
    }

    public function gambar(Request $request, WishlistDonasi $wishlist): BinaryFileResponse
    {
        $this->komunitas($request);
        Gate::authorize('view', $wishlist);

        return $this->kirimGambarPrivat($wishlist->gambar_path);
    }

    public function notaRealisasi(Request $request, WishlistDonasi $wishlist, RealisasiPembelian $realisasi): BinaryFileResponse
    {
        $this->komunitas($request);
        Gate::authorize('view', $wishlist);
        abort_unless((int) $realisasi->wishlist_donasi_id === (int) $wishlist->id, 404);

        return $this->kirimGambarPrivat($realisasi->foto_nota_path);
    }

    private function kirimGambarPrivat(?string $path): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_if(blank($path) || ! $disk->exists($path), 404, 'Berkas tidak ditemukan.');

        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            default => null,
        };
        abort_if($mime === null, 404, 'Format berkas tidak valid.');

        return response()->file($disk->path($path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    private function komunitas(Request $request): KomunitasRelawan
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $komunitas = $user->komunitasRelawan;
        abort_unless($komunitas instanceof KomunitasRelawan, 403);

        return $komunitas;
    }
}
