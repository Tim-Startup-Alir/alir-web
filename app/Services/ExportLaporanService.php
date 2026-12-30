<?php

namespace App\Services;

use App\Enums\StatusLaporan;
use App\Models\DistribusiBantuan;
use App\Models\Inventaris;
use App\Models\LaporanBanjir;
use App\Models\Penugasan;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExportLaporanService
{
    /** @return Builder<Model> */
    public function query(string $modul, array $filter, User $user): Builder
    {
        $query = match ($modul) {
            'laporan_banjir' => LaporanBanjir::query()->with(['wilayah', 'verifikator']),
            'penugasan' => Penugasan::query()->with(['laporanBanjir.wilayah', 'komunitasRelawan.wilayah']),
            'logistik' => DistribusiBantuan::query()->with(['komunitasRelawan.wilayah', 'laporanBanjir']),
            default => throw ValidationException::withMessages(['modul' => 'Modul ekspor tidak dikenal.']),
        };

        if ($user->role === User::ROLE_KOMUNITAS) {
            $komunitasId = $user->komunitasRelawan?->id;
            if (! $komunitasId) {
                return $query->whereRaw('1 = 0');
            }

            if ($modul === 'laporan_banjir') {
                $query->whereHas('penugasan', fn (Builder $q) => $q->where('komunitas_relawan_id', $komunitasId));
            } else {
                $query->where('komunitas_relawan_id', $komunitasId);
            }
        } elseif (filled($filter['komunitas_id'] ?? null)) {
            if ($modul === 'laporan_banjir') {
                $query->whereHas('penugasan', fn (Builder $q) => $q->where('komunitas_relawan_id', $filter['komunitas_id']));
            } else {
                $query->where('komunitas_relawan_id', $filter['komunitas_id']);
            }
        }

        if (filled($filter['wilayah_id'] ?? null)) {
            if ($modul === 'laporan_banjir') {
                $query->where('wilayah_id', $filter['wilayah_id']);
            } else {
                $query->whereHas('komunitasRelawan', fn (Builder $q) => $q->where('wilayah_id', $filter['wilayah_id']));
            }
        }

        $kolomTanggal = match ($modul) {
            'laporan_banjir' => 'created_at',
            'penugasan' => 'created_at',
            default => 'tanggal',
        };
        $query->when($filter['date_from'] ?? null, fn (Builder $q, $tanggal) => $q->whereDate($kolomTanggal, '>=', $tanggal))
            ->when($filter['date_to'] ?? null, fn (Builder $q, $tanggal) => $q->whereDate($kolomTanggal, '<=', $tanggal));

        if ($modul === 'laporan_banjir') {
            $search = trim((string) ($filter['q'] ?? ''));
            $query->when($search !== '', function (Builder $q) use ($search) {
                $q->where(function (Builder $match) use ($search) {
                    $match->where('kode_pelacakan', 'like', "%{$search}%")
                        ->orWhere('alamat_singkat', 'like', "%{$search}%")
                        ->orWhere('nama_pelapor', 'like', "%{$search}%")
                        ->orWhereHas('wilayah', fn (Builder $wilayah) => $wilayah->where('nama_kelurahan', 'like', "%{$search}%"));
                });
            })
                ->when($filter['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status))
                ->when($filter['severity'] ?? null, fn (Builder $q, $severity) => $q->where('severity', $severity));
        } elseif ($modul === 'penugasan') {
            $query->when($filter['status'] ?? null, fn (Builder $q, $status) => $q->where('stage', $status));
        }

        return $query;
    }

    /** @return array{baris: int, filter: array<string, string>, judul: string, sheets: array<string, array<int, array<string, mixed>>>} */
    public function ringkasan(string $modul, array $filter, User $user): array
    {
        $labelModul = match ($modul) {
            'laporan_banjir' => 'Laporan Banjir',
            'penugasan' => 'Penugasan Relawan',
            'logistik' => 'Logistik',
            default => throw ValidationException::withMessages(['modul' => 'Modul ekspor tidak dikenal.']),
        };
        $filterRingkas = $this->teksFilter($filter);

        if ($modul === 'logistik') {
            $stok = $this->barisStok($filter, $user);
            $distribusi = $this->barisDistribusi($filter, $user);

            return [
                'baris' => count($stok) + count($distribusi),
                'filter' => $filterRingkas,
                'judul' => $labelModul,
                'sheets' => ['Stok' => $stok, 'Distribusi' => $distribusi],
            ];
        }

        $rows = $modul === 'laporan_banjir'
            ? $this->barisLaporan($this->query($modul, $filter, $user), $user)
            : $this->barisPenugasan($this->query($modul, $filter, $user));

        return [
            'baris' => count($rows),
            'filter' => $filterRingkas,
            'judul' => $labelModul,
            'sheets' => [$labelModul => $rows],
        ];
    }

    public function jumlahBaris(string $modul, array $filter, User $user): int
    {
        if ($modul !== 'logistik') {
            return $this->query($modul, $filter, $user)->count();
        }

        return $this->queryStok($filter, $user)->count() + $this->query($modul, $filter, $user)->count();
    }

    public function labelModul(string $modul): string
    {
        return match ($modul) {
            'laporan_banjir' => 'Laporan Banjir',
            'penugasan' => 'Penugasan Relawan',
            'logistik' => 'Logistik',
            default => throw ValidationException::withMessages(['modul' => 'Modul ekspor tidak dikenal.']),
        };
    }

    /** @return array<string, string> */
    public function labelFilter(array $filter): array
    {
        return $this->teksFilter($filter);
    }

    /** @return array<int, array{nama: string, query: Builder, headings: array<int, string>, map: Closure}> */
    public function lembarExcel(string $modul, array $filter, User $user): array
    {
        if ($modul === 'laporan_banjir') {
            $query = $this->query($modul, $filter, $user)->orderBy('created_at');
            $contoh = $this->formatLaporan(new LaporanBanjir, $user);

            return [['nama' => $this->labelModul($modul), 'query' => $query, 'headings' => array_keys($contoh), 'map' => fn (LaporanBanjir $laporan) => $this->formatLaporan($laporan, $user)]];
        }
        if ($modul === 'penugasan') {
            $query = $this->query($modul, $filter, $user)->orderBy('created_at');
            $contoh = $this->formatPenugasan(new Penugasan);

            return [['nama' => $this->labelModul($modul), 'query' => $query, 'headings' => array_keys($contoh), 'map' => fn (Penugasan $penugasan) => $this->formatPenugasan($penugasan)]];
        }

        $stokQuery = $this->queryStok($filter, $user)->orderBy('inventaris.nama_barang');
        $distribusiQuery = $this->query('logistik', $filter, $user)->orderBy('tanggal');

        return [
            ['nama' => 'Stok', 'query' => $stokQuery, 'headings' => ['Komunitas', 'Nama barang', 'Kategori', 'Satuan', 'Stok saat ini', 'Stok minimum', 'Level'], 'map' => fn ($stok) => $this->formatStok($stok)],
            ['nama' => 'Distribusi', 'query' => $distribusiQuery, 'headings' => ['Tanggal', 'Komunitas', 'Item', 'Jumlah', 'Kode laporan'], 'map' => fn (DistribusiBantuan $item) => $this->formatDistribusi($item)],
        ];
    }

    /** @param Builder<LaporanBanjir> $query
     * @return array<int, array<string, mixed>>
     */
    private function barisLaporan(Builder $query, User $user): array
    {
        $baris = [];
        foreach ($query->orderBy('created_at')->get() as $laporan) {
            /** @var LaporanBanjir $laporan */
            $baris[] = $this->formatLaporan($laporan, $user);
        }

        return $baris;
    }

    private function formatLaporan(LaporanBanjir $laporan, User $user): array
    {
        $baris = [
            'Kode laporan' => $laporan->kode_pelacakan,
            'Tanggal lapor' => $laporan->created_at?->format('d-m-Y H:i'),
            'Kelurahan' => $laporan->wilayah?->nama_kelurahan,
            'Alamat singkat' => $laporan->alamat_singkat,
            'Keparahan' => ucfirst((string) $laporan->severity),
            'Jumlah warga' => $laporan->jumlah_warga,
            'Status' => StatusLaporan::labelDari($laporan->status),
            'Tingkat kepercayaan' => ucfirst((string) $laporan->tingkat_kepercayaan),
            'Waktu verifikasi' => $laporan->diverifikasi_pada?->format('d-m-Y H:i'),
            'Nama verifikator' => $laporan->verifikator?->name,
        ];

        if ($user->role === User::ROLE_ADMIN) {
            $baris['Nama pelapor'] = $laporan->nama_pelapor;
            $baris['Nomor WA pelapor'] = $this->maskWa($laporan->nomor_wa_pelapor);
        }

        return $baris;
    }

    /** @param Builder<Penugasan> $query
     * @return array<int, array<string, mixed>>
     */
    private function barisPenugasan(Builder $query): array
    {
        $baris = [];
        foreach ($query->orderBy('created_at')->get() as $penugasan) {
            /** @var Penugasan $penugasan */
            $baris[] = $this->formatPenugasan($penugasan);
        }

        return $baris;
    }

    private function formatPenugasan(Penugasan $penugasan): array
    {
        return [
            'Kode laporan' => $penugasan->laporanBanjir?->kode_pelacakan,
            'Komunitas' => $penugasan->komunitasRelawan?->nama,
            'Kelurahan' => $penugasan->komunitasRelawan?->wilayah?->nama_kelurahan,
            'Tahap' => ucfirst(str_replace('_', ' ', $penugasan->stage)),
            'Jumlah personel' => $penugasan->jumlah_personil_tugas,
            'Jarak (km)' => $penugasan->jarak_km,
            'Waktu diterima' => $penugasan->waktu_diterima?->format('d-m-Y H:i'),
            'Waktu menuju lokasi' => $penugasan->waktu_menuju_lokasi?->format('d-m-Y H:i'),
            'Waktu ditangani' => $penugasan->waktu_ditangani?->format('d-m-Y H:i'),
            'Waktu selesai' => $penugasan->waktu_selesai?->format('d-m-Y H:i'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function barisStok(array $filter, User $user): array
    {
        return $this->queryStok($filter, $user)->orderBy('inventaris.nama_barang')->get()
            ->map(fn ($item) => $this->formatStok($item))->all();
    }

    private function formatStok(object $item): array
    {
        $stok = (int) ($item->stok_masuk ?? 0) - (int) ($item->stok_keluar ?? 0);
        $minimum = (int) ($item->stok_minimum ?? 0);
        $batasKritis = intdiv($minimum * (int) config('alir.stok.persen_kritis', 50), 100);
        $level = $stok <= 0 || $stok <= $batasKritis ? 'Kritis' : ($stok <= $minimum ? 'Menipis' : 'Aman');

        return [
            'Komunitas' => $item->nama_komunitas,
            'Nama barang' => $item->nama_barang,
            'Kategori' => ucfirst((string) $item->kategori),
            'Satuan' => $item->satuan,
            'Stok saat ini' => $stok,
            'Stok minimum' => $item->stok_minimum,
            'Level' => $level,
        ];
    }

    /** @return Builder<Inventaris> */
    private function queryStok(array $filter, User $user): Builder
    {
        $mutasi = DB::table('mutasi_stok')->select('inventaris_id')
            ->selectRaw("SUM(CASE WHEN jenis = 'masuk' THEN jumlah ELSE 0 END) AS stok_masuk")
            ->selectRaw("SUM(CASE WHEN jenis = 'keluar' THEN jumlah ELSE 0 END) AS stok_keluar")
            ->when($filter['date_to'] ?? null, fn (\Illuminate\Database\Query\Builder $q, string $tanggal) => $q->whereDate('mutasi_stok.tanggal', '<=', $tanggal))
            ->groupBy('inventaris_id');

        $query = Inventaris::query()
            ->join('komunitas_relawan', 'komunitas_relawan.id', '=', 'inventaris.komunitas_relawan_id')
            ->leftJoinSub($mutasi, 'ringkasan_mutasi', 'ringkasan_mutasi.inventaris_id', '=', 'inventaris.id')
            ->select([
                'inventaris.id', 'inventaris.komunitas_relawan_id', 'inventaris.nama_barang', 'inventaris.kategori',
                'inventaris.satuan', 'inventaris.stok_minimum', 'komunitas_relawan.nama AS nama_komunitas',
            ])
            ->selectRaw('COALESCE(ringkasan_mutasi.stok_masuk, 0) AS stok_masuk')
            ->selectRaw('COALESCE(ringkasan_mutasi.stok_keluar, 0) AS stok_keluar');

        if ($user->role === User::ROLE_KOMUNITAS) {
            $query->where('inventaris.komunitas_relawan_id', $user->komunitasRelawan?->id ?? -1);
        } elseif (filled($filter['komunitas_id'] ?? null)) {
            $query->where('inventaris.komunitas_relawan_id', $filter['komunitas_id']);
        }
        if (filled($filter['wilayah_id'] ?? null)) {
            $query->where('komunitas_relawan.wilayah_id', $filter['wilayah_id']);
        }

        return $query;
    }

    /** @return array<int, array<string, mixed>> */
    private function barisDistribusi(array $filter, User $user): array
    {
        $baris = [];
        foreach ($this->query('logistik', $filter, $user)->orderBy('tanggal')->get() as $distribusi) {
            /** @var DistribusiBantuan $distribusi */
            $baris[] = $this->formatDistribusi($distribusi);
        }

        return $baris;
    }

    private function formatDistribusi(DistribusiBantuan $distribusi): array
    {
        /** @var Carbon|null $tanggal */
        $tanggal = $distribusi->tanggal;

        return [
            'Tanggal' => $tanggal?->format('d-m-Y'),
            'Komunitas' => $distribusi->komunitasRelawan?->nama,
            'Item' => $distribusi->item,
            'Jumlah' => $distribusi->jumlah,
            'Kode laporan' => $distribusi->laporanBanjir?->kode_pelacakan,
        ];
    }

    private function maskWa(?string $nomor): string
    {
        $bersih = preg_replace('/\D+/', '', (string) $nomor);
        if (strlen($bersih) < 7) {
            return $bersih !== '' ? $bersih : '—';
        }

        return substr($bersih, 0, 4).'-****-'.substr($bersih, -4);
    }

    /** @return array<string, string> */
    private function teksFilter(array $filter): array
    {
        $label = [
            'wilayah_id' => 'Wilayah', 'komunitas_id' => 'Komunitas', 'status' => 'Status',
            'severity' => 'Keparahan', 'q' => 'Pencarian', 'date_from' => 'Dari tanggal', 'date_to' => 'Sampai tanggal',
        ];

        return collect($label)->filter(fn ($judul, $kunci) => filled($filter[$kunci] ?? null))
            ->mapWithKeys(fn ($judul, $kunci) => [$judul => (string) $filter[$kunci]])->all();
    }
}
