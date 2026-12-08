<?php

use App\Services\TokenService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cek tiap menit; service hanya merotasi bila token sudah berumur 5 menit.
Schedule::call(fn () => app(TokenService::class)->currentOrRotate())
    ->everyMinute()
    ->name('rotate-ujian-token')
    ->onOneServer()
    ->withoutOverlapping();
