<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\Wilayah;
use App\Services\BmkgCuacaService;
use App\Services\BmkgMaritimService;
use App\Services\StatistikPublikService;
use App\Services\TransparansiService;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __invoke(
        StatistikPublikService $statistikService,
        TransparansiService $transparansiService,
        BmkgCuacaService $cuacaService,
        BmkgMaritimService $maritimService,
    ): View {
        $wilayahAktif = Wilayah::aktif()->orderBy('nama_kelurahan')->get(['id', 'nama_kelurahan', 'kecamatan', 'kode_adm4']);
        $wilayahUtama = $wilayahAktif->first();
        $cuacaUtama = $wilayahUtama ? $cuacaService->untukWilayah($wilayahUtama) : null;

        return view('landing.index', [
            'wilayahAktif' => $wilayahAktif,
            'kelurahan' => $wilayahAktif->pluck('nama_kelurahan'),
            'cuacaUtama' => $cuacaUtama,
            'maritim' => $maritimService->ringkasan(),
            'statistik' => $statistikService->ringkasan(),
            'feedLaporan' => $statistikService->feedLaporanTerbaru(5),
            'wishlistPrioritas' => $statistikService->wishlistPrioritas(3),
            'transparansiRingkasan' => $transparansiService->ringkasan(),
            'batchTerbaru' => $transparansiService->batchTerbaru(6),
            'grafikTransparansi' => $transparansiService->dataGrafik(),
            'galeriTerbaru' => $statistikService->galeriTerbaru(8),
            'nomorDarurat' => $statistikService->nomorDarurat(),
        ]);
    }
}
