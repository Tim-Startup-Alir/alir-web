<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BmkgMaritimService
{
    public const CACHE_KEY = 'alir.bmkg.maritim.ringkasan.v3';

    public const CACHE_CADANGAN_KEY = 'alir.bmkg.maritim.cadangan.v3';

    private const NAMA_BULAN = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    private const NAMA_BULAN_PANJANG = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const NAMA_HARI = [
        'Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu',
    ];

    /**
     * Mengambil ringkasan data maritim (pelabuhan XK018 & peringatan dini rob BMKG).
     */
    public function ringkasan(): array
    {
        if (config('alir.cuaca.driver') === 'fake') {
            return $this->siapkanUntukTampilan($this->dataFake());
        }

        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $this->siapkanUntukTampilan($cached);
        }

        return $this->ambilDanSimpan();
    }

    /**
     * Memaksa pembaruan data maritim dari BMKG Maritim API.
     */
    public function perbarui(): array
    {
        if (config('alir.cuaca.driver') === 'fake') {
            return $this->siapkanUntukTampilan($this->dataFake());
        }

        return $this->ambilDanSimpan();
    }

    /**
     * Mengambil payload JSON pelabuhan dan peringatan banjir rob BMKG lalu menyimpannya ke cache + cadangan.
     */
    public function ambilDanSimpan(): array
    {
        $timeout = max(2, (int) config('alir.cuaca.timeout_detik', 4));
        $cacheMenit = max(15, (int) config('alir.cuaca.cache_menit', 180));
        $kodePelabuhan = (string) config('alir.cuaca.maritim_pelabuhan_kode', 'XK018');
        $pelabuhanUrl = rtrim((string) config('alir.cuaca.maritim_pelabuhan_url'), '/').'/'.$kodePelabuhan.'.json';
        $robUrl = (string) config('alir.cuaca.maritim_rob_url');

        $pelabuhanJson = $this->ambilJson($pelabuhanUrl, $timeout, 'pelabuhan');
        $robJson = $this->ambilJson($robUrl, $timeout, 'peringatan_rob');

        $pelabuhanData = is_array($pelabuhanJson) ? $this->uraiPelabuhan($pelabuhanJson, $kodePelabuhan) : null;
        if ($pelabuhanData !== null) {
            $tanggalPrakiraan = array_column($pelabuhanData['harian'], 'tanggal');
            if ($tanggalPrakiraan === [] || max($tanggalPrakiraan) < Carbon::now('Asia/Jakarta')->toDateString()) {
                Log::warning('Prakiraan BMKG Maritim sudah kedaluwarsa', ['kode' => $kodePelabuhan]);
                $pelabuhanData = null;
            }
        }
        if ($pelabuhanData === null) {
            $hasil = $this->pakaiCadanganAtauKosong();
            if (is_array($robJson)) {
                $hasil['peringatan_rob'] = $this->uraiPeringatanRob($robJson);
            }
            // Batasi percobaan ulang ketika API gagal, termasuk saat cadangan sudah kedaluwarsa.
            Cache::put(self::CACHE_KEY, $hasil, now()->addMinutes(10));

            return $this->siapkanUntukTampilan($hasil);
        }

        $cadanganSebelumnya = Cache::get(self::CACHE_CADANGAN_KEY);
        $peringatanRob = is_array($robJson)
            ? $this->uraiPeringatanRob($robJson)
            : (is_array($cadanganSebelumnya['peringatan_rob'] ?? null)
                ? $cadanganSebelumnya['peringatan_rob']
                : $this->uraiPeringatanRob(null));

        $pelabuhanData['harian'] = $this->lengkapiStatusRobHarian($pelabuhanData['harian'] ?? [], $peringatanRob);

        $hasil = array_merge($pelabuhanData, [
            'ok' => true,
            'tersedia' => true,
            'cadangan' => false,
            'sumber_url' => (string) config('alir.cuaca.bmkg_maritim_url', 'https://maritim.bmkg.go.id/'),
            'pelabuhan_url' => $pelabuhanUrl,
            'rob_url' => $robUrl,
            'diambil_pada' => Carbon::now('Asia/Jakarta')->toIso8601String(),
            'peringatan_rob' => $peringatanRob,
            'kalender_bulan' => $this->kalenderBulan(),
        ]);

        Cache::put(self::CACHE_KEY, $hasil, now()->addMinutes($cacheMenit));
        Cache::forever(self::CACHE_CADANGAN_KEY, $hasil);

        return $this->siapkanUntukTampilan($hasil);
    }

    /**
     * Mengambil JSON dari endpoint BMKG Maritim dengan timeout pendek (NFR-08).
     */
    private function ambilJson(string $url, int $timeout, string $konteks): ?array
    {
        if ($url === '') {
            return null;
        }

        try {
            $response = Http::timeout($timeout)
                ->withUserAgent('ALIR/1.0')
                ->acceptJson()
                ->get($url);
            if (! $response->successful()) {
                Log::warning('BMKG Maritim mengembalikan status non-sukses', [
                    'konteks' => $konteks,
                    'status' => $response->status(),
                    'url' => $url,
                ]);

                return null;
            }

            $json = $response->json();

            return is_array($json) ? $json : null;
        } catch (Throwable $e) {
            Log::warning('Gagal mengakses BMKG Maritim API', [
                'konteks' => $konteks,
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Mem-parsing JSON prakiraan pelabuhan BMKG (forecast_day1..4) menjadi struktur WIB siap tampil.
     */
    public function uraiPelabuhan(array $json, string $kodeFallback = 'XK018'): ?array
    {
        $day1Raw = $json['forecast_day1'] ?? null;
        if (! is_array($day1Raw) || $day1Raw === []) {
            return null;
        }

        $kode = (string) ($json['code'] ?? $kodeFallback);
        $nama = trim((string) ($json['name']['id'] ?? 'Pelabuhan Perikanan Nusantara'));
        if ($kode === 'XK018' && ! str_contains(strtolower($nama), 'pekalongan')) {
            $nama .= ' Pekalongan';
        }

        $perJam24 = $this->petakanDaftarPrakiraan($day1Raw, 24);
        if ($perJam24 === []) {
            return null;
        }

        $semuaByIso = [];
        foreach ($perJam24 as $item) {
            $semuaByIso[$item['waktu_iso']] = $item;
        }
        foreach (['forecast_day2-4', 'forecast_day2', 'forecast_day3', 'forecast_day4'] as $kunciHari) {
            $hariRaw = $json[$kunciHari] ?? null;
            if (! is_array($hariRaw) || $hariRaw === []) {
                continue;
            }
            foreach ($this->petakanDaftarPrakiraan($hariRaw) as $item) {
                $semuaByIso[$item['waktu_iso']] ??= $item;
            }
        }
        $semuaEntri = array_values($semuaByIso);
        usort($semuaEntri, fn (array $a, array $b) => strcmp($a['waktu_iso'], $b['waktu_iso']));

        $pasangTertinggi = $this->cariEkstremPasang($perJam24, true);
        $pasangTerendah = $this->cariEkstremPasang($perJam24, false);
        $saatIni = $this->pilihTitikSaatIni($perJam24);
        $gelombangMaks = $this->cariMaksKolom($perJam24, 'tinggi_gelombang_m');
        $arusMaks = $this->cariMaksKolom($perJam24, 'arus_ms');

        $diterbitkanDt = $this->parseWaktuWib($json['issued'] ?? null);

        return [
            'kode' => $kode,
            'nama' => $nama,
            'diterbitkan_wib' => $diterbitkanDt ? $this->formatTanggalJamWib($diterbitkanDt) : null,
            'pasang_tertinggi_m' => $pasangTertinggi['pasang_m'],
            'jam_pasang_tertinggi' => $pasangTertinggi['jam_label'],
            'hari_pasang_tertinggi' => $pasangTertinggi['hari_label'],
            'pasang_terendah_m' => $pasangTerendah['pasang_m'],
            'jam_pasang_terendah' => $pasangTerendah['jam_label'],
            'hari_pasang_terendah' => $pasangTerendah['hari_label'],
            'gelombang_maks_m' => $gelombangMaks,
            'kategori_gelombang' => $saatIni['kategori_gelombang'] ?? ($perJam24[0]['kategori_gelombang'] ?? null),
            'arus_maks_ms' => $arusMaks,
            'arus_arah' => $saatIni['arus_arah'] ?? ($perJam24[0]['arus_arah'] ?? null),
            'saat_ini' => $saatIni,
            'per_jam_24' => $perJam24,
            'harian' => $this->ringkasHarian($semuaEntri),
        ];
    }

    /**
     * Mem-parsing peringatan dini banjir pesisir / rob BMKG untuk Pekalongan & Jawa Tengah.
     */
    public function uraiPeringatanRob(?array $json): array
    {
        if (! is_array($json) || ! is_array($json['daily_forecasts'] ?? null)) {
            return [
                'tersedia' => false,
                'judul' => 'Peringatan Dini Banjir Pesisir (Rob) BMKG',
                'ringkasan_kondisi' => null,
                'rekomendasi' => null,
                'berlaku_mulai' => null,
                'berlaku_sampai' => null,
                'pekalongan_terdampak' => false,
                'jateng_terdampak' => false,
                'daftar_pekalongan' => [],
                'daftar_jateng' => [],
            ];
        }

        $areaPekalongan = [];
        $areaJateng = [];

        foreach ($json['daily_forecasts'] as $harian) {
            $tanggal = (string) ($harian['date'] ?? '');
            $areas = $harian['areas'] ?? [];
            if (! is_array($areas)) {
                continue;
            }

            foreach ($areas as $area) {
                if (! is_array($area)) {
                    continue;
                }

                $provinsi = trim((string) ($area['provinsi'] ?? ''));
                $kabkota = trim((string) ($area['kabkota'] ?? ''));
                $kecamatan = trim((string) ($area['kecamatan'] ?? ''));

                $isPekalongan = str_contains(strtolower($kabkota), 'pekalongan')
                    || str_contains(strtolower($kecamatan), 'pekalongan');
                $isJateng = strtolower($provinsi) === 'jawa tengah' || $isPekalongan;

                if (! $isJateng) {
                    continue;
                }

                $label = $kecamatan !== '' ? "{$kecamatan} ({$kabkota})" : $kabkota;
                if ($isPekalongan) {
                    $areaPekalongan[$label] = $this->gabungTanggalArea($areaPekalongan[$label] ?? null, $label, $kabkota, $kecamatan, $tanggal);
                } else {
                    $areaJateng[$label] = $this->gabungTanggalArea($areaJateng[$label] ?? null, $label, $kabkota, $kecamatan, $tanggal);
                }
            }
        }

        return [
            'tersedia' => true,
            'judul' => (string) ($json['title']['id'] ?? 'Peringatan Dini Banjir Pesisir (Rob) BMKG'),
            'ringkasan_kondisi' => $json['condition']['id'] ?? null,
            'rekomendasi' => $json['recommendation']['id'] ?? null,
            'berlaku_mulai' => $json['validity']['start'] ?? null,
            'berlaku_sampai' => $json['validity']['end'] ?? null,
            'pekalongan_terdampak' => $areaPekalongan !== [],
            'jateng_terdampak' => ($areaPekalongan !== []) || ($areaJateng !== []),
            'daftar_pekalongan' => array_values($areaPekalongan),
            'daftar_jateng' => array_values($areaJateng),
        ];
    }

    private function gabungTanggalArea(?array $eksisting, string $label, string $kabkota, string $kecamatan, string $tanggal): array
    {
        $item = $eksisting ?? [
            'label' => $label,
            'kabkota' => $kabkota,
            'kecamatan' => $kecamatan,
            'tanggal' => [],
        ];

        if ($tanggal !== '' && ! in_array($tanggal, $item['tanggal'], true)) {
            $item['tanggal'][] = $tanggal;
        }

        return $item;
    }

    /**
     * Mengonversi array titik prakiraan mentah BMKG Maritim menjadi array terurut dalam zona waktu WIB.
     */
    private function petakanDaftarPrakiraan(array $rows, ?int $batas = null): array
    {
        $hasil = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $dtWib = $this->parseWaktuWib($row['time'] ?? null);
            if ($dtWib === null) {
                continue;
            }

            $hasil[] = [
                'waktu_iso' => $dtWib->toIso8601String(),
                'tanggal' => $dtWib->toDateString(),
                'hari_label' => $this->formatHariTanggal($dtWib),
                'jam_label' => $dtWib->format('H.i'),
                'cuaca' => (string) ($row['weather'] ?? ''),
                'suhu_c' => isset($row['temp_avg']) ? (int) round((float) $row['temp_avg']) : null,
                'kelembapan' => isset($row['rh_avg']) ? (int) round((float) $row['rh_avg']) : null,
                'angin_dari' => (string) ($row['wind_from'] ?? ''),
                'angin_knot' => isset($row['wind_speed']) ? (int) round((float) $row['wind_speed']) : null,
                'hembusan_knot' => isset($row['wind_gust']) ? (int) round((float) $row['wind_gust']) : null,
                'kategori_gelombang' => (string) ($row['wave_cat'] ?? ''),
                'tinggi_gelombang_m' => isset($row['wave_height']) ? round((float) $row['wave_height'], 2) : null,
                'arus_arah' => (string) ($row['current_to'] ?? ''),
                'arus_ms' => isset($row['current_speed']) ? round((float) $row['current_speed'], 2) : null,
                'pasang_m' => isset($row['tides']) ? round((float) $row['tides'], 2) : null,
            ];

            if ($batas !== null && count($hasil) >= $batas) {
                break;
            }
        }

        return $hasil;
    }

    private function parseWaktuWib(?string $raw): ?Carbon
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $bersih = trim(str_replace('UTC', '', $raw));

        try {
            return Carbon::parse($bersih, 'UTC')->setTimezone('Asia/Jakarta');
        } catch (Throwable) {
            return null;
        }
    }

    private function formatHariTanggal(Carbon $dt): string
    {
        $hari = self::NAMA_HARI[$dt->dayOfWeek] ?? $dt->format('D');
        $bulan = self::NAMA_BULAN[$dt->month] ?? $dt->format('M');

        return "{$hari}, {$dt->day} {$bulan}";
    }

    private function formatTanggalJamWib(Carbon $dt): string
    {
        $bulan = self::NAMA_BULAN[$dt->month] ?? $dt->format('M');

        return "{$dt->day} {$bulan} ".$dt->format('H.i').' WIB';
    }

    private function cariEkstremPasang(array $items, bool $maksimum): array
    {
        $terpilih = ['pasang_m' => null, 'jam_label' => null, 'hari_label' => null];

        foreach ($items as $item) {
            $nilai = $item['pasang_m'] ?? null;
            if ($nilai === null) {
                continue;
            }

            if ($terpilih['pasang_m'] === null) {
                $terpilih = [
                    'pasang_m' => $nilai,
                    'jam_label' => $item['jam_label'],
                    'hari_label' => $item['hari_label'] ?? null,
                ];

                continue;
            }

            $lebihEkstrem = $maksimum ? ($nilai > $terpilih['pasang_m']) : ($nilai < $terpilih['pasang_m']);
            if ($lebihEkstrem) {
                $terpilih = [
                    'pasang_m' => $nilai,
                    'jam_label' => $item['jam_label'],
                    'hari_label' => $item['hari_label'] ?? null,
                ];
            }
        }

        return $terpilih;
    }

    private function cariMaksKolom(array $items, string $kolom): ?float
    {
        $nilai = array_values(array_filter(array_column($items, $kolom), fn ($v) => $v !== null));

        return $nilai === [] ? null : (float) max($nilai);
    }

    private function pilihTitikSaatIni(array $items): ?array
    {
        if ($items === []) {
            return null;
        }

        $sekarang = Carbon::now('Asia/Jakarta')->timestamp;
        $terdekat = $items[0];
        $selisihTerkecil = PHP_INT_MAX;

        foreach ($items as $item) {
            $ts = Carbon::parse($item['waktu_iso'])->timestamp;
            $selisih = abs($ts - $sekarang);
            if ($selisih < $selisihTerkecil) {
                $selisihTerkecil = $selisih;
                $terdekat = $item;
            }
        }

        return $terdekat;
    }

    private function ringkasHarian(array $semuaEntri): array
    {
        $grup = [];
        foreach ($semuaEntri as $item) {
            $grup[$item['tanggal']][] = $item;
        }

        $ringkasan = [];
        foreach (array_slice($grup, 0, 4, true) as $tanggal => $items) {
            $tertinggi = $this->cariEkstremPasang($items, true);
            $terendah = $this->cariEkstremPasang($items, false);
            $dt = Carbon::parse($tanggal, 'Asia/Jakarta');
            $hariLengkap = self::NAMA_HARI[$dt->dayOfWeek] ?? $dt->format('D');
            $ringkasan[] = [
                'tanggal' => $tanggal,
                'tanggal_angka' => $dt->day,
                'bulan_singkat' => self::NAMA_BULAN[$dt->month] ?? $dt->format('M'),
                'hari_singkat' => mb_substr($hariLengkap, 0, 3),
                'hari_label' => $items[0]['hari_label'] ?? $tanggal,
                'pasang_tertinggi_m' => $tertinggi['pasang_m'],
                'jam_pasang_tertinggi' => $tertinggi['jam_label'],
                'pasang_terendah_m' => $terendah['pasang_m'],
                'jam_pasang_terendah' => $terendah['jam_label'],
                'gelombang_maks_m' => $this->cariMaksKolom($items, 'tinggi_gelombang_m'),
                'arus_maks_ms' => $this->cariMaksKolom($items, 'arus_ms'),
                'arus_arah' => $items[0]['arus_arah'] ?? null,
                'kategori_gelombang' => $items[0]['kategori_gelombang'] ?? null,
                'jumlah_titik' => count($items),
                'resolusi_label' => count($items) >= 12 ? 'Per jam' : 'Per 3 jam',
            ];
        }

        return $ringkasan;
    }

    /**
     * Memetakan status peringatan dini banjir pesisir resmi BMKG ke masing-masing tanggal pada horizon 4 hari.
     */
    private function lengkapiStatusRobHarian(array $harian, array $peringatanRob): array
    {
        $robTersedia = (bool) ($peringatanRob['tersedia'] ?? false);
        $daftarPekalongan = $peringatanRob['daftar_pekalongan'] ?? [];
        $daftarJateng = $peringatanRob['daftar_jateng'] ?? [];

        return array_map(function (array $hari) use ($robTersedia, $daftarPekalongan, $daftarJateng, $peringatanRob): array {
            $tanggal = (string) ($hari['tanggal'] ?? '');
            $berlaku = $robTersedia
                && $tanggal >= ($peringatanRob['berlaku_mulai'] ?? '9999-12-31')
                && $tanggal <= ($peringatanRob['berlaku_sampai'] ?? '0000-01-01');
            $areaPekalongan = array_values(array_map(
                fn (array $a) => $a['label'],
                array_filter($daftarPekalongan, fn (array $a) => $berlaku && in_array($tanggal, $a['tanggal'] ?? [], true))
            ));
            $areaJateng = array_values(array_map(
                fn (array $a) => $a['label'],
                array_filter($daftarJateng, fn (array $a) => $berlaku && in_array($tanggal, $a['tanggal'] ?? [], true))
            ));

            if ($areaPekalongan !== []) {
                $status = 'pekalongan';
                $label = 'Peringatan Rob Pekalongan';
            } elseif ($areaJateng !== []) {
                $status = 'jateng';
                $label = 'Pantauan Rob Jateng';
            } elseif ($berlaku) {
                $status = 'aman';
                $label = 'Pekalongan Tidak Tercantum';
            } else {
                $status = 'tidak_tersedia';
                $label = 'Info Rob Belum Tersedia';
            }

            return array_merge($hari, [
                'rob_status' => $status,
                'rob_label' => $label,
                'rob_pekalongan_area' => $areaPekalongan,
                'rob_jateng_area' => $areaJateng,
            ]);
        }, $harian);
    }

    /**
     * Validasi ulang tanggal setiap kali data disajikan, termasuk cache lama.
     * Cadangan mentah dipertahankan untuk penelusuran, bukan sebagai kondisi terkini.
     */
    private function siapkanUntukTampilan(array $data): array
    {
        $sekarang = Carbon::now('Asia/Jakarta');
        $hariIni = $sekarang->toDateString();
        $semulaTersedia = (bool) ($data['tersedia'] ?? false);
        $data['kalender_bulan'] = $this->kalenderBulan($sekarang);
        $diambil = $this->parseWaktuWib($data['diambil_pada'] ?? null);
        $data['diambil_label'] = $diambil ? $this->formatTanggalJamWib($diambil) : null;
        $data['harian'] = array_values(array_filter(
            $data['harian'] ?? [],
            fn (array $hari) => ($hari['tanggal'] ?? '') >= $hariIni
        ));

        $perJam = $data['per_jam_24'] ?? [];
        $akhir = $perJam ? $this->parseWaktuWib($perJam[array_key_last($perJam)]['waktu_iso'] ?? null) : null;
        if ($akhir === null || $akhir->copy()->addHour()->lessThanOrEqualTo($sekarang)) {
            $data['per_jam_24'] = [];
            foreach (['saat_ini', 'pasang_tertinggi_m', 'jam_pasang_tertinggi', 'hari_pasang_tertinggi',
                'pasang_terendah_m', 'jam_pasang_terendah', 'hari_pasang_terendah',
                'gelombang_maks_m', 'kategori_gelombang', 'arus_maks_ms', 'arus_arah'] as $kolom) {
                $data[$kolom] = null;
            }
        } else {
            $awal = $this->parseWaktuWib($perJam[0]['waktu_iso'] ?? null);
            $data['saat_ini'] = $awal && $awal->lessThanOrEqualTo($sekarang)
                ? $this->pilihTitikSaatIni($perJam) : null;
        }
        $data['tersedia'] = $data['harian'] !== [] || ! empty($data['per_jam_24']);
        $data['kedaluwarsa'] = ($semulaTersedia || ($data['kedaluwarsa'] ?? false)) && ! $data['tersedia'];
        $data['ok'] = ($data['ok'] ?? false) && ! $data['kedaluwarsa'];

        $rob = $data['peringatan_rob'] ?? $this->uraiPeringatanRob(null);
        $mulai = $rob['berlaku_mulai'] ?? null;
        $sampai = $rob['berlaku_sampai'] ?? null;
        $rob['kedaluwarsa'] = is_string($sampai) && $sampai < $hariIni;
        $rob['tersedia'] = ($rob['tersedia'] ?? false) && is_string($mulai)
            && is_string($sampai) && $mulai <= $sampai && ! $rob['kedaluwarsa'];
        $rob['aktif'] = $rob['tersedia'] && $mulai <= $hariIni;
        // Status hero hanya mencerminkan wilayah yang tercantum untuk hari ini.
        foreach (['pekalongan', 'jateng'] as $wilayah) {
            $rob[$wilayah.'_terdampak'] = $rob['aktif'] && collect($rob['daftar_'.$wilayah] ?? [])
                ->contains(fn (array $area) => in_array($hariIni, $area['tanggal'] ?? [], true));
        }
        $rob['jateng_terdampak'] = $rob['jateng_terdampak'] || $rob['pekalongan_terdampak'];
        $data['peringatan_rob'] = $rob;
        $data['harian'] = $this->lengkapiStatusRobHarian($data['harian'], $rob);

        return $data;
    }

    /**
     * Menyusun struktur kalender bulan berjalan (30/31 hari) untuk dipadukan dengan horizon 4 hari BMKG.
     */
    public function kalenderBulan(?Carbon $sekarang = null): array
    {
        $now = ($sekarang ?? Carbon::now('Asia/Jakarta'))->copy()->setTimezone('Asia/Jakarta');
        $awalBulan = $now->copy()->startOfMonth();
        $bulanNama = self::NAMA_BULAN_PANJANG[$now->month] ?? $now->format('F');
        $hariList = [];

        for ($d = 1; $d <= $awalBulan->daysInMonth; $d++) {
            $dt = $awalBulan->copy()->day($d);
            $hariNama = self::NAMA_HARI[$dt->dayOfWeek] ?? $dt->format('D');
            $bulanSingkat = self::NAMA_BULAN[$dt->month] ?? $dt->format('M');
            $hariList[] = [
                'tanggal' => $dt->toDateString(),
                'hari_angka' => $d,
                'hari_label' => "{$hariNama}, {$d} {$bulanSingkat}",
                'tanggal_panjang' => "{$hariNama}, {$d} {$bulanNama} {$dt->year}",
                'is_hari_ini' => $dt->isSameDay($now),
            ];
        }

        return [
            'tahun' => $now->year,
            'bulan' => $now->month,
            'label_bulan' => "{$bulanNama} {$now->year}",
            'jumlah_hari' => $awalBulan->daysInMonth,
            'offset_awal' => $awalBulan->dayOfWeekIso - 1,
            'hari_ini' => $now->toDateString(),
            'hari' => $hariList,
        ];
    }

    private function pakaiCadanganAtauKosong(): array
    {
        $cadangan = Cache::get(self::CACHE_CADANGAN_KEY);
        if (is_array($cadangan) && ($cadangan['tersedia'] ?? false) === true) {
            return array_merge($cadangan, [
                'ok' => false,
                'cadangan' => true,
                'kalender_bulan' => $this->kalenderBulan(),
            ]);
        }

        return $this->strukturKosong();
    }

    private function strukturKosong(): array
    {
        return [
            'ok' => false,
            'tersedia' => false,
            'cadangan' => false,
            'kode' => (string) config('alir.cuaca.maritim_pelabuhan_kode', 'XK018'),
            'nama' => 'Pelabuhan Perikanan Nusantara Pekalongan',
            'diterbitkan_wib' => null,
            'sumber_url' => (string) config('alir.cuaca.bmkg_maritim_url', 'https://maritim.bmkg.go.id/'),
            'pasang_tertinggi_m' => null,
            'jam_pasang_tertinggi' => null,
            'pasang_terendah_m' => null,
            'jam_pasang_terendah' => null,
            'gelombang_maks_m' => null,
            'kategori_gelombang' => null,
            'arus_maks_ms' => null,
            'arus_arah' => null,
            'saat_ini' => null,
            'per_jam_24' => [],
            'harian' => [],
            'peringatan_rob' => $this->uraiPeringatanRob(null),
            'kalender_bulan' => $this->kalenderBulan(),
        ];
    }

    /**
     * Data maritim deterministik untuk pengujian & Dusk (ALIR_CUACA_DRIVER=fake).
     */
    private function dataFake(): array
    {
        $mulaiUtc = Carbon::now('UTC')->startOfDay();
        $day1 = [];
        $kurvaPasang = [
            0.01, 0.08, 0.16, 0.24, 0.31, 0.36, 0.34, 0.27,
            0.18, 0.07, -0.04, -0.12, -0.18, -0.15, -0.08, 0.02,
            0.12, 0.21, 0.26, 0.23, 0.16, 0.09, 0.03, -0.01,
        ];

        foreach ($kurvaPasang as $jam => $pasang) {
            $day1[] = [
                'time' => $mulaiUtc->copy()->addHours($jam)->format('Y-m-d H:00').' UTC',
                'weather' => $jam >= 9 && $jam <= 14 ? 'Hujan Ringan' : 'Cerah Berawan',
                'temp_avg' => 27 + ($jam >= 4 && $jam <= 8 ? 3 : 0),
                'rh_avg' => 84,
                'wind_from' => 'Barat Laut',
                'wind_speed' => 7,
                'wind_gust' => 14,
                'wave_cat' => 'Rendah',
                'wave_height' => $jam === 5 ? 0.6 : 0.5,
                'current_to' => 'Timur Laut',
                'current_speed' => $jam === 5 ? 0.75 : 0.55,
                'tides' => $pasang,
            ];
        }

        $dayExtra = function (int $offsetHari) use ($mulaiUtc): array {
            $rows = [];
            foreach ([0, 3, 6, 9, 12, 15, 18, 21] as $jam) {
                $rows[] = [
                    'time' => $mulaiUtc->copy()->addDays($offsetHari)->addHours($jam)->format('Y-m-d H:00').' UTC',
                    'weather' => 'Berawan',
                    'temp_avg' => 28,
                    'rh_avg' => 85,
                    'wind_from' => 'Barat Daya',
                    'wind_speed' => 6,
                    'wind_gust' => 12,
                    'wave_cat' => 'Rendah',
                    'wave_height' => 0.5,
                    'current_to' => 'Timur',
                    'current_speed' => 0.52,
                    'tides' => $jam === 6 ? 0.34 : ($jam === 12 ? -0.14 : 0.12),
                ];
            }

            return $rows;
        };

        $pelabuhan = $this->uraiPelabuhan([
            'code' => 'XK018',
            'name' => ['id' => 'Pelabuhan Perikanan Nusantara'],
            'issued' => $mulaiUtc->copy()->subHours(12)->format('Y-m-d H:00').' UTC',
            'forecast_day1' => $day1,
            'forecast_day2' => $dayExtra(1),
            'forecast_day3' => $dayExtra(2),
            'forecast_day4' => $dayExtra(3),
        ], 'XK018');

        $robFake = $this->uraiPeringatanRob([
            'title' => ['id' => 'Peringatan Dini Banjir Pesisir (Rob) Provinsi'],
            'condition' => ['id' => 'Berdasarkan pantauan data water level dan prediksi pasang surut, banjir pesisir (rob) berpotensi terjadi di beberapa wilayah pesisir Indonesia.'],
            'recommendation' => ['id' => 'Masyarakat diimbau untuk selalu waspada dan siaga menghadapi dampak pasang maksimum air laut.'],
            'validity' => [
                'start' => $mulaiUtc->copy()->addDay()->toDateString(),
                'end' => $mulaiUtc->copy()->addDays(3)->toDateString(),
            ],
            'daily_forecasts' => [
                [
                    'date' => $mulaiUtc->copy()->addDay()->toDateString(),
                    'areas' => [
                        '332713' => [
                            'idkecamatan' => '332713',
                            'kecamatan' => 'Ulujami',
                            'kabkota' => 'Pemalang',
                            'provinsi' => 'Jawa Tengah',
                        ],
                        '337412' => [
                            'idkecamatan' => '337412',
                            'kecamatan' => 'Tugu',
                            'kabkota' => 'Kota Semarang',
                            'provinsi' => 'Jawa Tengah',
                        ],
                    ],
                ],
            ],
        ]);

        if (is_array($pelabuhan)) {
            $pelabuhan['harian'] = $this->lengkapiStatusRobHarian($pelabuhan['harian'] ?? [], $robFake);
        }

        return array_merge($pelabuhan ?? [], [
            'ok' => true,
            'tersedia' => true,
            'cadangan' => false,
            'sumber_url' => (string) config('alir.cuaca.bmkg_maritim_url', 'https://maritim.bmkg.go.id/'),
            'diambil_pada' => Carbon::now('Asia/Jakarta')->toIso8601String(),
            'peringatan_rob' => $robFake,
            'kalender_bulan' => $this->kalenderBulan(),
        ]);
    }
}
