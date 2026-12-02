<?php

namespace App\Console\Commands;

use App\Services\BmkgCuacaService;
use Illuminate\Console\Command;

class PerbaruiCuacaBmkg extends Command
{
    protected $signature = 'alir:perbarui-cuaca';

    protected $description = 'Memperbarui prakiraan cuaca 3 kelurahan dari API terbuka BMKG';

    public function handle(BmkgCuacaService $service): int
    {
        $hasil = $service->perbaruiSemua();

        $this->info("Pembaruan cuaca BMKG selesai: {$hasil['berhasil']} wilayah berhasil, {$hasil['gagal']} gagal.");

        return self::SUCCESS;
    }
}
