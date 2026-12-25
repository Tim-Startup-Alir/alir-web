<?php

namespace App\Http\Controllers\Komunitas;

use App\Http\Controllers\Controller;
use App\Http\Requests\Komunitas\PoskoRequest;
use App\Models\KomunitasRelawan;
use App\Models\Posko;
use App\Models\Wilayah;
use App\Services\PoskoKomunitasService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PoskoController extends Controller
{
    public function __construct(private readonly PoskoKomunitasService $service) {}

    public function index(Request $request): View
    {
        $komunitas = $this->komunitasAtau404($request);
        Gate::authorize('viewAny', Posko::class);

        $poskoList = $komunitas->posko()
            ->withCount('distribusiBantuan')
            ->orderBy('id')
            ->get();

        return view('komunitas.posko.index', [
            'komunitas' => $komunitas,
            'poskoList' => $poskoList,
            'poskoUtamaId' => $poskoList->first()?->id,
        ]);
    }

    public function create(Request $request): View
    {
        $komunitas = $this->komunitasAtau404($request);
        Gate::authorize('create', Posko::class);

        return view('komunitas.posko.create', [
            'komunitas' => $komunitas,
            'wilayahList' => Wilayah::aktif()->orderBy('nama_kelurahan')->get(),
        ]);
    }

    public function store(PoskoRequest $request): RedirectResponse
    {
        $komunitas = $this->komunitasAtau404($request);

        try {
            $posko = $this->service->simpan($komunitas, $request->user(), $request->validated());

            return redirect()->route('komunitas.posko.index')
                ->with('success', "Posko {$posko->nama} berhasil ditambahkan.");
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['pernyataan_luar_cakupan' => $e->getMessage()]);
        }
    }

    public function edit(Request $request, Posko $posko): View
    {
        $komunitas = $this->komunitasAtau404($request);
        Gate::authorize('update', $posko);

        return view('komunitas.posko.edit', [
            'komunitas' => $komunitas,
            'posko' => $posko,
            'wilayahList' => Wilayah::aktif()->orderBy('nama_kelurahan')->get(),
        ]);
    }

    public function update(PoskoRequest $request, Posko $posko): RedirectResponse
    {
        $komunitas = $this->komunitasAtau404($request);

        try {
            $posko = $this->service->simpan($komunitas, $request->user(), $request->validated(), $posko);

            return redirect()->route('komunitas.posko.index')
                ->with('success', "Posko {$posko->nama} berhasil diperbarui.");
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['pernyataan_luar_cakupan' => $e->getMessage()]);
        }
    }

    public function destroy(Request $request, Posko $posko): RedirectResponse
    {
        Gate::authorize('delete', $posko);

        try {
            $nama = $posko->nama;
            $this->service->hapus($posko, $request->user());

            return redirect()->route('komunitas.posko.index')
                ->with('success', "Posko {$nama} berhasil dihapus.");
        } catch (DomainException $e) {
            return redirect()->route('komunitas.posko.index')
                ->with('error', $e->getMessage());
        }
    }

    public function toggleIzinPublik(Request $request): RedirectResponse
    {
        $komunitas = $this->komunitasAtau404($request);
        Gate::authorize('update', $komunitas);

        $validated = $request->validate([
            'izin_tampil_publik' => ['required', 'boolean'],
        ]);

        // TODO(S8): Saat ini hanya komunitas sendiri yang mengubah izin tampil publik.
        $this->service->ubahIzinPublik($komunitas, $request->user(), (bool) $validated['izin_tampil_publik']);

        $pesan = $validated['izin_tampil_publik']
            ? 'Posko dan area layanan komunitas Anda kini ditampilkan pada peta publik.'
            : 'Posko dan area layanan komunitas Anda telah disembunyikan dari peta publik.';

        return redirect()->route('komunitas.posko.index')->with('success', $pesan);
    }

    private function komunitasAtau404(Request $request): KomunitasRelawan
    {
        $komunitas = $request->user()?->komunitasRelawan;
        abort_if($komunitas === null, 404, 'Profil komunitas belum tersedia.');

        return $komunitas;
    }
}
