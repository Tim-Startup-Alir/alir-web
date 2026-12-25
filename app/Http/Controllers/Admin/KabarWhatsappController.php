<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StatusLaporan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\KirimKabarWhatsappRequest;
use App\Models\LaporanBanjir;
use App\Models\KabarWhatsapp;
use App\Models\Wilayah;
use App\Services\KabarWhatsappService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class KabarWhatsappController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->validate([
            'filter' => ['nullable', 'in:belum_dikirim,menunggu_konfirmasi,terkirim,semua'],
            'status' => ['nullable', 'in:'.implode(',', StatusLaporan::values())],
            'wilayah_id' => ['nullable', 'integer', 'exists:wilayah,id'],
            'q' => ['nullable', 'string', 'max:80'],
        ]);
        $jenis = $filter['filter'] ?? 'belum_dikirim';
        $laporans = LaporanBanjir::query()
            ->with(['wilayah', 'kabarWhatsappTerakhir'])
            ->when($jenis === 'belum_dikirim', fn ($q) => $q->where('sudah_dikabari', false)->whereDoesntHave('kabarWhatsapp', fn ($kabar) => $kabar
                ->whereColumn('kabar_whatsapp.status_laporan', 'laporan_banjir.status')
                ->where('status_pengiriman', KabarWhatsapp::STATUS_MENUNGGU_KONFIRMASI)))
            ->when($jenis === 'menunggu_konfirmasi', fn ($q) => $q->whereHas('kabarWhatsapp', fn ($kabar) => $kabar
                ->whereColumn('kabar_whatsapp.status_laporan', 'laporan_banjir.status')
                ->where('status_pengiriman', KabarWhatsapp::STATUS_MENUNGGU_KONFIRMASI)))
            ->when($jenis === 'terkirim', fn ($q) => $q->where('sudah_dikabari', true))
            ->when(isset($filter['status']), fn ($q) => $q->where('status', $filter['status']))
            ->when(isset($filter['wilayah_id']), fn ($q) => $q->where('wilayah_id', $filter['wilayah_id']))
            ->when(filled($filter['q'] ?? null), fn ($q) => $q->where('kode_pelacakan', 'like', '%'.$filter['q'].'%'))
            ->latest()
            ->paginate(15)
            ->withQueryString();
        $laporans->through(function (LaporanBanjir $laporan): LaporanBanjir {
            $laporan->nomor_wa_tersamar = $this->maskWa($laporan->nomor_wa_pelapor);

            return $laporan;
        });

        return view('admin.kabar-whatsapp.index', [
            'laporans' => $laporans,
            'filter' => $filter,
            'jenis' => $jenis,
            'statuses' => StatusLaporan::cases(),
            'wilayah' => Wilayah::query()->orderBy('nama_kelurahan')->get(),
        ]);
    }

    public function show(Request $request, LaporanBanjir $laporan, KabarWhatsappService $service): View
    {
        $laporan->load(['wilayah', 'kabarWhatsapp' => fn ($q) => $q->with('pengirim')->latest('id')]);
        $keterangan = $laporan->status === 'ditolak'
            ? ($laporan->alasan_tolak ?? '')
            : $request->query('keterangan');
        $draf = null;
        $galatTemplate = null;

        try {
            $draf = $service->susunPesan($laporan, is_string($keterangan) ? $keterangan : null);
        } catch (DomainException $exception) {
            $galatTemplate = $exception->getMessage();
        }

        return view('admin.kabar-whatsapp.show', [
            'laporan' => $laporan,
            'riwayat' => $laporan->kabarWhatsapp,
            'draf' => $draf,
            'galatTemplate' => $galatTemplate,
            'keterangan' => $keterangan,
            'nomorTersamar' => $this->maskWa($laporan->nomor_wa_pelapor),
        ]);
    }

    public function kirim(KirimKabarWhatsappRequest $request, LaporanBanjir $laporan, KabarWhatsappService $service): RedirectResponse
    {
        try {
            $hasil = $service->catatDanSiapkanTautan($laporan, $request->user(), $request->validated('pesan'));
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->away($hasil['url']);
    }

    public function konfirmasi(Request $request, KabarWhatsapp $kabar, KabarWhatsappService $service): RedirectResponse
    {
        try {
            $service->konfirmasiTerkirim($kabar, $request->user());
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Kabar WhatsApp ditandai terkirim.');
    }

    private function maskWa(?string $nomor): string
    {
        if (blank($nomor)) {
            return '-';
        }

        $digit = preg_replace('/\D+/', '', $nomor) ?? '';

        return strlen($digit) < 7 ? '—' : substr($digit, 0, 4).'-****-'.substr($digit, -4);
    }
}
