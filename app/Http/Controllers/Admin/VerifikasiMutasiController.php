<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KomunitasRelawan;
use App\Models\MutasiStok;
use App\Models\User;
use App\Notifications\MutasiStokNotification;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VerifikasiMutasiController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'komunitas' => ['nullable', 'integer', 'exists:komunitas_relawan,id'],
            'jenis' => ['nullable', 'in:masuk,keluar'],
            'status' => ['nullable', 'in:menunggu,dikonfirmasi,ditolak'],
        ]);
        if (! filled($filters['status'] ?? null)) {
            $filters['status'] = MutasiStok::STATUS_MENUNGGU;
        }

        return $this->renderIndex($request, $filters, 'verifikasi');
    }

    public function riwayat(Request $request): View
    {
        $filters = $request->validate([
            'komunitas' => ['nullable', 'integer', 'exists:komunitas_relawan,id'],
            'jenis' => ['nullable', 'in:masuk,keluar'],
        ]);

        return $this->renderIndex($request, $filters, 'riwayat');
    }

    private function renderIndex(Request $request, array $filters, string $tab): View
    {
        $query = MutasiStok::query()
            ->with(['inventaris.komunitasRelawan', 'pengonfirmasi'])
            ->latest('tanggal')
            ->latest('id');
        if (filled($filters['komunitas'] ?? null)) {
            $query->whereHas('inventaris', fn ($q) => $q->where('komunitas_relawan_id', (int) $filters['komunitas']));
        }
        if (filled($filters['jenis'] ?? null)) {
            $query->where('jenis', $filters['jenis']);
        }
        if ($tab === 'riwayat') {
            $query->whereIn('status_konfirmasi', [
                MutasiStok::STATUS_DIKONFIRMASI,
                MutasiStok::STATUS_DITOLAK,
            ]);
        } elseif (filled($filters['status'] ?? null)) {
            $query->where('status_konfirmasi', $filters['status']);
        }

        $mutasi = $query->paginate(15)->withQueryString();
        $komunitas = KomunitasRelawan::query()->orderBy('nama')->get(['id', 'nama']);

        return view('admin.verifikasi-mutasi.index', compact('mutasi', 'komunitas', 'tab'));
    }

    public function show(int $mutasi): View
    {
        $item = MutasiStok::query()
            ->with(['inventaris.komunitasRelawan', 'pengonfirmasi', 'permintaanLogistik'])
            ->findOrFail($mutasi);

        return view('admin.verifikasi-mutasi.show', compact('item'));
    }

    public function konfirmasi(Request $request, int $mutasi): RedirectResponse
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->isAdmin(), 403);
        $item = MutasiStok::findOrFail($mutasi);

        try {
            $item->konfirmasi($admin);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['mutasi' => $exception->getMessage()]);
        }

        $item->refresh()->load('inventaris');
        $item->inventaris->komunitasRelawan?->user?->notify(new MutasiStokNotification(
            $item,
            'dikonfirmasi',
            "Mutasi {$item->jenis} {$item->inventaris->nama_barang} telah dikonfirmasi Admin ALIR.",
        ));

        return redirect()
            ->route('admin.verifikasi-mutasi.show', $item)
            ->with('success', 'Mutasi stok berhasil dikonfirmasi.');
    }

    public function tolak(Request $request, int $mutasi): RedirectResponse
    {
        $data = $request->validate([
            'alasan_penolakan' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->isAdmin(), 403);
        $item = MutasiStok::findOrFail($mutasi);

        try {
            $item->tolak($admin, trim($data['alasan_penolakan']));
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['mutasi' => $exception->getMessage()]);
        }

        $item->refresh()->load('inventaris');
        $item->inventaris->komunitasRelawan?->user?->notify(new MutasiStokNotification(
            $item,
            'ditolak',
            "Mutasi {$item->jenis} {$item->inventaris->nama_barang} ditolak. Alasan: {$item->alasan_penolakan}",
        ));

        return redirect()
            ->route('admin.verifikasi-mutasi.show', $item)
            ->with('success', 'Mutasi stok ditolak dan komunitas telah diberi notifikasi.');
    }
}
