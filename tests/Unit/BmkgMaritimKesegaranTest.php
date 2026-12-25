<?php

use App\Services\BmkgCuacaService;
use App\Services\BmkgMaritimService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    config(['cache.default' => 'array', 'alir.cuaca.driver' => 'bmkg']);
    Cache::flush();
    $this->travelTo(Carbon::parse('2026-12-15 17:00:00', 'Asia/Jakarta'));
    Http::preventStrayRequests();

    $this->pelabuhan = [
        'code' => 'XK018',
        'issued' => '2026-12-14 12:00 UTC',
        'forecast_day1' => [
            ['time' => '2026-12-15 00:00 UTC', 'tides' => 0.12],
            ['time' => '2026-12-15 23:00 UTC', 'tides' => 0.42],
        ],
        'forecast_day2-4' => [
            ['time' => '2026-12-16 06:00 UTC', 'tides' => 0.35],
            ['time' => '2026-12-17 06:00 UTC', 'tides' => 0.31],
        ],
    ];
    $this->rob = [
        'validity' => ['start' => '2026-12-16', 'end' => '2026-12-18'],
        'daily_forecasts' => [[
            'date' => '2026-12-16',
            'areas' => [['provinsi' => 'Jawa Tengah', 'kabkota' => 'Pekalongan', 'kecamatan' => 'Wonokerto']],
        ]],
    ];
});

test('klien memakai identitas ALIR dan peringatan mendatang tidak disebut aktif hari ini', function () {
    Http::fake([
        '*pelabuhan/*' => Http::response($this->pelabuhan),
        '*banjirrob/*' => Http::response($this->rob),
    ]);

    $data = app(BmkgMaritimService::class)->ringkasan();

    expect($data['tersedia'])->toBeTrue()
        ->and($data['kedaluwarsa'])->toBeFalse()
        ->and($data['pasang_tertinggi_m'])->toBe(0.42)
        ->and($data['harian'][0]['tanggal'])->toBe('2026-12-15')
        ->and($data['harian'][0]['rob_status'])->toBe('tidak_tersedia')
        ->and($data['harian'][1]['rob_status'])->toBe('pekalongan')
        ->and($data['peringatan_rob']['aktif'])->toBeFalse()
        ->and($data['peringatan_rob']['pekalongan_terdampak'])->toBeFalse();

    Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', 'ALIR/1.0'));
    Http::assertSentCount(2);
});

test('cadangan tanggal 2 tidak menjadi prakiraan tanggal 15 ketika API gagal', function () {
    $this->travelTo(Carbon::parse('2026-12-02 12:00:00', 'Asia/Jakarta'));
    config(['alir.cuaca.driver' => 'fake']);
    $cadangan = app(BmkgMaritimService::class)->ringkasan();
    Cache::forever(BmkgMaritimService::CACHE_CADANGAN_KEY, $cadangan);

    $this->travelTo(Carbon::parse('2026-12-15 17:00:00', 'Asia/Jakarta'));
    config(['alir.cuaca.driver' => 'bmkg']);
    Http::fake(['*' => Http::response(null, 403)]);

    $data = app(BmkgMaritimService::class)->ringkasan();
    expect($data['tersedia'])->toBeFalse()
        ->and($data['cadangan'])->toBeTrue()
        ->and($data['kedaluwarsa'])->toBeTrue()
        ->and($data['harian'])->toBeEmpty()
        ->and($data['per_jam_24'])->toBeEmpty()
        ->and($data['saat_ini'])->toBeNull()
        ->and($data['pasang_tertinggi_m'])->toBeNull()
        ->and($data['peringatan_rob']['aktif'])->toBeFalse()
        ->and($data['peringatan_rob']['tersedia'])->toBeFalse()
        ->and($data['diambil_label'])->toBe('2 Des 12.00 WIB')
        ->and($data['kalender_bulan']['hari_ini'])->toBe('2026-12-15');
    expect(Cache::get(BmkgMaritimService::CACHE_CADANGAN_KEY))->toBe($cadangan);

    // Pengunjung berikutnya tidak langsung mengulang request yang gagal.
    expect(app(BmkgMaritimService::class)->ringkasan()['kedaluwarsa'])->toBeTrue();
    Http::assertSentCount(2);
});

test('API gagal tetap menampilkan cadangan yang masih berlaku', function () {
    Http::fake([
        '*pelabuhan/*' => Http::sequence()->push($this->pelabuhan)->push(null, 503),
        '*banjirrob/*' => Http::sequence()->push($this->rob)->push(null, 503),
    ]);
    $service = app(BmkgMaritimService::class);
    $service->perbarui();
    Cache::forget(BmkgMaritimService::CACHE_KEY);

    $data = $service->ringkasan();
    expect($data['tersedia'])->toBeTrue()
        ->and($data['cadangan'])->toBeTrue()
        ->and($data['kedaluwarsa'])->toBeFalse()
        ->and($data['pasang_tertinggi_m'])->toBe(0.42);
});

