<?php

namespace App\Console\Commands;

use App\Services\HolidaySyncService;
use Illuminate\Console\Command;

class SyncHolidays extends Command
{
    protected $signature = 'presensi:sync-holidays';

    protected $description = 'Ambil hari libur dari kalender nasional';

    public function handle(HolidaySyncService $holidays): int
    {
        $added = $holidays->sync();
        if ($added === null) {
            $this->warn(HolidaySyncService::FAILURE_MESSAGE);
        } else {
            $this->info("{$added} tanggal baru ditambahkan.");
        }

        return self::SUCCESS;
    }
}
