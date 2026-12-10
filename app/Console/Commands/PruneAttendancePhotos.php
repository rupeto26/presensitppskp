<?php

namespace App\Console\Commands;

use App\Services\SettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PruneAttendancePhotos extends Command
{
    protected $signature = 'presensi:prune-photos {--dry-run : Hitung foto dan ukurannya tanpa menghapus}';

    protected $description = 'Hapus foto presensi yang melewati masa simpan';

    public function handle(SettingService $settings): int
    {
        $dryRun = $this->option('dry-run');
        $months = (int) $settings->all(cached: ! $dryRun)['photo_retention_months'];
        $now = now('Asia/Jakarta');
        $cutoff = $now->copy()->startOfMonth()->subMonths($months);
        $cutoffDirectory = 'attendance/'.$cutoff->format('Y/m');
        $disk = Storage::disk('local');
        $columns = ['in_photo_path', 'out_photo_path'];
        $stats = ['photos' => 0, 'bytes' => 0, 'failed' => 0];

        DB::table('attendances')
            ->select('id', ...$columns)
            ->where('date', '<', $cutoff->toDateString())
            ->where(fn ($query) => $query->whereNotNull('in_photo_path')->orWhereNotNull('out_photo_path'))
            ->chunkById(500, function ($rows) use ($columns, $disk, $dryRun, $now, &$stats) {
                foreach ($rows as $row) {
                    $changes = [];
                    $record = DB::table('attendances')->where('id', $row->id);

                    foreach ($columns as $column) {
                        $path = $row->{$column};
                        if ($path === null) {
                            continue;
                        }

                        if (! preg_match('#\Aattendance/(?:\d{4}/\d{2}/)?[\w.-]+\.jpg\z#i', $path)) {
                            $stats['failed']++;

                            continue;
                        }

                        if ($disk->fileExists($path)) {
                            $size = $disk->size($path);
                            if (! $dryRun && ! $disk->delete($path)) {
                                $stats['failed']++;

                                continue;
                            }

                            $stats['photos']++;
                            $stats['bytes'] += $size;
                        }

                        $record->where($column, $path);
                        $changes[$column] = null;
                    }

                    if (! $dryRun && $changes !== []) {
                        $record->update($changes + ['photos_pruned_at' => $now->toDateTimeString()]);
                    }
                }
            });

        if (! $dryRun) {
            foreach ($disk->directories('attendance') as $year) {
                foreach ($disk->directories($year) as $month) {
                    if (preg_match('#\Aattendance/\d{4}/\d{2}\z#', $month) && $month < $cutoffDirectory) {
                        @rmdir($disk->path($month));
                    }
                }
            }
        }

        Log::log($stats['failed'] === 0 ? 'info' : 'warning', 'presensi:prune-photos', $stats + [
            'cutoff' => $cutoff->toDateString(),
            'dry_run' => $dryRun,
        ]);
        $action = $dryRun ? 'akan dihapus' : 'dihapus';
        $this->info("{$stats['photos']} foto {$action} ({$stats['bytes']} byte).");

        if ($stats['failed'] > 0) {
            $this->error("{$stats['failed']} foto gagal diproses.");
        }

        return $stats['failed'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
