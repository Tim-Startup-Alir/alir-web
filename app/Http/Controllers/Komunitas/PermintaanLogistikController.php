<?php

namespace App\Http\Controllers\Komunitas;

use App\Http\Controllers\Controller;
use App\Models\Inventaris;
use App\Models\KomunitasRelawan;
use App\Models\Penugasan;
use App\Models\PermintaanLogistik;
use App\Models\User;
use App\Notifications\PermintaanLogistikNotification;
use App\Services\MutasiStokService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class PermintaanLogistikController extends Controller
{
    public function index(Request $request): View
    {
        $komunitas = $this->komunitas($request);
        $permintaan = $komunitas->permintaanLogistik()
            ->with(['penugasan.laporanBanjir.wilayah', 'detail.inventaris'])
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('komunitas.permintaan-logistik.index', compact('permintaan'));
    }

    public function create(Request $request): View
    {
        $komunitas = $this->komunitas($request);
        [$penugasan, $inventaris] = $this->opsiForm($komunitas);
        $permintaan = null;

        return view('komunitas.permintaan-logistik.create', compact('penugasan', 'inventaris', 'permintaan'));
    }

    public function store(Request $request): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $data = $this->validasiDataForm($request);
        $ajukan = $data['intent'] === 'ajukan';

        $permintaan = DB::transaction(function () use ($komunitas, $data, $ajukan): PermintaanLogistik {
            $tugas = $this->penugasanMilikKomunitas($komunitas, (int) $data['penugasan_id'], true);
            $inventaris = $this->inventarisTerpilih($komunitas, $data['items'], true);
            if ($ajukan) {
                $this->pastikanStokCukupUntukPengajuan($inventaris, $data['items']);
            }

            $permintaan = $komunitas->permintaanLogistik()->create([
                'penugasan_id' => $tugas->id,
                'status' => $ajukan ? 'diajukan' : 'draft',
                'diajukan_pada' => $ajukan ? now() : null,
                'keterangan' => $data['keterangan'] ?? null,
            ]);
            $this->simpanDetail($permintaan, $data['items']);

            if ($ajukan) {
                $this->beritahuAdmin(
                    $permintaan,
                    'diajukan',
                    "Permintaan logistik {$permintaan->kode_permintaan} menunggu peninjauan."
                );
            }

            return $permintaan;
        });

        return redirect()
            ->route('komunitas.permintaan-logistik.show', $permintaan)
            ->with('success', $ajukan
                ? 'Permintaan logistik berhasil diajukan. Tim Startup ALIR akan meninjau permintaan Anda.'
                : 'Draft permintaan logistik berhasil disimpan.');
    }

    public function edit(Request $request, int $permintaan): View
    {
        $item = $this->permintaanMilikKomunitas($request, $permintaan);
        abort_unless($item->status === 'draft', 404);
        $item->load(['detail.inventaris', 'penugasan.laporanBanjir.wilayah']);
        [$penugasan, $inventaris] = $this->opsiForm($item->komunitasRelawan);
        if ($item->penugasan instanceof Penugasan
            && (int) $item->penugasan->komunitas_relawan_id === (int) $item->komunitas_relawan_id) {
            $penugasan->push($item->penugasan);
        }
        $inventaris->push(...$item->detail
            ->pluck('inventaris')
            ->filter(fn ($barang) => $barang instanceof Inventaris
                && (int) $barang->komunitas_relawan_id === (int) $item->komunitas_relawan_id)
            ->all());
        $penugasan = $penugasan->unique('id')->values();
        $inventaris = $inventaris->unique('id')->sortBy('nama_barang')->values();
        $permintaan = $item;

        return view('komunitas.permintaan-logistik.create', compact('penugasan', 'inventaris', 'permintaan'));
    }

    public function update(Request $request, int $permintaan): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $data = $this->validasiDataForm($request);
        $ajukan = $data['intent'] === 'ajukan';

        $item = DB::transaction(function () use ($komunitas, $permintaan, $data, $ajukan): PermintaanLogistik {
            $item = $komunitas->permintaanLogistik()->lockForUpdate()->findOrFail($permintaan);
            if ($item->status !== 'draft') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Hanya draft yang dapat diubah atau diajukan.',
                ]);
            }

            $tugas = $ajukan
                ? $this->penugasanMilikKomunitas($komunitas, (int) $data['penugasan_id'], true)
                : $this->penugasanUntukDraft(
                    $komunitas,
                    (int) $data['penugasan_id'],
                    (int) $item->penugasan_id,
                    true
                );
            $inventaris = $this->inventarisTerpilih($komunitas, $data['items'], true);
            if ($ajukan) {
                $this->pastikanStokCukupUntukPengajuan($inventaris, $data['items']);
            }

            $item->update([
                'penugasan_id' => $tugas->id,
                'keterangan' => $data['keterangan'] ?? null,
                'status' => $ajukan ? 'diajukan' : 'draft',
                'diajukan_pada' => $ajukan ? now() : null,
            ]);
            $this->simpanDetail($item, $data['items']);

            if ($ajukan) {
                $this->beritahuAdmin(
                    $item,
                    'diajukan',
                    "Permintaan logistik {$item->kode_permintaan} diajukan dan menunggu peninjauan."
                );
            }

            return $item;
        });

        return redirect()
            ->route('komunitas.permintaan-logistik.show', $item)
            ->with('success', $ajukan
                ? 'Draft berhasil diajukan. Tim Startup ALIR akan meninjau permintaan Anda.'
                : 'Perubahan draft berhasil disimpan.');
    }

    public function submit(Request $request, int $permintaan): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $item = DB::transaction(function () use ($komunitas, $permintaan): PermintaanLogistik {
            $item = $komunitas->permintaanLogistik()->lockForUpdate()->with('detail')->findOrFail($permintaan);
            if ($item->status !== 'draft') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Hanya draft yang dapat diajukan.',
                ]);
            }

            $this->penugasanMilikKomunitas($komunitas, (int) $item->penugasan_id, true);
            $items = $item->detail->map(fn ($detail) => [
                'inventaris_id' => (int) $detail->inventaris_id,
                'jumlah_diminta' => (int) $detail->jumlah_diminta,
            ])->all();
            if ($items === []) {
                throw ValidationException::withMessages([
                    'permintaan' => 'Tambahkan minimal satu barang sebelum mengajukan permintaan.',
                ]);
            }
            $inventaris = $this->inventarisTerpilih($komunitas, $items, true);
            $this->pastikanStokCukupUntukPengajuan($inventaris, $items, true);

            $item->update(['status' => 'diajukan', 'diajukan_pada' => now()]);
            $this->beritahuAdmin(
                $item,
                'diajukan',
                "Permintaan logistik {$item->kode_permintaan} diajukan dan menunggu peninjauan."
            );

            return $item;
        });

        return redirect()
            ->route('komunitas.permintaan-logistik.show', $item)
            ->with('success', 'Permintaan logistik berhasil diajukan. Tim Startup ALIR akan meninjau permintaan Anda.');
    }

    public function show(Request $request, int $permintaan): View
    {
        $item = $this->permintaanMilikKomunitas($request, $permintaan);
        $item->load(['komunitasRelawan', 'penugasan.laporanBanjir.wilayah', 'detail.inventaris']);

        return view('komunitas.permintaan-logistik.show', ['permintaan' => $item]);
    }

    public function cancel(Request $request, int $permintaan): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $item = DB::transaction(function () use ($komunitas, $permintaan): PermintaanLogistik {
            $item = $komunitas->permintaanLogistik()->lockForUpdate()->findOrFail($permintaan);
            if ($item->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Permintaan hanya dapat dibatalkan sebelum diproses Tim Startup ALIR.',
                ]);
            }

            $item->update(['status' => 'dibatalkan']);
            $this->beritahuAdmin(
                $item,
                'dibatalkan',
                "Permintaan logistik {$item->kode_permintaan} dibatalkan oleh komunitas."
            );

            return $item;
        });

        return redirect()
            ->route('komunitas.permintaan-logistik.show', $item)
            ->with('success', 'Permintaan logistik berhasil dibatalkan.');
    }

    public function revertToDraft(Request $request, int $permintaan): RedirectResponse
    {
        $komunitas = $this->komunitas($request);
        $item = DB::transaction(function () use ($komunitas, $permintaan): PermintaanLogistik {
            $item = $komunitas->permintaanLogistik()->lockForUpdate()->findOrFail($permintaan);
            if ($item->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Hanya pengajuan yang belum diproses admin yang dapat dikembalikan ke draft.',
                ]);
            }

            $item->update(['status' => 'draft', 'diajukan_pada' => null]);
            $this->beritahuAdmin(
                $item,
                'ditarik',
                "Permintaan logistik {$item->kode_permintaan} ditarik oleh komunitas untuk direvisi."
            );

            return $item;
        });

        return redirect()
            ->route('komunitas.permintaan-logistik.show', $item)
            ->with('success', 'Pengajuan dikembalikan ke draft. Data tetap tersimpan dan dapat diedit.');
    }

    public function createDistribution(Request $request, int $permintaan): View
    {
        $item = $this->permintaanMilikKomunitas($request, $permintaan);
        abort_unless(in_array($item->status, ['disetujui', 'disetujui_sebagian'], true), 404);
        $item->load(['penugasan.laporanBanjir.wilayah', 'detail.inventaris']);

        return view('komunitas.permintaan-logistik.distribusi', ['permintaan' => $item]);
    }

    public function storeDistribution(
        Request $request,
        int $permintaan,
        MutasiStokService $mutasiStokService
    ): RedirectResponse {
        $komunitas = $this->komunitas($request);
        $data = $request->validate([
            'tujuan' => ['required', 'string', 'max:255'],
            'tanggal' => ['required', 'date'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ]);

        $item = DB::transaction(function () use ($komunitas, $permintaan, $data, $mutasiStokService): PermintaanLogistik {
            $item = $komunitas->permintaanLogistik()->lockForUpdate()->findOrFail($permintaan);
            if (! in_array($item->status, ['disetujui', 'disetujui_sebagian'], true)) {
                throw ValidationException::withMessages([
                    'permintaan' => 'Hanya permintaan yang disetujui dan belum didistribusikan yang dapat dicatat.',
                ]);
            }

            $detail = $item->detail()->with('inventaris')->orderBy('inventaris_id')->get();
            $detailIds = $detail->pluck('id')->map(fn ($id) => (string) $id)->all();
            $inputIds = array_map('strval', array_keys($data['items']));
            if (array_diff($inputIds, $detailIds) || array_diff($detailIds, $inputIds)) {
                throw ValidationException::withMessages([
                    'items' => 'Daftar jumlah distribusi tidak sesuai dengan barang yang disetujui.',
                ]);
            }

            $laporanId = $item->penugasan()->value('laporan_banjir_id');
            $jumlahTotalDistribusi = 0;
            foreach ($detail as $baris) {
                $jumlah = (int) $data['items'][$baris->id];
                $jumlahDisetujui = (int) $baris->jumlah_disetujui;
                if ($jumlah !== $jumlahDisetujui) {
                    throw ValidationException::withMessages([
                        "items.{$baris->id}" => "Jumlah distribusi {$baris->inventaris->nama_barang} harus sama dengan jumlah yang disetujui ({$jumlahDisetujui}).",
                    ]);
                }
                if ($jumlah === 0) {
                    continue;
                }

                $mutasiStokService->catat(
                    $baris->inventaris,
                    $komunitas,
                    'keluar',
                    $jumlah,
                    $data['tujuan'],
                    $data['tanggal'],
                    (string) Str::uuid(),
                    (int) $item->id,
                    \App\Models\MutasiStok::STATUS_DIKONFIRMASI
                );
                $item->distribusiBantuan()->create([
                    'komunitas_relawan_id' => $komunitas->id,
                    'laporan_banjir_id' => $laporanId,
                    'permintaan_logistik_id' => $item->id,
                    'item' => $baris->inventaris->nama_barang,
                    'jumlah' => $jumlah,
                    'tanggal' => $data['tanggal'],
                ]);
                $jumlahTotalDistribusi += $jumlah;
            }

            if ($jumlahTotalDistribusi < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Tidak ada barang dengan jumlah persetujuan yang dapat didistribusikan.',
                ]);
            }

            $item->update(['status' => 'didistribusikan']);

            return $item;
        });

        return redirect()
            ->route('komunitas.permintaan-logistik.show', $item)
            ->with('success', 'Distribusi berhasil dicatat dan stok inventaris telah diperbarui.');
    }

    private function komunitas(Request $request): KomunitasRelawan
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);
        $komunitas = $user->komunitasRelawan;
        abort_unless($komunitas instanceof KomunitasRelawan, 403);

        return $komunitas;
    }

    private function penugasanMilikKomunitas(KomunitasRelawan $komunitas, int $id, bool $lock = false): Penugasan
    {
        return $komunitas->penugasan()
            ->whereNotIn('stage', ['ditolak', 'dibatalkan'])
            ->whereHas('laporanBanjir', fn ($query) => $query->where('wilayah_id', $komunitas->wilayah_id))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($id);
    }

    private function penugasanUntukDraft(
        KomunitasRelawan $komunitas,
        int $id,
        int $penugasanSaatIni,
        bool $lock = false
    ): Penugasan {
        if ($id !== $penugasanSaatIni) {
            return $this->penugasanMilikKomunitas($komunitas, $id, $lock);
        }

        return Penugasan::withTrashed()
            ->where('komunitas_relawan_id', $komunitas->id)
            ->whereHas('laporanBanjir', fn ($query) => $query->where('wilayah_id', $komunitas->wilayah_id))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->findOrFail($id);
    }

    private function opsiForm(KomunitasRelawan $komunitas): array
    {
        $penugasan = $komunitas->penugasan()
            ->with('laporanBanjir.wilayah')
            ->whereNotIn('stage', ['ditolak', 'dibatalkan'])
            ->whereHas('laporanBanjir', fn ($query) => $query->where('wilayah_id', $komunitas->wilayah_id))
            ->latest('id')
            ->get();
        $inventaris = $komunitas->inventaris()
            ->withSum(['mutasiStok as jumlah_masuk' => fn ($query) => $query->where('jenis', 'masuk')->where('status_konfirmasi', 'dikonfirmasi')], 'jumlah')
            ->withSum(['mutasiStok as jumlah_keluar' => fn ($query) => $query->where('jenis', 'keluar')->where('status_konfirmasi', 'dikonfirmasi')], 'jumlah')
            ->orderBy('nama_barang')
            ->get();

        return [$penugasan, $inventaris];
    }

    private function validasiDataForm(Request $request): array
    {
        return $request->validate([
            'intent' => ['required', 'in:draft,ajukan'],
            'penugasan_id' => ['required', 'integer', 'exists:penugasan,id'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventaris_id' => ['required', 'integer', 'distinct', 'exists:inventaris,id'],
            'items.*.jumlah_diminta' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ], [
            'intent.required' => 'Pilih simpan draft atau ajukan permintaan.',
            'intent.in' => 'Aksi permintaan tidak valid.',
            'items.required' => 'Tambahkan minimal satu barang.',
            'items.*.jumlah_diminta.min' => 'Jumlah yang diminta harus lebih dari nol.',
        ]);
    }

    private function inventarisTerpilih(KomunitasRelawan $komunitas, array $items, bool $lock = false): EloquentCollection
    {
        $itemIds = collect($items)->pluck('inventaris_id')->map(fn ($id) => (int) $id)->all();
        $inventaris = Inventaris::query()
            ->where('komunitas_relawan_id', $komunitas->id)
            ->whereIn('id', $itemIds)
            ->withSum(['mutasiStok as jumlah_masuk' => fn ($query) => $query->where('jenis', 'masuk')->where('status_konfirmasi', 'dikonfirmasi')], 'jumlah')
            ->withSum(['mutasiStok as jumlah_keluar' => fn ($query) => $query->where('jenis', 'keluar')->where('status_konfirmasi', 'dikonfirmasi')], 'jumlah')
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()
            ->keyBy('id');

        if ($inventaris->count() !== count($itemIds)) {
            throw ValidationException::withMessages([
                'items' => 'Pilih barang dari inventaris komunitas Anda.',
            ]);
        }

        return $inventaris;
    }

    private function pastikanStokCukupUntukPengajuan(EloquentCollection $inventaris, array $items, bool $storedDraft = false): void
    {
        foreach ($items as $index => $baris) {
            $item = $inventaris->get((int) $baris['inventaris_id']);
            $jumlah = (int) $baris['jumlah_diminta'];
            if ($jumlah > $item->stok) {
                $satuan = $item->satuan_perlu_diperbarui ? '' : ' '.$item->satuan_tampilan;
                $field = $storedDraft ? 'permintaan' : "items.{$index}.jumlah_diminta";
                throw ValidationException::withMessages([
                    $field => "Jumlah {$item->nama_barang} melebihi stok tersedia ({$item->stok}{$satuan}).",
                ]);
            }
        }
    }

    private function simpanDetail(PermintaanLogistik $permintaan, array $items): void
    {
        $existing = $permintaan->detail()->get()->keyBy('inventaris_id');
        $inventarisIds = [];
        foreach ($items as $baris) {
            $inventarisId = (int) $baris['inventaris_id'];
            $inventarisIds[] = $inventarisId;
            $detail = $existing->get($inventarisId);
            if ($detail) {
                $detail->update(['jumlah_diminta' => (int) $baris['jumlah_diminta']]);
            } else {
                $permintaan->detail()->create([
                    'inventaris_id' => $inventarisId,
                    'jumlah_diminta' => (int) $baris['jumlah_diminta'],
                ]);
            }
        }

        $permintaan->detail()->whereNotIn('inventaris_id', $inventarisIds)->delete();
    }

    private function permintaanMilikKomunitas(Request $request, int $id): PermintaanLogistik
    {
        return $this->komunitas($request)->permintaanLogistik()->findOrFail($id);
    }

    private function beritahuAdmin(PermintaanLogistik $permintaan, string $acara, string $pesan): void
    {
        $admins = User::query()->where('role', User::ROLE_ADMIN)->get();
        if ($admins->isEmpty()) {
            throw new RuntimeException('Tidak ada admin ALIR yang dapat menerima notifikasi permintaan logistik.');
        }

        $notification = new PermintaanLogistikNotification($permintaan, $acara, $pesan);
        $admins->each(fn (User $admin) => $admin->notify($notification));
    }
}
