<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Pembaruan cuaca BMKG dilakukan 2 kali sehari mengikuti jadwal pemutakhiran data BMKG.
Schedule::command('alir:perbarui-cuaca')->twiceDailyAt(6, 18, 15)->timezone('Asia/Jakarta')->withoutOverlapping();
