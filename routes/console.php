<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('presensi:prune-photos')
    ->monthlyOn(1, '01:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

Schedule::command('presensi:sync-holidays')
    ->monthlyOn(2, '01:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
