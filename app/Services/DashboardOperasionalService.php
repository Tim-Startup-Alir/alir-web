<?php

namespace App\Services;

use App\Enums\StatusLaporan;
use App\Models\KomunitasRelawan;
use App\Models\Penugasan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class DashboardOperasionalService
{
    public function ringkasan(array $filter, User $user): array
    {
        $filter = $this->filterAman($filter, $user);
        $laporan = $this->laporanQuery($filter);
        $penugasan = $this->penugasanQuery($filter);
        $jumlahStatus = array_fill_keys(StatusLaporan::values(), 0);
        foreach ((clone $laporan)->select('status', DB::raw('COUNT(*) as jumlah'))->groupBy('status')->get() as $baris) {
            $jumlahStatus[$baris->status] = (int) $baris->jumlah;
        }
        $jumlahSeverity = array_fill_keys(['ringan', 'sedang', 'berat'], 0);
        foreach ((clone $laporan)->select('severity', DB::raw('COUNT(*) as jumlah'))->groupBy('severity')->get() as $baris) {
            $jumlahSeverity[$baris->severity] = (int) $baris->jumlah;
        }
        $durasi = (clone $laporan)->whereNotNull('diverifikasi_pada')->get(['created_at', 'diverifikasi_pada'])
            ->map(fn ($row) => Carbon::parse($row->created_at)->diffInSeconds(Carbon::parse($row->diverifikasi_pada)) / 60);
        $jumlahStage = array_fill_keys(Penugasan::STAGE, 0);
        foreach ((clone $penugasan)->select('stage', DB::raw('COUNT(*) as jumlah'))->groupBy('stage')->get() as $baris) {
            $jumlahStage[$baris->stage] = (int) $baris->jumlah;
        }
        $komunitasAktif = KomunitasRelawan::query()->whereHas('penugasan', fn ($q) => $q->whereIn('stage', Penugasan::STAGE_AKTIF)
            ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('penugasan.created_at', '>=', $date))
            ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('penugasan.created_at', '<=', $date)))
            ->when($filter['wilayah_id'], fn ($q, $id) => $q->where('wilayah_id', $id))
            ->when($filter['komunitas_id'], fn ($q, $id) => $q->whereKey($id))
            ->withCount(['penugasan as penugasan_aktif' => fn ($q) => $q->whereIn('stage', Penugasan::STAGE_AKTIF)
                ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('penugasan.created_at', '>=', $date))
                ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('penugasan.created_at', '<=', $date))])
            ->withSum(['penugasan as personil_aktif' => fn ($q) => $q->whereIn('stage', Penugasan::STAGE_AKTIF)], 'jumlah_personil_tugas')
            ->orderBy('nama')->get()->map(fn ($komunitas) => [
                'id' => $komunitas->id,
                'nama' => $komunitas->nama,
                'jumlah' => $komunitas->penugasan_aktif,
                'sisa_kapasitas' => max(0, $komunitas->kapasitas_max - (int) $komunitas->personil_aktif),
            ])->all();

        $inventaris = $this->inventarisQuery($filter)->get();
        $jumlahLevel = ['aman' => 0, 'menipis' => 0, 'kritis' => 0];
        foreach ($inventaris as $item) {
            $jumlahLevel[$item->level]++;
        }
        $permintaan = DB::table('permintaan_logistik')->join('komunitas_relawan', 'komunitas_relawan.id', '=', 'permintaan_logistik.komunitas_relawan_id')
            ->where('permintaan_logistik.status', 'diajukan')
            ->when($filter['komunitas_id'], fn ($q, $id) => $q->where('komunitas_relawan.id', $id))
            ->when($filter['wilayah_id'], fn ($q, $id) => $q->where('komunitas_relawan.wilayah_id', $id))
            ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('permintaan_logistik.created_at', '>=', $date))
            ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('permintaan_logistik.created_at', '<=', $date))->count();
        $distribusi = $this->distribusiQuery($filter)->sum('distribusi_bantuan.jumlah');
        $terima = (clone $penugasan)->whereIn('stage', ['diterima', 'menuju_lokasi', 'ditangani', 'selesai'])->count();
        $tolak = (clone $penugasan)->where('stage', 'ditolak')->count();
        $penugasanAktif = array_sum(array_intersect_key($jumlahStage, array_flip(Penugasan::STAGE_AKTIF)));

        return [
            'laporan' => ['total' => array_sum($jumlahStatus), 'status' => $jumlahStatus, 'severity' => $jumlahSeverity, 'rata_rata_verifikasi_menit' => $durasi->isEmpty() ? null : round($durasi->avg(), 1)],
            'penugasan' => ['stage' => $jumlahStage, 'aktif' => $penugasanAktif, 'per_komunitas' => $komunitasAktif, 'tingkat_penerimaan' => ($terima + $tolak) === 0 ? null : round($terima * 100 / ($terima + $tolak), 1), 'terlambat' => $this->penugasanTerlambatQuery($filter)->count()],
            'inventaris' => ['jumlah' => $jumlahLevel, 'items' => $inventaris],
            'logistik' => ['permintaan_diajukan' => $permintaan, 'total_distribusi' => (int) $distribusi],
        ];
    }

    public function laporanMendesak(array $filter, User $user): LengthAwarePaginator
    {
        $query = $this->laporanQuery($this->filterAman($filter, $user))->join('wilayah', 'wilayah.id', '=', 'laporan_banjir.wilayah_id')
            ->where('laporan_banjir.status', StatusLaporan::MenungguVerifikasi->value)
            ->select('laporan_banjir.*', 'wilayah.nama_kelurahan')->orderByRaw("CASE laporan_banjir.severity WHEN 'berat' THEN 0 WHEN 'sedang' THEN 1 ELSE 2 END")
            ->orderBy('laporan_banjir.created_at')->orderBy('laporan_banjir.id');

        return $query->paginate(config('alir.dashboard.per_halaman'), ['*'], 'page_laporan')->withQueryString();
    }

    public function penugasanTerlambat(array $filter, User $user): LengthAwarePaginator
    {
        return $this->penugasanTerlambatQuery($this->filterAman($filter, $user))
            ->orderBy('penugasan.created_at')->paginate(config('alir.dashboard.per_halaman'), ['*'], 'page_penugasan')->withQueryString();
    }

    public function stokMenipis(array $filter, User $user): LengthAwarePaginator
    {
        $query = DB::query()->fromSub($this->inventarisQuery($this->filterAman($filter, $user)), 'stok_dashboard')
            ->whereIn('level', ['menipis', 'kritis'])
            ->orderByRaw("CASE level WHEN 'kritis' THEN 0 ELSE 1 END")->orderBy('nama_barang');

        return $query->paginate(config('alir.dashboard.per_halaman'), ['*'], 'page_stok')->withQueryString();
    }

    private function filterAman(array $filter, User $user): array
    {
        $komunitasId = $user->role === 'komunitas_relawan' ? ($user->komunitasRelawan?->id ?? -1) : ($filter['komunitas_id'] ?? null);

        return ['wilayah_id' => $filter['wilayah_id'] ?? null, 'komunitas_id' => $komunitasId, 'date_from' => $filter['date_from'] ?? null, 'date_to' => $filter['date_to'] ?? null];
    }

    private function laporanQuery(array $filter): Builder
    {
        return DB::table('laporan_banjir')
            ->when($filter['komunitas_id'], fn ($q, $id) => $q->whereExists(fn ($sub) => $sub->selectRaw('1')->from('penugasan')
                ->whereColumn('penugasan.laporan_banjir_id', 'laporan_banjir.id')->whereNull('penugasan.deleted_at')->where('penugasan.komunitas_relawan_id', $id)))
            ->when($filter['wilayah_id'], fn ($q, $id) => $q->where('laporan_banjir.wilayah_id', $id))
            ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('laporan_banjir.created_at', '>=', $date))
            ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('laporan_banjir.created_at', '<=', $date));
    }

    private function penugasanQuery(array $filter): Builder
    {
        return DB::table('penugasan')->join('komunitas_relawan', 'komunitas_relawan.id', '=', 'penugasan.komunitas_relawan_id')
            ->whereNull('penugasan.deleted_at')->when($filter['komunitas_id'], fn ($q, $id) => $q->where('komunitas_relawan.id', $id))
            ->when($filter['wilayah_id'], fn ($q, $id) => $q->where('komunitas_relawan.wilayah_id', $id))
            ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('penugasan.created_at', '>=', $date))
            ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('penugasan.created_at', '<=', $date));
    }

    private function penugasanTerlambatQuery(array $filter): Builder
    {
        return $this->penugasanQuery($filter)->select('penugasan.*', 'komunitas_relawan.nama')->where('penugasan.stage', 'menunggu')
            ->where('penugasan.created_at', '<', now()->subHours(config('alir.dashboard.batas_penugasan_menunggu_jam')));
    }

    private function inventarisQuery(array $filter): Builder
    {
        $mutasi = DB::table('mutasi_stok')->select('inventaris_id')
            ->selectRaw("SUM(CASE WHEN jenis = 'masuk' THEN jumlah ELSE -jumlah END) as stok_saat_ini")
            ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('tanggal', '>=', $date))
            ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('tanggal', '<=', $date))->groupBy('inventaris_id');
        $persenKritis = (int) config('alir.stok.persen_kritis');

        return DB::table('inventaris')->join('komunitas_relawan', 'komunitas_relawan.id', '=', 'inventaris.komunitas_relawan_id')
            ->leftJoinSub($mutasi, 'mutasi_ringkas', fn ($join) => $join->on('mutasi_ringkas.inventaris_id', '=', 'inventaris.id'))
            ->when($filter['komunitas_id'], fn ($q, $id) => $q->where('komunitas_relawan.id', $id))
            ->when($filter['wilayah_id'], fn ($q, $id) => $q->where('komunitas_relawan.wilayah_id', $id))
            ->select('inventaris.id', 'inventaris.nama_barang', 'inventaris.satuan', 'inventaris.stok_minimum', 'komunitas_relawan.nama as nama_komunitas')
            ->selectRaw('COALESCE(mutasi_ringkas.stok_saat_ini, 0) as stok_saat_ini')
            ->selectRaw("CASE WHEN COALESCE(mutasi_ringkas.stok_saat_ini, 0) <= 0 OR COALESCE(mutasi_ringkas.stok_saat_ini, 0) * 100 <= inventaris.stok_minimum * {$persenKritis} THEN 'kritis' WHEN COALESCE(mutasi_ringkas.stok_saat_ini, 0) <= inventaris.stok_minimum THEN 'menipis' ELSE 'aman' END as level");
    }

    private function distribusiQuery(array $filter): Builder
    {
        return DB::table('distribusi_bantuan')->join('komunitas_relawan', 'komunitas_relawan.id', '=', 'distribusi_bantuan.komunitas_relawan_id')
            ->when($filter['komunitas_id'], fn ($q, $id) => $q->where('komunitas_relawan.id', $id))
            ->when($filter['wilayah_id'], fn ($q, $id) => $q->where('komunitas_relawan.wilayah_id', $id))
            ->when($filter['date_from'], fn ($q, $date) => $q->whereDate('distribusi_bantuan.tanggal', '>=', $date))
            ->when($filter['date_to'], fn ($q, $date) => $q->whereDate('distribusi_bantuan.tanggal', '<=', $date));
    }
}
