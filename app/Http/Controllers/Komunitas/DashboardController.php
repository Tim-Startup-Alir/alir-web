<?php

namespace App\Http\Controllers\Komunitas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Komunitas\FilterDashboardRequest;
use App\Models\Wilayah;
use App\Services\DashboardOperasionalService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(FilterDashboardRequest $request, DashboardOperasionalService $service): View
    {
        $komunitas = $request->user()->komunitasRelawan()
            ->with(['wilayah', 'posko' => fn ($q) => $q->orderBy('id')])
            ->first();

        $poskoUtama = $komunitas?->posko->first();
        $jadwalAktif = $komunitas?->shiftSiaga();

        $filter = $request->validated();

        return view('komunitas.dashboard', [
            'komunitas' => $komunitas,
            'poskoUtama' => $poskoUtama,
            'jadwalAktif' => $jadwalAktif,
            'totalJadwal' => $komunitas?->jadwalKesiapsiagaan()->count() ?? 0,
            'ringkasan' => $service->ringkasan($filter, $request->user()),
            'laporanMendesak' => $service->laporanMendesak($filter, $request->user()),
            'penugasanTerlambat' => $service->penugasanTerlambat($filter, $request->user()),
            'stokMenipis' => $service->stokMenipis($filter, $request->user()),
            'daftarWilayah' => Wilayah::orderBy('nama_kelurahan')->get(),
            'filterAktif' => $filter,
        ]);
    }
}
