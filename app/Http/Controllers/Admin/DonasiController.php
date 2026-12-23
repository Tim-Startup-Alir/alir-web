<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAlokasiDonasiRequest;
use App\Models\AuditLog;
use App\Models\TransaksiDonasi;
use App\Models\User;
use App\Models\WishlistDonasi;
use App\Services\AlokasiDonasiService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DonasiController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:pending,berhasil,gagal,kedaluwarsa'],
            'jenis' => ['nullable', 'in:wishlist,umum'],
        ]);

        $transaksi = TransaksiDonasi::query()
            ->with(['wishlistDonasi.komunitasRelawan:id,nama', 'alokasiDonasi.wishlistDonasi:id,nama_barang'])
            ->withSum('alokasiDonasi as total_teralokasi_sum', 'nominal')
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status_pembayaran', $filters['status']))
            ->when(($filters['jenis'] ?? null) === 'wishlist', fn ($q) => $q->whereNotNull('wishlist_donasi_id'))
            ->when(($filters['jenis'] ?? null) === 'umum', fn ($q) => $q->whereNull('wishlist_donasi_id'))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $donasiUmumBerhasil = TransaksiDonasi::query()
            ->whereNull('wishlist_donasi_id')
            ->where('status_pembayaran', 'berhasil')
            ->withSum('alokasiDonasi as total_teralokasi_sum', 'nominal')
            ->get();

        $sisaUmumBelumDialokasikan = $donasiUmumBerhasil->sum(
            fn (TransaksiDonasi $t) => max(0, (int) $t->nominal - (int) ($t->total_teralokasi_sum ?? 0))
        );

        $ringkasan = [
            'berhasil' => (int) TransaksiDonasi::where('status_pembayaran', 'berhasil')->sum('nominal'),
            'pending' => TransaksiDonasi::where('status_pembayaran', 'pending')->count(),
            'gagal_kedaluwarsa' => TransaksiDonasi::whereIn('status_pembayaran', ['gagal', 'kedaluwarsa'])->count(),
            'sisa_umum' => $sisaUmumBelumDialokasikan,
        ];

        $wishlistTujuan = WishlistDonasi::query()
            ->with('komunitasRelawan:id,nama')
            ->where('status', '!=', 'ditutup')
            ->orderByRaw("CASE urgensi WHEN 'kritis' THEN 0 WHEN 'mendesak' THEN 1 ELSE 2 END")
            ->latest('id')
            ->get();

        $webhookTidakValid = AuditLog::query()
            ->whereIn('aksi', ['donasi.webhook_tidak_valid', 'donasi.webhook_nominal_tidak_cocok'])
            ->latest('waktu')
            ->limit(5)
            ->get();

        return view('admin.donasi.index', compact(
            'transaksi',
            'ringkasan',
            'wishlistTujuan',
            'webhookTidakValid',
            'filters'
        ));
    }

    public function alokasi(
        StoreAlokasiDonasiRequest $request,
        TransaksiDonasi $transaksi,
        AlokasiDonasiService $service
    ): RedirectResponse {
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        $wishlist = WishlistDonasi::findOrFail((int) $request->validated('wishlist_donasi_id'));

        try {
            $service->alokasikan(
                $transaksi,
                $wishlist,
                (int) $request->validated('nominal'),
                $request->validated('catatan'),
                $admin
            );
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('admin.donasi.index')
            ->with('success', "Alokasi donasi {$transaksi->order_id} ke {$wishlist->nama_barang} berhasil disimpan.");
    }
}
