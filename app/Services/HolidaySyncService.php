<?php

namespace App\Services;

use App\Models\Holiday;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use JsonException;
use stdClass;

class HolidaySyncService
{
    public const URL = 'https://raw.githubusercontent.com/guangrei/APIHariLibur_V2/main/calendar.json';

    public const FAILURE_MESSAGE = 'Kalender nasional gagal diambil.';

    public function sync(): ?int
    {
        try {
            $response = Http::timeout(15)->get(self::URL)->throw();
            $calendar = json_decode($response->body(), flags: JSON_THROW_ON_ERROR);
            if (! $calendar instanceof stdClass) {
                throw new JsonException('Kalender harus berupa objek JSON.');
            }
        } catch (HttpClientException|JsonException $exception) {
            Log::warning(self::FAILURE_MESSAGE, ['reason' => $exception->getMessage()]);

            return null;
        }

        $now = now('Asia/Jakarta');
        $rows = [];
        foreach ($calendar as $date => $event) {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts)
                || (int) $parts[1] < $now->year
                || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                || ($event->holiday ?? null) !== true
                || ! is_array($event->summary ?? null)
                || ! is_string($event->summary[0] ?? null)
                || ($name = trim($event->summary[0])) === '') {
                continue;
            }

            $description = is_array($event->description ?? null)
                ? implode(' ', array_filter($event->description, 'is_string'))
                : '';

            $rows[] = [
                'date' => $date,
                'name' => Str::substr($name, 0, 120),
                'type' => Str::contains($name.' '.$description, 'cuti bersama', ignoreCase: true) ? 'cuti_bersama' : 'libur_nasional',
                'source' => 'sync',
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        return Holiday::query()->insertOrIgnore($rows);
    }
}
