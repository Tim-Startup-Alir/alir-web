<?php

namespace App\Http\Controllers\Komunitas;

use App\Http\Controllers\Controller;
use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use App\Models\MutasiStok;
use App\Models\User;
use App\Notifications\MutasiStokNotification;
use App\Services\MutasiStokService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventarisController extends Controller
{
    public function index(Request $request): View
    {
        $komunitas = $this->komunitas($request);
        $agregatStok = static fn ($query, string $jenis) => $query
            ->where('jenis', $jenis)
            ->where('status_konfirmasi', 'dikonfirmasi');
        $semuaInventaris = $komunitas->inventaris()
            ->withSum(['mutasiStok as jumlah_masuk' => fn ($query) => $agregatStok($query, 'masuk')], 'jumlah')
            ->withSum(['mutasiStok as jumlah_keluar' => fn ($query) => $agregatStok($query, 'keluar')], 'jumlah')
            ->get();
        $ringkasan = [
            'aman' => $semuaInventaris->where('level_stok', 'aman')->count(),
            'menipis' => $semuaInventaris->where('level_stok', 'menipis')->count(),
            'kritis' => $semuaInventaris->where('level_stok', 'kritis')->count(),
        ];
        $inventaris = $komunitas->inventaris()
            ->withSum(['mutasiStok as jumlah_masuk' => fn ($query) => $agregatStok($query, 'masuk')], 'jumlah')
            ->withSum(['mutasiStok as jumlah_keluar' => fn ($query) => $agregatStok($query, 'keluar')], 'jumlah')
            ->orderBy('nama_barang')
            ->paginate(10)
            ->withQueryString();
        $perubahanTerbaru = MutasiStok::query()
            ->whereHas('inventaris', fn ($query) => $query->where('komunitas_relawan_id', $komunitas->id))
            ->with('inventaris:id,nama_barang,satuan')
            ->latest('tanggal')
            ->latest('id')
            ->limit(6)
            ->get();

        return view('komunitas.inventaris.index', compact('inventaris', 'ringkasan', 'perubahanTerbaru'));
    }

    public function create(Request $request): View
    {
        $this->komunitas($request);

        return view('komunitas.inventaris.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $data = $this->validasiInventaris($request, $komunitas);
        $inventaris = $komunitas->inventaris()->create($data);

        return redirect()
            ->route('komunitas.inventaris.show', $inventaris)
            ->with('success', 'Item inventaris berhasil ditambahkan.');
    }

    public function show(Request $request, int $inventaris): View
    {
        $item = $this->milikKomunitas($request, $inventaris);
        $mutasi = $item->mutasiStok()->latest('tanggal')->latest('id')->paginate(10);

        return view('komunitas.inventaris.show', compact('item', 'mutasi'));
    }

    public function edit(Request $request, int $inventaris): View
    {
        $item = $this->milikKomunitas($request, $inventaris);

        return view('komunitas.inventaris.edit', compact('item'));
    }

    public function update(Request $request, int $inventaris): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $item = $this->milikKomunitas($request, $inventaris);
        Gate::forUser($request->user())->authorize('update', $item);
        $item->update($this->validasiInventaris($request, $komunitas, $item->id));

        return redirect()
            ->route('komunitas.inventaris.show', $item)
            ->with('success', 'Data item inventaris berhasil diperbarui.');
    }

    public function destroy(Request $request, int $inventaris): RedirectResponse
    {
        $item = $this->milikKomunitas($request, $inventaris);
        Gate::forUser($request->user())->authorize('delete', $item);

        $berhasilDihapus = DB::transaction(function () use ($item): bool {
            $terkunci = Inventaris::query()
                ->where('komunitas_relawan_id', $item->komunitas_relawan_id)
                ->lockForUpdate()
                ->findOrFail($item->id);

            if ($terkunci->mutasiStok()->exists() || $terkunci->detailPermintaan()->exists()) {
                return false;
            }

            $terkunci->delete();

            return true;
        });

        if (! $berhasilDihapus) {
            return back()->with('error', 'Item tidak dapat dihapus karena sudah memiliki riwayat mutasi atau permintaan logistik.');
        }

        return redirect()
            ->route('komunitas.inventaris.index')
            ->with('success', 'Item inventaris berhasil dihapus.');
    }

    public function formMutasi(Request $request, int $inventaris, string $jenis): View
    {
        abort_unless(in_array($jenis, ['masuk', 'keluar'], true), 404);
        $item = $this->milikKomunitas($request, $inventaris);
        Gate::forUser($request->user())->authorize('update', $item);
        $idempotencyKey = (string) Str::uuid();

        return view('komunitas.inventaris.mutasi', compact('item', 'jenis', 'idempotencyKey'));
    }

    public function storeMutasi(
        Request $request,
        int $inventaris,
        string $jenis,
        MutasiStokService $service
    ): RedirectResponse {
        abort_unless(in_array($jenis, ['masuk', 'keluar'], true), 404);
        $komunitas = $this->komunitas($request);
        $item = $this->milikKomunitas($request, $inventaris);
        Gate::forUser($request->user())->authorize('update', $item);
        $data = $request->validate([
            'keterangan' => ['required', 'string', 'max:255'],
            'jumlah' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'tanggal' => ['required', 'date'],
            'idempotency_key' => ['required', 'uuid'],
        ], [
            'keterangan.required' => $jenis === 'masuk'
                ? 'Sumber barang wajib diisi.'
                : 'Tujuan barang wajib diisi.',
            'jumlah.min' => 'Jumlah mutasi harus lebih dari nol.',
        ]);

        $mutasi = $service->catat(
            $item,
            $komunitas,
            $jenis,
            (int) $data['jumlah'],
            $data['keterangan'],
            $data['tanggal'],
            $data['idempotency_key']
        );
        if ($mutasi->status_konfirmasi === MutasiStok::STATUS_MENUNGGU) {
            User::query()->where('role', User::ROLE_ADMIN)->get()
                ->each(fn (User $admin) => $admin->notify(new MutasiStokNotification(
                    $mutasi,
                    'menunggu',
                    "Mutasi {$jenis} {$item->nama_barang} menunggu konfirmasi Admin ALIR.",
                )));
        }

        return redirect()
            ->route('komunitas.inventaris.show', $item)
            ->with('success', 'Mutasi stok '.($jenis === 'masuk' ? 'masuk' : 'keluar').' berhasil dicatat.');
    }

    private function komunitas(Request $request): KomunitasRelawan
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $komunitas = $user->komunitasRelawan;
        abort_unless($komunitas instanceof KomunitasRelawan, 403);

        return $komunitas;
    }

    private function milikKomunitas(Request $request, int $id): Inventaris
    {
        $komunitas = $this->komunitas($request);
        $item = $komunitas->inventaris()->findOrFail($id);
        Gate::forUser($request->user())->authorize('view', $item);

        return $item;
    }

    /**
     * @return array{nama_barang: string, kategori: string, satuan: string, stok_minimum: int}
     */
    private function validasiInventaris(Request $request, KomunitasRelawan $komunitas, ?int $inventarisId = null): array
    {
        $user = $request->user();
        abort_unless($user instanceof User && Gate::forUser($user)->allows('viewAny', Inventaris::class), 403);

        $namaUnik = Rule::unique('inventaris', 'nama_barang')
            ->where('komunitas_relawan_id', $komunitas->id);
        if ($inventarisId !== null) {
            $namaUnik->ignore($inventarisId);
        }

        return $request->validate([
            'nama_barang' => [
                'required',
                'string',
                'max:255',
                $namaUnik,
            ],
            'kategori' => ['required', 'in:pangan,sandang,papan,kesehatan,peralatan'],
            'satuan' => [
                'required',
                'string',
                'max:30',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($attribute === 'satuan' && is_string($value) && preg_match('/\d/', $value) === 1) {
                        $fail('Satuan harus berupa nama unit tanpa angka, misalnya pcs, paket, dus, kg, atau liter.');
                    }
                },
            ],
            'stok_minimum' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ], [
            'nama_barang.unique' => 'Nama item tersebut sudah digunakan pada inventaris komunitas Anda.',
            'stok_minimum.min' => 'Batas stok minimum tidak boleh kurang dari nol.',
        ]);
    }
}
