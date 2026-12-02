<?php

namespace App\Services;

use App\Enums\StatusLaporan;
use App\Models\LaporanBanjir;
use App\Models\Posko;
use App\Support\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PetaPublikService
{
    /**
     * TODO(S6): Laporan terverifikasi dengan status penanganan aktif atau selesai.
     * Laporan menunggu_verifikasi, ditolak, dan digabung tidak pernah ditampilkan di peta publik.
     */
    public const STATUS_TAMPIL = ['terverifikasi', 'ditugaskan', 'ditangani', 'selesai'];

    private const LABEL_SEVERITY = [
        'ringan' => 'Ringan',
        'sedang' => 'Sedang',
        'berat' => 'Berat',
    ];

    /**
     * Mengembalikan daftar titik banjir terverifikasi yang aman untuk publik (NFR-12, NFR-13).
     *
     * @param  array<string, mixed>  $filter
     * @return array{data: array<int, array<string, mixed>>, counts: array<string, int>, meta: array<string, mixed>}
     */
    public function titikBanjir(array $filter = []): array
    {
        $presisi = (int) config('alir.peta_publik.presisi_desimal', 3);
        $batas = (int) config('alir.peta_publik.batas_marker', 300);

        $wilayahId = isset($filter['wilayah_id']) && $filter['wilayah_id'] !== ''
            ? (int) $filter['wilayah_id']
            : null;

        $statusFilter = isset($filter['status']) && in_array($filter['status'], self::STATUS_TAMPIL, true)
            ? (string) $filter['status']
            : null;

        $baseQuery = LaporanBanjir::query()
            ->select([
                'id',
                'wilayah_id',
                'latitude',
                'longitude',
                'severity',
                'jumlah_warga',
                'status',
                'tingkat_kepercayaan',
                'diverifikasi_pada',
                'created_at',
            ])
            ->with(['wilayah:id,nama_kelurahan'])
            ->whereIn('status', self::STATUS_TAMPIL)
            ->when($wilayahId, fn (Builder $q) => $q->where('wilayah_id', $wilayahId));

        if (
            isset($filter['south'], $filter['west'], $filter['north'], $filter['east'])
            && is_numeric($filter['south']) && is_numeric($filter['west'])
            && is_numeric($filter['north']) && is_numeric($filter['east'])
        ) {
            $south = (float) $filter['south'];
            $north = (float) $filter['north'];
            $west = (float) $filter['west'];
            $east = (float) $filter['east'];

            if ($south <= $north && $west <= $east) {
                $baseQuery->whereBetween('latitude', [$south, $north])
                    ->whereBetween('longitude', [$west, $east]);
            }
        }

        // Hitung ringkasan jumlah per status berdasarkan filter wilayah/bbox yang sedang aktif
        $countsRaw = (clone $baseQuery)
            ->reorder()
            ->select([DB::raw('status'), DB::raw('COUNT(*) as total')])
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        $counts = [];
        foreach (self::STATUS_TAMPIL as $st) {
            $counts[$st] = (int) ($countsRaw[$st] ?? 0);
        }

        $rows = (clone $baseQuery)
            ->when($statusFilter, fn (Builder $q) => $q->where('status', $statusFilter))
            ->latest('diverifikasi_pada')
            ->latest('id')
            ->limit($batas)
            ->get();

        $poskoAktif = $this->poskoPublik();

        $data = $rows->map(function (LaporanBanjir $laporan) use ($presisi, $poskoAktif): array {
            // TODO(S5): Pembulatan koordinat publik dilakukan di server (default 3 desimal, ~110 m).
            $latBulat = round((float) $laporan->latitude, $presisi);
            $lngBulat = round((float) $laporan->longitude, $presisi);
            $waktuRef = $laporan->diverifikasi_pada ?? $laporan->created_at;

            $poskoTerdekat = $this->cariPoskoTerdekat($latBulat, $lngBulat, $poskoAktif);

            // S10: Tanpa ID berurutan, kode pelacakan, foto, kontak pelapor, maupun catatan bebas.
            return [
                'key' => $this->kunciPublik('laporan', (int) $laporan->id),
                'wilayah_id' => (int) $laporan->wilayah_id,
                'kelurahan' => $laporan->wilayah?->nama_kelurahan ?? 'Pekalongan',
                'status' => $laporan->status,
                'status_label' => StatusLaporan::labelDari($laporan->status),
                'severity' => $laporan->severity,
                'severity_label' => self::LABEL_SEVERITY[$laporan->severity] ?? ucfirst((string) $laporan->severity),
                'jumlah_warga' => (int) $laporan->jumlah_warga,
                'tingkat_kepercayaan' => $laporan->tingkat_kepercayaan,
                'latitude' => $latBulat,
                'longitude' => $lngBulat,
                'diverifikasi_pada' => $waktuRef?->toIso8601String(),
                'waktu_relatif' => $waktuRef?->locale('id')->diffForHumans() ?? 'Baru diverifikasi',
                'posko_terdekat' => $poskoTerdekat,
            ];
        })->values()->all();

        return [
            'data' => $data,
            'counts' => $counts,
            'meta' => [
                'presisi_desimal' => $presisi,
                'batas' => $batas,
            ],
        ];
    }

    /**
     * Daftar posko dan area layanan komunitas yang mengizinkan tampil publik (FR-29, NFR-12).
     *
     * @return array<int, array<string, mixed>>
     */
    public function poskoPublik(): array
    {
        return Cache::remember(PoskoKomunitasService::CACHE_KEY_POSKO_PUBLIK, now()->addMinutes(5), function (): array {
            $presisi = (int) config('alir.peta_publik.presisi_desimal', 3);

            return Posko::query()
                ->select(['id', 'komunitas_relawan_id', 'nama', 'latitude', 'longitude', 'radius_m'])
                ->with(['komunitasRelawan:id,nama'])
                ->whereHas('komunitasRelawan', function (Builder $q): void {
                    $q->aktif()->where('izin_tampil_publik', true);
                })
                ->orderBy('id')
                ->get()
                ->map(fn (Posko $posko): array => [
                    'key' => $this->kunciPublik('posko', (int) $posko->id),
                    'nama' => $posko->nama,
                    'komunitas' => $posko->komunitasRelawan?->nama ?? 'Komunitas Relawan',
                    'latitude' => round((float) $posko->latitude, $presisi),
                    'longitude' => round((float) $posko->longitude, $presisi),
                    'radius_m' => (int) $posko->radius_m,
                ])
                ->values()
                ->all();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $poskoList
     * @return array{nama: string, jarak_m: int}|null
     */
    private function cariPoskoTerdekat(float $lat, float $lng, array $poskoList): ?array
    {
        $terdekat = null;
        $jarakMin = null;

        foreach ($poskoList as $posko) {
            $jarak = Geo::jarakMeter($lat, $lng, (float) $posko['latitude'], (float) $posko['longitude']);
            if ($jarakMin === null || $jarak < $jarakMin) {
                $jarakMin = $jarak;
                $terdekat = [
                    'nama' => $posko['nama'],
                    'jarak_m' => (int) round($jarak),
                ];
            }
        }

        return $terdekat;
    }

    private function kunciPublik(string $jenis, int $id): string
    {
        return substr(hash_hmac('sha256', "{$jenis}:{$id}", (string) config('app.key')), 0, 12);
    }
}
