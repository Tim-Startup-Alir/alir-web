<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MutasiStok;
use App\Models\PermintaanLogistik;
use App\Models\User;
use App\Notifications\PermintaanLogistikNotification;
use App\Services\KodePermintaanLogistikService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class PermintaanLogistikController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:diajukan,disetujui,disetujui_sebagian,ditolak,dibatalkan,didistribusikan'],
        ]);
        $query = PermintaanLogistik::query()
            ->where('status', '!=', 'draft')
            ->with(['komunitasRelawan', 'penugasan.laporanBanjir.wilayah', 'detail.inventaris'])
            ->orderByRaw('COALESCE(diajukan_pada, created_at) DESC')
            ->orderByDesc('id');
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        $search = trim($filters['q'] ?? '');
        if ($search !== '') {
            $query->where(function ($query) use ($search) {
                $kode = KodePermintaanLogistikService::normalisasiKode($search);
                $query->where('kode_permintaan', 'like', "%{$kode}%")
                    ->orWhereHas('komunitasRelawan', fn ($query) => $query->where('nama', 'like', "%{$search}%"))
                    ->orWhereHas('penugasan.laporanBanjir', fn ($query) => $query
                        ->where('kode_pelacakan', 'like', "%{$search}%")
                        ->orWhere('alamat_singkat', 'like', "%{$search}%"))
                    ->orWhereHas('detail.inventaris', fn ($query) => $query->where('nama_barang', 'like', "%{$search}%"));
            });
        }
        $permintaan = $query->paginate(15)->withQueryString();
        $notifikasi = $request->user()->unreadNotifications()
            ->where('type', PermintaanLogistikNotification::class)
            ->latest()
            ->limit(10)
            ->get();

        return view('admin.permintaan-logistik.index', compact('permintaan', 'notifikasi'));
    }

    public function show(Request $request, int $permintaan): View
    {
        $item = PermintaanLogistik::query()
            ->with([
                'komunitasRelawan.wilayah',
                'penugasan.laporanBanjir.wilayah',
                'detail.inventaris' => fn ($query) => $query
                    ->withSum([
                        'mutasiStok as jumlah_masuk' => fn ($query) => $query->where('jenis', 'masuk')->where('status_konfirmasi', 'dikonfirmasi'),
                    ], 'jumlah')
                    ->withSum([
                        'mutasiStok as jumlah_keluar' => fn ($query) => $query->where('jenis', 'keluar')->where('status_konfirmasi', 'dikonfirmasi'),
                    ], 'jumlah'),
            ])
            ->findOrFail($permintaan);
        $inventarisIds = $item->detail->pluck('inventaris_id')->filter()->unique();
        $mutasiRelevan = MutasiStok::query()
            ->whereIn('inventaris_id', $inventarisIds)
            ->with('inventaris:id,nama_barang,satuan')
            ->latest('tanggal')
            ->latest('id')
            ->limit(10)
            ->get();
        $this->tandaiNotifikasiDibaca($request, $item);

        return view('admin.permintaan-logistik.show', [
            'permintaan' => $item,
            'mutasiRelevan' => $mutasiRelevan,
        ]);
    }

    public function approve(Request $request, int $permintaan): RedirectResponse
    {
        $data = $request->validate([
            'keputusan' => ['sometimes', 'in:penuh,sebagian'],
            'jumlah_disetujui' => ['sometimes', 'array'],
            'jumlah_disetujui.*' => ['required', 'integer', 'min:0', 'max:4294967295'],
        ]);
        $item = PermintaanLogistik::findOrFail($permintaan);
        $detail = $item->detail()->with('inventaris')->get();
        $setujuPenuh = ($data['keputusan'] ?? null) === 'penuh';
        $hasPartialAmounts = isset($data['jumlah_disetujui']);
        if ($setujuPenuh && $hasPartialAmounts) {
            throw ValidationException::withMessages([
                'jumlah_disetujui' => 'Persetujuan penuh tidak menerima perubahan jumlah per barang.',
            ]);
        }
        if (! $setujuPenuh && ($hasPartialAmounts || ($data['keputusan'] ?? null) === 'sebagian')) {
            $detailIds = $detail->pluck('id')->map(fn ($id) => (string) $id)->all();
            $inputIds = array_map('strval', array_keys($data['jumlah_disetujui'] ?? []));
            if (array_diff($inputIds, $detailIds) || array_diff($detailIds, $inputIds)) {
                throw ValidationException::withMessages([
                    'jumlah_disetujui' => 'Masukkan jumlah persetujuan untuk setiap barang dalam permintaan.',
                ]);
            }
        }
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);

        $item = DB::transaction(function () use ($admin, $item, $data, $setujuPenuh): PermintaanLogistik {
            try {
                $item->setujui(
                    $admin,
                    $setujuPenuh ? [] : array_map('intval', $data['jumlah_disetujui'] ?? [])
                );
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['permintaan' => $exception->getMessage()]);
            }

            $item->refresh()->load('detail.inventaris');
            $ringkasan = $item->detail
                ->filter(fn ($detail) => (int) $detail->jumlah_disetujui > 0)
                ->map(function ($detail) {
                    $barang = $detail->inventaris;
                    $satuan = $barang->satuan_perlu_diperbarui ? ' (satuan perlu diperbarui)' : ' '.$barang->satuan_tampilan;

                    return "{$barang->nama_barang}: {$detail->jumlah_disetujui}{$satuan}";
                })
                ->implode(', ');
            $this->beritahuKomunitas(
                $item,
                $item->status,
                "Permintaan logistik {$item->kode_permintaan} {$this->labelStatus($item->status)}. Disetujui: {$ringkasan}."
            );

            return $item;
        });

        return redirect()
            ->route('admin.permintaan-logistik.show', $item)
            ->with('success', 'Persetujuan permintaan berhasil disimpan.');
    }

    public function reject(Request $request, int $permintaan): RedirectResponse
    {
        $data = $request->validate([
            'alasan' => ['required', 'string', 'max:2000'],
        ]);
        $admin = $request->user();
        abort_unless($admin instanceof User, 403);
        $item = DB::transaction(function () use ($admin, $permintaan, $data): PermintaanLogistik {
            $item = PermintaanLogistik::query()->lockForUpdate()->findOrFail($permintaan);
            if ($item->status !== 'diajukan') {
                throw ValidationException::withMessages([
                    'permintaan' => 'Permintaan ini sudah diproses dan tidak dapat ditolak lagi.',
                ]);
            }

            $item->update([
                'status' => 'ditolak',
                'alasan' => $data['alasan'],
                'disetujui_oleh' => $admin->id,
                'diproses_pada' => now(),
            ]);

            $this->beritahuKomunitas($item, 'ditolak', "Permintaan logistik {$item->kode_permintaan} ditolak. Alasan: {$item->alasan}");

            return $item;
        });

        return redirect()
            ->route('admin.permintaan-logistik.show', $item)
            ->with('success', 'Permintaan logistik ditolak dan komunitas telah diberi notifikasi.');
    }

    private function beritahuKomunitas(PermintaanLogistik $permintaan, string $acara, string $pesan): void
    {
        $user = $permintaan->komunitasRelawan?->user;
        if (! $user instanceof User) {
            throw new RuntimeException("Akun komunitas untuk permintaan {$permintaan->kode_permintaan} tidak ditemukan.");
        }

        $user->notify(new PermintaanLogistikNotification($permintaan, $acara, $pesan));
    }

    private function tandaiNotifikasiDibaca(Request $request, PermintaanLogistik $permintaan): void
    {
        $request->user()->unreadNotifications()
            ->where('type', PermintaanLogistikNotification::class)
            ->get()
            ->filter(fn ($notification) => (int) ($notification->data['permintaan_id'] ?? 0) === (int) $permintaan->id)
            ->each->markAsRead();
    }

    private function labelStatus(string $status): string
    {
        return str_replace('_', ' ', $status);
    }
}
