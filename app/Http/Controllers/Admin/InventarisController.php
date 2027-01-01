<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class InventarisController extends Controller
{
    public function index(Request $request): View
    {
        $tab = 'daftar';
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'komunitas' => ['nullable', 'integer', 'exists:komunitas_relawan,id'],
            'status' => ['nullable', 'in:aman,menipis,kritis'],
        ]);

        $query = Inventaris::query()
            ->with('komunitasRelawan')
            ->withSum([
                'mutasiStok as jumlah_masuk' => fn ($query) => $query->where('jenis', 'masuk')->where('status_konfirmasi', 'dikonfirmasi'),
            ], 'jumlah')
            ->withSum([
                'mutasiStok as jumlah_keluar' => fn ($query) => $query->where('jenis', 'keluar')->where('status_konfirmasi', 'dikonfirmasi'),
            ], 'jumlah');

        $search = trim($filters['q'] ?? '');
        if ($search !== '') {
            $query->where('nama_barang', 'like', "%{$search}%");
        }
        if (filled($filters['komunitas'] ?? null)) {
            $query->where('komunitas_relawan_id', (int) $filters['komunitas']);
        }

        $semua = $query->orderBy('nama_barang')->get();
        $ringkasan = [
            'total_jenis' => $semua->count(),
            'aman' => $semua->where('level_stok', 'aman')->count(),
            'menipis' => $semua->where('level_stok', 'menipis')->count(),
            'kritis' => $semua->where('level_stok', 'kritis')->count(),
        ];

        $stokPerSatuan = [];
        foreach ($semua as $item) {
            if ($item->satuan_perlu_diperbarui) {
                continue;
            }
            $satuan = $item->satuan_tampilan;
            $stokPerSatuan[$satuan] = ($stokPerSatuan[$satuan] ?? 0) + $item->stok;
        }
        ksort($stokPerSatuan);

        $filtered = $semua;
        if (filled($filters['status'] ?? null)) {
            $filtered = $filtered->where('level_stok', $filters['status'])->values();
        }

        $perPage = 15;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $inventaris = new LengthAwarePaginator(
            $filtered->slice(($page - 1) * $perPage, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        $komunitas = KomunitasRelawan::query()->orderBy('nama')->get(['id', 'nama']);

        return view('admin.inventaris.index', compact(
            'inventaris',
            'ringkasan',
            'stokPerSatuan',
            'komunitas',
            'tab',
        ));
    }

    public function show(int $inventaris): View
    {
        $item = Inventaris::query()
            ->with('komunitasRelawan')
            ->withSum([
                'mutasiStok as jumlah_masuk' => fn ($query) => $query->where('jenis', 'masuk')->where('status_konfirmasi', 'dikonfirmasi'),
            ], 'jumlah')
            ->withSum([
                'mutasiStok as jumlah_keluar' => fn ($query) => $query->where('jenis', 'keluar')->where('status_konfirmasi', 'dikonfirmasi'),
            ], 'jumlah')
            ->findOrFail($inventaris);
        $mutasi = $item->mutasiStok()
            ->with('permintaanLogistik:id,kode_permintaan')
            ->latest('tanggal')
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('admin.inventaris.show', compact('item', 'mutasi'));
    }
}
