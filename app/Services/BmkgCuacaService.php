<?php

namespace App\Services;

use App\Models\Cuaca;
use App\Models\Wilayah;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BmkgCuacaService
{
    public const CACHE_PREFIX = 'alir.bmkg.cuaca.v1.';

    /**
     * Mengambil data cuaca BMKG untuk seluruh wilayah aktif, dengan cache & fallback database (NFR-08).
     *
     * @return array{wilayah: array<int, array<string, mixed>>, sumber_url: string, maritim_url: string}
     */
    public function semuaWilayah(): array
    {
        $daftar = Wilayah::aktif()->orderBy('nama_kelurahan')->get();
        /** @var Collection<int, Wilayah> $daftar */

        return [
            'wilayah' => $daftar->map(fn (Wilayah $w) => $this->untukWilayah($w))->values()->all(),
            'sumber_url' => 'https://data.bmkg.go.id/prakiraan-cuaca/',
            'maritim_url' => (string) config('alir.cuaca.bmkg_maritim_url', 'https://maritim.bmkg.go.id/'),
        ];
    }

    /**
     * Mengambil prakiraan per 3 jam & ringkasan terkini untuk satu wilayah.
     *
     * @return array<string, mixed>
     */
    public function untukWilayah(Wilayah $wilayah, bool $paksaSegar = false): array
    {
        $cacheKey = self::CACHE_PREFIX.$wilayah->id;
        $cacheMenit = max(15, (int) config('alir.cuaca.cache_menit', 180));

        if (! $paksaSegar && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $segar = $this->ambilDanSimpan($wilayah);
        if ($segar !== null) {
            Cache::put($cacheKey, $segar, now()->addMinutes($cacheMenit));

            return $segar;
        }

        // NFR-08: Fallback ke data terakhir di database bila API BMKG gagal atau timeout
        $cadangan = $this->dariDatabase($wilayah, true);
        if ($cadangan !== null) {
            Cache::put($cacheKey, $cadangan, now()->addMinutes(10));

            return $cadangan;
        }

        return $this->kosong($wilayah);
    }

    /**
     * Mengambil data dari API BMKG (atau driver 'fake' untuk Dusk) lalu menyimpan ke tabel cuaca.
     *
     * @return array<string, mixed>|null
     */
    public function ambilDanSimpan(Wilayah $wilayah): ?array
    {
        if (blank($wilayah->kode_adm4)) {
            return null;
        }

        $entries = config('alir.cuaca.driver') === 'fake'
            ? $this->entriFake($wilayah)
            : $this->ambilDariApiBmkg($wilayah);

        if ($entries === null || $entries === []) {
            return null;
        }

        $sekarang = CarbonImmutable::now('UTC');

        foreach ($entries as $idx => $item) {
            Cuaca::updateOrCreate(
                [
                    'wilayah_id' => $wilayah->id,
                    'sumber' => 'bmkg',
                    'jenis' => $idx === 0 ? 'terkini' : 'prakiraan',
                    'waktu_data' => $item['waktu_data'],
                ],
                [
                    'suhu_c' => $item['suhu_c'],
                    'kelembaban' => $item['kelembaban'],
                    'kondisi' => $item['kondisi'],
                    'curah_hujan_mm' => $item['curah_hujan_mm'],
                    'kecepatan_angin_kmh' => $item['kecepatan_angin_kmh'],
                    'pasang_laut_m' => null,
                    'diambil_pada' => $sekarang,
                ]
            );
        }

        return $this->formatKeluaran($wilayah, collect($entries), $sekarang, false);
    }

    /**
     * Memperbarui seluruh wilayah aktif dari BMKG (dipakai command terjadwal).
     *
     * @return array{berhasil: int, gagal: int}
     */
    public function perbaruiSemua(): array
    {
        $berhasil = 0;
        $gagal = 0;

        foreach (Wilayah::aktif()->orderBy('id')->get() as $wilayah) {
            $hasil = $this->ambilDanSimpan($wilayah);
            if ($hasil !== null) {
                $cacheMenit = max(15, (int) config('alir.cuaca.cache_menit', 180));
                Cache::put(self::CACHE_PREFIX.$wilayah->id, $hasil, now()->addMinutes($cacheMenit));
                $berhasil++;
            } else {
                $gagal++;
            }
        }

        return ['berhasil' => $berhasil, 'gagal' => $gagal];
    }

    /**
     * @return array<int, array<string, mixed>>|null
     */
    private function ambilDariApiBmkg(Wilayah $wilayah): ?array
    {
        $url = (string) config('alir.cuaca.bmkg_url', 'https://api.bmkg.go.id/publik/prakiraan-cuaca');
        $timeout = max(1, (int) config('alir.cuaca.timeout_detik', 4));

        try {
            $response = Http::timeout($timeout)
                ->connectTimeout(min(2, $timeout))
                ->acceptJson()
                ->get($url, ['adm4' => $wilayah->kode_adm4]);

            if (! $response->successful()) {
                return null;
            }

            $json = $response->json();
            if (! is_array($json)) {
                return null;
            }

            return $this->uraiResponsBmkg($json);
        } catch (Throwable $e) {
            Log::warning('Gagal mengambil prakiraan cuaca BMKG', [
                'wilayah_id' => $wilayah->id,
                'kode_adm4' => $wilayah->kode_adm4,
                'pesan' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Mengurai struktur JSON resmi BMKG (data[0].cuaca berisi array per hari berisi slot per 3 jam).
     *
     * @param  array<string, mixed>  $json
     * @return array<int, array<string, mixed>>
     */
    public function uraiResponsBmkg(array $json): array
    {
        $grupHari = $json['data'][0]['cuaca'] ?? null;
        if (! is_array($grupHari)) {
            return [];
        }

        $entries = [];

        foreach ($grupHari as $hari) {
            if (! is_array($hari)) {
                continue;
            }

            foreach ($hari as $slot) {
                if (! is_array($slot)) {
                    continue;
                }

                $waktuMentah = $slot['local_datetime'] ?? $slot['utc_datetime'] ?? $slot['datetime'] ?? null;
                if (! is_string($waktuMentah) || trim($waktuMentah) === '') {
                    continue;
                }

                try {
                    $waktu = CarbonImmutable::parse($waktuMentah, 'Asia/Jakarta')->setTimezone('Asia/Jakarta');
                } catch (Throwable) {
                    continue;
                }

                $entries[] = [
                    'waktu_data' => $waktu,
                    'suhu_c' => isset($slot['t']) && is_numeric($slot['t']) ? (float) $slot['t'] : null,
                    'kelembaban' => isset($slot['hu']) && is_numeric($slot['hu']) ? max(0, min(100, (int) $slot['hu'])) : null,
                    'kondisi' => isset($slot['weather_desc']) && is_string($slot['weather_desc']) && trim($slot['weather_desc']) !== ''
                        ? trim($slot['weather_desc'])
                        : 'Tidak diketahui',
                    'curah_hujan_mm' => isset($slot['tp']) && is_numeric($slot['tp']) ? (float) $slot['tp'] : null,
                    'kecepatan_angin_kmh' => isset($slot['ws']) && is_numeric($slot['ws']) ? (float) $slot['ws'] : null,
                ];
            }
        }

        usort($entries, fn (array $a, array $b) => $a['waktu_data']->timestamp <=> $b['waktu_data']->timestamp);

        return $entries;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function dariDatabase(Wilayah $wilayah, bool $cadangan): ?array
    {
        $rows = Cuaca::query()
            ->where('wilayah_id', $wilayah->id)
            ->where('sumber', 'bmkg')
            ->orderBy('waktu_data')
            ->get();
        /** @var Collection<int, Cuaca> $rows */

        if ($rows->isEmpty()) {
            return null;
        }

        $diambilPada = $rows->max('diambil_pada') ?? CarbonImmutable::now('UTC');
        $entries = $rows->map(function (Cuaca $c): array {
            $rawWaktu = $c->getRawOriginal('waktu_data') ?? $c->waktu_data?->format('Y-m-d H:i:s');

            return [
                'waktu_data' => CarbonImmutable::parse((string) $rawWaktu, 'Asia/Jakarta'),
                'suhu_c' => $c->suhu_c !== null ? (float) $c->suhu_c : null,
                'kelembaban' => $c->kelembaban,
                'kondisi' => $c->kondisi ?? 'Tidak diketahui',
                'curah_hujan_mm' => $c->curah_hujan_mm !== null ? (float) $c->curah_hujan_mm : null,
                'kecepatan_angin_kmh' => $c->kecepatan_angin_kmh !== null ? (float) $c->kecepatan_angin_kmh : null,
            ];
        });

        $diambilUtc = $diambilPada instanceof \DateTimeInterface
            ? CarbonImmutable::instance($diambilPada)
            : CarbonImmutable::parse((string) $diambilPada, config('app.timezone', 'UTC'));

        return $this->formatKeluaran($wilayah, $entries, $diambilUtc, $cadangan);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array<string, mixed>
     */
    private function formatKeluaran(Wilayah $wilayah, Collection $entries, mixed $diambilPada, bool $cadangan): array
    {
        $sekarang = CarbonImmutable::now('Asia/Jakarta');
        $terdekat = $entries->first(fn (array $e) => $e['waktu_data']->greaterThanOrEqualTo($sekarang->subHours(3)))
            ?? $entries->first();

        // TODO(S3): BMKG menyediakan prakiraan per 3 jam (tanpa interpolasi per jam).
        $tigaJam = $entries
            ->filter(fn (array $e) => $e['waktu_data']->greaterThanOrEqualTo($sekarang->subHours(3)))
            ->take(8)
            ->values();

        if ($tigaJam->isEmpty()) {
            $tigaJam = $entries->take(8)->values();
        }

        $harian = $entries
            ->groupBy(fn (array $e) => $e['waktu_data']->format('Y-m-d'))
            ->take(3)
            ->map(function (Collection $slotHari, string $tgl): array {
                $suhuMin = $slotHari->pluck('suhu_c')->filter(fn ($v) => $v !== null)->min();
                $suhuMax = $slotHari->pluck('suhu_c')->filter(fn ($v) => $v !== null)->max();
                $slotTengah = $slotHari->sortBy(fn (array $e) => abs($e['waktu_data']->hour - 12))->first();
                $dt = CarbonImmutable::parse($tgl, 'Asia/Jakarta')->locale('id');

                return [
                    'tanggal' => $tgl,
                    'label' => $dt->isToday() ? 'Hari ini' : $dt->isoFormat('ddd, D MMM'),
                    'kondisi' => $slotTengah['kondisi'] ?? 'Berawan',
                    'ikon' => self::ikonKondisi($slotTengah['kondisi'] ?? null, 12),
                    'suhu_min' => $suhuMin !== null ? (int) round((float) $suhuMin) : null,
                    'suhu_max' => $suhuMax !== null ? (int) round((float) $suhuMax) : null,
                ];
            })
            ->values()
            ->all();

        $diambilCarbon = ($diambilPada instanceof \DateTimeInterface
            ? CarbonImmutable::instance($diambilPada)
            : CarbonImmutable::parse((string) $diambilPada, config('app.timezone', 'UTC')))
            ->setTimezone('Asia/Jakarta')
            ->locale('id');

        return [
            'wilayah_id' => $wilayah->id,
            'nama' => $wilayah->nama_kelurahan,
            'kecamatan' => $wilayah->kecamatan,
            'kode_adm4' => $wilayah->kode_adm4,
            'tersedia' => true,
            'cadangan' => $cadangan,
            'diambil_pada' => $diambilCarbon->toIso8601String(),
            'diperbarui_label' => $diambilCarbon->translatedFormat('d M Y, H.i').' WIB',
            'terkini' => [
                'suhu_c' => $terdekat['suhu_c'] !== null ? (int) round((float) $terdekat['suhu_c']) : null,
                'kelembaban' => $terdekat['kelembaban'],
                'kondisi' => $terdekat['kondisi'] ?? 'Tidak diketahui',
                'ikon' => self::ikonKondisi($terdekat['kondisi'] ?? null, (int) $terdekat['waktu_data']->hour),
                'curah_hujan_mm' => $terdekat['curah_hujan_mm'],
                'kecepatan_angin_kmh' => $terdekat['kecepatan_angin_kmh'] !== null ? round((float) $terdekat['kecepatan_angin_kmh'], 1) : null,
                'jam_label' => $terdekat['waktu_data']->format('H.i').' WIB',
            ],
            'prakiraan_3jam' => $tigaJam->map(fn (array $e): array => [
                'jam' => $e['waktu_data']->format('H.i'),
                'tanggal' => $e['waktu_data']->format('d/m'),
                'suhu_c' => $e['suhu_c'] !== null ? (int) round((float) $e['suhu_c']) : null,
                'kelembaban' => $e['kelembaban'],
                'kondisi' => $e['kondisi'],
                'ikon' => self::ikonKondisi($e['kondisi'], (int) $e['waktu_data']->hour),
                'curah_hujan_mm' => $e['curah_hujan_mm'],
            ])->all(),
            'prakiraan_harian' => $harian,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function kosong(Wilayah $wilayah): array
    {
        return [
            'wilayah_id' => $wilayah->id,
            'nama' => $wilayah->nama_kelurahan,
            'kecamatan' => $wilayah->kecamatan,
            'kode_adm4' => $wilayah->kode_adm4,
            'tersedia' => false,
            'cadangan' => true,
            'diambil_pada' => null,
            'diperbarui_label' => 'Belum tersedia',
            'terkini' => null,
            'prakiraan_3jam' => [],
            'prakiraan_harian' => [],
        ];
    }

    /**
     * Data contoh deterministik hanya bila driver='fake' (pengujian Dusk terisolasi).
     *
     * @return array<int, array<string, mixed>>
     */
    private function entriFake(Wilayah $wilayah): array
    {
        $dasar = CarbonImmutable::now('Asia/Jakarta')->startOfHour();
        $offset = $wilayah->id % 3;
        $entries = [];

        for ($i = 0; $i < 24; $i++) {
            $waktu = $dasar->addHours($i * 3);
            $entries[] = [
                'waktu_data' => $waktu,
                'suhu_c' => 27 + (($i + $offset) % 4),
                'kelembaban' => 80 + (($i + $offset) % 10),
                'kondisi' => $i % 3 === 0 ? 'Hujan Ringan' : 'Berawan',
                'curah_hujan_mm' => $i % 3 === 0 ? 3.2 : 0.4,
                'kecepatan_angin_kmh' => 11.5 + $offset,
            ];
        }

        return $entries;
    }

    public static function ikonKondisi(?string $kondisi, int $jam = 12): string
    {
        $teks = mb_strtolower((string) $kondisi);
        $malam = $jam >= 18 || $jam < 5;

        return match (true) {
            str_contains($teks, 'petir') => 'cloud-lightning',
            str_contains($teks, 'lebat') || str_contains($teks, 'hujan sedang') => 'cloud-rain',
            str_contains($teks, 'hujan') || str_contains($teks, 'gerimis') => 'cloud-drizzle',
            str_contains($teks, 'berawan') || str_contains($teks, 'mendung') => 'cloud-sun',
            $malam => 'moon',
            default => 'sun',
        };
    }
}
