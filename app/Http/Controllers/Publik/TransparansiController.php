<?php

namespace App\Http\Controllers\Publik;

use App\Http\Controllers\Controller;
use App\Models\WishlistDonasi;
use App\Services\TransparansiService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransparansiController extends Controller
{
    public function index(Request $request, TransparansiService $service): View
    {
        $wishlistList = $service->daftarWishlist();
        $selectedId = $request->integer('wishlist') ?: $wishlistList->first()?->id;
        $selectedWishlist = $selectedId ? WishlistDonasi::find($selectedId) : null;

        return view('transparansi.index', [
            'ringkasan' => $service->ringkasan(),
            'grafik' => $service->dataGrafik(),
            'penyaluran' => $service->daftarPenyaluran(10),
            'wishlistList' => $wishlistList,
            'penelusuran' => $selectedWishlist ? $service->telusuriWishlist($selectedWishlist) : null,
            'presisi' => (int) config('alir.peta_publik.presisi_desimal', 3),
        ]);
    }
}
