<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterDashboardRequest;
use App\Models\AuditLog;
use App\Models\JadwalKesiapsiagaan;
use App\Models\KomunitasRelawan;
use App\Models\Wilayah;
use App\Services\DashboardOperasionalService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(FilterDashboardRequest $request, DashboardOperasionalService $service): View
    {
        $filter = $request->validated();

        return view('admin.dashboard', [
            'totalWilayah' => Wilayah::count(),
            'wilayahAktif' => Wilayah::where('is_aktif', true)->count(),
            'totalKomunitas' => KomunitasRelawan::where('status_pendaftaran', 'disetujui')->count(),
            'antreanPendaftaran' => KomunitasRelawan::siapDitinjau()->count(),
            'komunitasSiaga' => KomunitasRelawan::siagaPada()->count(),
            'totalJadwal' => JadwalKesiapsiagaan::count(),
            'auditTerbaru' => AuditLog::with('user')->latest('waktu')->limit(8)->get(),
            'ringkasan' => $service->ringkasan($filter, $request->user()),
            'laporanMendesak' => $service->laporanMendesak($filter, $request->user()),
            'penugasanTerlambat' => $service->penugasanTerlambat($filter, $request->user()),
            'stokMenipis' => $service->stokMenipis($filter, $request->user()),
            'daftarWilayah' => Wilayah::orderBy('nama_kelurahan')->get(),
            'daftarKomunitas' => KomunitasRelawan::orderBy('nama')->get(),
            'filterAktif' => $filter,
        ]);
    }
}
