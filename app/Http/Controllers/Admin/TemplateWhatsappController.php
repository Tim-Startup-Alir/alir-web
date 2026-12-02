<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StatusLaporan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SimpanTemplateWhatsappRequest;
use App\Models\AuditLog;
use App\Models\LaporanBanjir;
use App\Models\TemplateWhatsapp;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class TemplateWhatsappController extends Controller
{
    public function index(): View
    {
        return view('admin.template-whatsapp.index', [
            'templates' => TemplateWhatsapp::query()->orderBy('status_laporan')->paginate(15),
            'laporanContoh' => $this->laporanContoh(),
        ]);
    }

    public function create(): View
    {
        return view('admin.template-whatsapp.form', [
            'template' => new TemplateWhatsapp,
            'statuses' => StatusLaporan::cases(),
            'pratinjau' => null,
        ]);
    }

    public function store(SimpanTemplateWhatsappRequest $request): RedirectResponse
    {
        $template = TemplateWhatsapp::query()->create($request->validated());
        AuditLog::catat('template_whatsapp.buat', $template, "Membuat template kabar untuk status {$template->status_laporan}.", $request->user());

        return to_route('admin.template-whatsapp.index')->with('success', 'Template kabar berhasil dibuat.');
    }

    public function edit(TemplateWhatsapp $templateWhatsapp): View
    {
        return view('admin.template-whatsapp.form', [
            'template' => $templateWhatsapp,
            'statuses' => StatusLaporan::cases(),
            'pratinjau' => $templateWhatsapp->susunPesan($this->laporanContoh()),
        ]);
    }

    public function update(SimpanTemplateWhatsappRequest $request, TemplateWhatsapp $templateWhatsapp): RedirectResponse
    {
        $statusLama = $templateWhatsapp->status_laporan;
        $templateWhatsapp->update($request->validated());
        AuditLog::catat(
            'template_whatsapp.ubah',
            $templateWhatsapp,
            "Mengubah template kabar status {$statusLama} menjadi {$templateWhatsapp->status_laporan}.",
            $request->user(),
        );

        return to_route('admin.template-whatsapp.index')->with('success', 'Template kabar berhasil diperbarui.');
    }

    public function destroy(TemplateWhatsapp $templateWhatsapp): RedirectResponse
    {
        $status = $templateWhatsapp->status_laporan;
        AuditLog::catat('template_whatsapp.hapus', $templateWhatsapp, "Menghapus template kabar status {$status}.");
        $templateWhatsapp->delete();

        return to_route('admin.template-whatsapp.index')
            ->with('success', 'Template dihapus. Kabar untuk status ini tidak dapat dikirim sampai template dibuat kembali.');
    }

    private function laporanContoh(): LaporanBanjir
    {
        return new LaporanBanjir([
            'kode_pelacakan' => 'ALR-CONTOH',
            'alamat_singkat' => 'Kelurahan Contoh',
            'alasan_tolak' => 'Informasi contoh untuk pratinjau.',
        ]);
    }
}
