<?php

namespace App\Console\Commands;

use App\Services\BmkgCuacaService;
use App\Services\BmkgMaritimService;
use Illuminate\Console\Command;

class PerbaruiCuacaBmkg extends Command
{
    protected $signature = 'alir:perbarui-cuaca';

    protected $description = 'Memperbarui prakiraan cuaca 3 kelurahan dan pasang surut maritim dari API terbuka BMKG';

    public function handle(BmkgCuacaService $service, BmkgMaritimService $maritimService): int
    {
        $hasil = $service->perbaruiSemua();
        $maritim = $maritimService->perbarui();
        $statusMaritim = ($maritim['tersedia'] ?? false)
            ? (($maritim['cadangan'] ?? false) ? 'cadangan' : 'ok')
            : 'gagal';

        $this->info("Pembaruan cuaca BMKG selesai: {$hasil['berhasil']} wilayah berhasil, {$hasil['gagal']} gagal; maritim {$maritim['kode']}: {$statusMaritim}.");

        return self::SUCCESS;
    }
}
