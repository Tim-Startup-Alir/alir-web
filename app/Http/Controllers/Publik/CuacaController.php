<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Services\BmkgCuacaService;
use App\Services\BmkgMaritimService;
use Illuminate\View\View;

/**
 * Halaman publik Cuaca & Rob (PBI-9.3): prakiraan cuaca 3 jam dari BMKG per kelurahan (S2, S3)
 * serta prakiraan pasang surut maritim (XK018) & peringatan dini rob resmi BMKG Maritim (S4).
 */
class CuacaController extends Controller
{
    public function index(BmkgCuacaService $service, BmkgMaritimService $maritimService): View
    {
        $data = $service->semuaWilayah();

        return view('cuaca.index', [
            'wilayahCuaca' => $data['wilayah'],
            'sumberBmkgUrl' => $data['sumber_url'],
            'maritimBmkgUrl' => $data['maritim_url'],
            'maritim' => $maritimService->ringkasan(),
        ]);
    }
}
