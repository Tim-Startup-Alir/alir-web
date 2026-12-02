<?php

namespace App\Http\Controllers\Komunitas;

use App\Exports\AlirReportExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Komunitas\ExportLaporanRequest;
use App\Models\AuditLog;
use App\Services\ExportLaporanService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ExportLaporanController extends Controller
{
    public function __invoke(ExportLaporanRequest $request, ExportLaporanService $service): Response|RedirectResponse
    {
        $validated = $request->validated();
        $modul = $validated['modul'];
        $format = $validated['format'];
        $filter = collect($validated)->except(['modul', 'format'])->all();
        $jumlahBaris = $service->jumlahBaris($modul, $filter, $request->user());
        if ($jumlahBaris === 0) {
            return back()->with('error', 'Tidak ada data untuk filter yang dipilih.');
        }
        if ($format === 'pdf' && $jumlahBaris > (int) config('alir.ekspor.baris_maks_pdf', 500)) {
            return back()->with('error', 'Jumlah data melebihi batas PDF. Gunakan Excel atau persempit filter.');
        }
        $waktu = now();
        $namaBerkas = 'alir-'.$modul.'-'.$waktu->format('Ymd-Hi').'.'.$format;
        $deskripsi = json_encode([
            'modul' => $modul,
            'filter' => $service->labelFilter($filter),
            'format' => $format,
            'jumlah_baris' => $jumlahBaris,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($format === 'xlsx') {
            $respons = Excel::download(new AlirReportExport(
                $service->lembarExcel($modul, $filter, $request->user()),
                $service->labelModul($modul),
                $service->labelFilter($filter),
                $request->user()->name,
                $waktu->format('d-m-Y H:i'),
            ), $namaBerkas);
        } else {
            $ringkasan = $service->ringkasan($modul, $filter, $request->user());
            $pdf = Pdf::loadView('exports.laporan-pdf', [
                'ringkasan' => $ringkasan,
                'namaPengguna' => $request->user()->name,
                'waktuEkspor' => $waktu,
            ])->setPaper('a4', 'landscape');
            $pdf->render();
            $pdf->getDomPDF()->getCanvas()->page_text(750, 570, 'Halaman {PAGE_NUM} dari {PAGE_COUNT}', null, 8, [0, 0, 0]);
            $respons = response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="'.$namaBerkas.'"',
            ]);
        }

        AuditLog::catat('laporan.ekspor', null, $deskripsi, $request->user());

        return $respons;
    }
}