test('validasi tanggal tetap berjalan pada cache saat hari berganti', function () {
    Http::fake([
        '*pelabuhan/*' => Http::response($this->pelabuhan),
        '*banjirrob/*' => Http::response($this->rob),
    ]);
    $service = app(BmkgMaritimService::class);
    $service->perbarui();
    $raw = Cache::get(BmkgMaritimService::CACHE_KEY);
    $this->travelTo(Carbon::parse('2026-12-19 00:00:00', 'Asia/Jakarta'));
    Cache::put(BmkgMaritimService::CACHE_KEY, $raw, 180);

    $data = $service->ringkasan();
    expect($data['kedaluwarsa'])->toBeTrue()
        ->and($data['harian'])->toBeEmpty()
        ->and($data['peringatan_rob']['kedaluwarsa'])->toBeTrue()
        ->and($data['peringatan_rob']['aktif'])->toBeFalse();
    Http::assertSentCount(2);
});

test('slot per jam yang berakhir tidak menghilangkan kalender yang masih berlaku', function () {
    Http::fake([
        '*pelabuhan/*' => Http::response($this->pelabuhan),
        '*banjirrob/*' => Http::response($this->rob),
    ]);
    $this->travelTo(Carbon::parse('2026-12-16 07:00:00', 'Asia/Jakarta'));

    $data = app(BmkgMaritimService::class)->ringkasan();
    expect($data['tersedia'])->toBeTrue()
        ->and($data['per_jam_24'])->toBeEmpty()
        ->and($data['harian'][0]['tanggal'])->toBe('2026-12-16')
        ->and($data['peringatan_rob']['aktif'])->toBeTrue()
        ->and($data['peringatan_rob']['pekalongan_terdampak'])->toBeTrue();
});

test('respons API yang kedaluwarsa tidak menimpa cadangan yang lebih baru', function () {
    Http::fake([
        '*pelabuhan/*' => Http::sequence()->push($this->pelabuhan)->push([
            'forecast_day1' => [['time' => '2026-12-02 00:00 UTC', 'tides' => 0.99]],
        ]),
        '*banjirrob/*' => Http::sequence()->push($this->rob)->push(null, 503),
    ]);
    $service = app(BmkgMaritimService::class);
    $service->perbarui();
    $cadangan = Cache::get(BmkgMaritimService::CACHE_CADANGAN_KEY);

    $data = $service->perbarui();
    expect($data['cadangan'])->toBeTrue()
        ->and($data['pasang_tertinggi_m'])->toBe(0.42)
        ->and(Cache::get(BmkgMaritimService::CACHE_CADANGAN_KEY))->toBe($cadangan);
});

test('peringatan cadangan yang sudah berakhir tidak dipasangkan dengan prakiraan baru', function () {
    $robLama = $this->rob;
    $robLama['validity'] = ['start' => '2026-12-03', 'end' => '2026-12-05'];
    Http::fake([
        '*pelabuhan/*' => Http::sequence()->push($this->pelabuhan)->push($this->pelabuhan),
        '*banjirrob/*' => Http::sequence()->push($robLama)->push(null, 503),
    ]);
    $service = app(BmkgMaritimService::class);
    $service->perbarui();

    $data = $service->perbarui();
    expect($data['tersedia'])->toBeTrue()
        ->and($data['peringatan_rob']['kedaluwarsa'])->toBeTrue()
        ->and($data['peringatan_rob']['aktif'])->toBeFalse()
        ->and($data['harian'][0]['rob_status'])->toBe('tidak_tersedia');
});

test('halaman cuaca menampilkan tanggal aktual dan keadaan data kedaluwarsa', function () {
    $this->mock(BmkgCuacaService::class)
        ->shouldReceive('semuaWilayah')->andReturn([
            'wilayah' => [], 'sumber_url' => 'https://data.bmkg.go.id/',
            'maritim_url' => 'https://maritim.bmkg.go.id/',
        ]);
    Http::fake([
        '*pelabuhan/*' => Http::response($this->pelabuhan),
        '*banjirrob/*' => Http::response($this->rob),
    ]);
    $this->get('/cuaca')->assertOk()->assertSee('Data tersedia: Selasa, 15 Des');

    $raw = Cache::get(BmkgMaritimService::CACHE_KEY);
    $this->travelTo(Carbon::parse('2026-12-19 00:00:00', 'Asia/Jakarta'));
    Cache::put(BmkgMaritimService::CACHE_KEY, array_merge($raw, ['cadangan' => true]), 180);
    $this->get('/cuaca')->assertOk()
        ->assertSee('Data tersimpan sudah kedaluwarsa')
        ->assertSee('Menunggu prakiraan terbaru BMKG')
        ->assertDontSee('Peringatan dini rob BMKG aktif untuk wilayah Pekalongan.')
        ->assertDontSee('id="tide"', false);
});
