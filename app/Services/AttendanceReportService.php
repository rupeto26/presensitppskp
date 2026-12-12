<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Holiday;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class AttendanceReportService
{
    /** @return Collection<int, Attendance> */
    public function rows(User $viewer, array $filters, ?int $riskThreshold = null): Collection
    {
        $rows = $this->query($viewer, $filters, $riskThreshold)->get()->toBase();
        if (empty($filters['risk_only'])) {
            $days = $this->workingDates($filters);
            if ($days !== []) {
                $present = [];
                foreach ($rows as $attendance) {
                    $present[$attendance->user_id][$attendance->date->toDateString()] = true;
                }

                $employees = User::with('unit')->where('role', 'pegawai')->where('is_active', true);
                if ($viewer->role === 'admin') {
                    foreach (['unit_id', 'employee_type_id'] as $field) {
                        $employees->when($filters[$field] ?? null, fn (Builder $query, $value) => $query->where($field, $value));
                    }
                    $employees->when($filters['user_id'] ?? null, fn (Builder $query, $id) => $query->whereKey($id));
                } else {
                    $employees->whereKey($viewer->id);
                }

                foreach ($employees->get() as $employee) {
                    $created = $employee->created_at?->copy()->setTimezone('Asia/Jakarta')->toDateString();
                    foreach ($days as $date) {
                        if ($date >= $created && ! isset($present[$employee->id][$date])) {
                            $rows->push((new Attendance(['date' => $date, 'user_id' => $employee->id]))
                                ->setRelation('user', $employee));
                        }
                    }
                }
            }
        }

        if ($viewer->role === 'admin') {
            return $rows->sortBy(fn (Attendance $row) => [
                $row->date->toDateString(), mb_strtolower($row->user->name), $row->user_id,
            ])->values();
        }

        return $rows->sortByDesc(fn (Attendance $row) => $row->date->toDateString())->values();
    }

    private function workingDates(array $filters): array
    {
        $start = CarbonImmutable::parse($filters['start_date'], 'Asia/Jakarta');
        $last = CarbonImmutable::parse($filters['end_date'], 'Asia/Jakarta')
            ->min(CarbonImmutable::yesterday('Asia/Jakarta'));
        if ($start->gt($last)) {
            return [];
        }

        $holidays = Holiday::whereBetween('date', [$start->toDateString(), $last->toDateString()])
            ->pluck('date')->flip();
        $days = [];
        for ($day = $start; $day->lte($last); $day = $day->addDay()) {
            if ($day->isWeekday() && ! $holidays->has($date = $day->toDateString())) {
                $days[] = $date;
            }
        }

        return $days;
    }

    private function query(User $user, array $filters, ?int $riskThreshold): Builder
    {
        $query = Attendance::with(['user.unit', 'inOffice', 'outOffice', 'inWfhLocation', 'outWfhLocation'])
            ->whereBetween('date', [$filters['start_date'], $filters['end_date']]);

        if ($user->role !== 'admin') {
            return $query->where('user_id', $user->id);
        }

        foreach (['unit_id', 'employee_type_id'] as $field) {
            if (! empty($filters[$field])) {
                $query->whereRelation('user', $field, $filters[$field]);
            }
        }

        if ($riskThreshold !== null && ! empty($filters['risk_only'])) {
            $query->where(fn (Builder $query) => $query->where('in_risk_score', '>=', $riskThreshold)
                ->orWhere('out_risk_score', '>=', $riskThreshold));
        }

        return $query->when($filters['user_id'] ?? null, fn (Builder $query, $id) => $query->where('user_id', $id));
    }

    public function headings(bool $detailed = false, bool $includeRisk = false): array
    {
        $headings = ['NIK', 'Nama', 'Unit', 'Tanggal'];
        foreach (['Masuk', 'Keluar'] as $side) {
            foreach (['Waktu', 'Lokasi', 'Jarak ke kantor (m)', 'IP Kantor/Luar', 'Catatan'] as $label) {
                $headings[] = "{$label} {$side}";
            }

            if ($detailed) {
                foreach (['Lintang', 'Bujur', 'Akurasi GPS (m)', 'Alamat IP', 'Jarak wajah'] as $label) {
                    $headings[] = "{$label} {$side}";
                }
                if ($includeRisk) {
                    $headings[] = "Skor risiko {$side}";
                    $headings[] = "Kode sinyal {$side}";
                }
                $headings[] = "Gangguan Wi-Fi {$side}";
            }
        }

        return [...$headings, 'Jam kerja', 'Keterangan'];
    }

    public function row(Attendance $attendance, bool $detailed = false, ?int $riskThreshold = null): array
    {
        $row = [
            $attendance->user->nik,
            $attendance->user->name,
            $attendance->user->unit?->name,
            $attendance->date->toDateString(),
        ];

        if (! $attendance->exists) {
            $blankColumns = count($this->headings($detailed, $riskThreshold !== null)) - count($row) - 1;

            return [...$row, ...array_fill(0, $blankColumns, null), 'Tidak hadir'];
        }

        $riskNotes = [];
        foreach (['in' => 'masuk', 'out' => 'keluar'] as $side => $label) {
            $at = $attendance->{$side.'_at'};
            $office = $attendance->{$side.'Office'};
            $mode = $attendance->modeLabel($side);
            $location = $mode === 'WFO' && $office ? "{$mode} ({$office->name})" : $mode;

            array_push($row,
                $at?->format('H:i:s'),
                $location,
                $attendance->{$side.'_distance_m'},
                $at ? ($attendance->{$side.'_ip_is_office'} ? 'Kantor' : 'Luar') : null,
                $attendance->locationNote($side),
            );

            if ($detailed) {
                foreach (['latitude', 'longitude', 'accuracy_m', 'ip', 'face_distance'] as $field) {
                    $value = $attendance->{$side.'_'.$field};
                    $row[] = $value === null || $field === 'ip' ? $value : (float) $value;
                }
            }

            if ($riskThreshold !== null) {
                $score = $attendance->{$side.'_risk_score'};
                if ($detailed) {
                    $row[] = $score;
                    $row[] = implode(', ', $attendance->{$side.'_risk_flags'} ?? []);
                }
                if ($score !== null && $score >= $riskThreshold) {
                    $riskNotes[] = "Lokasi perlu dicek (skor {$score}) saat {$label}";
                }
            }
            if ($detailed) {
                $row[] = $attendance->{$side.'_wifi_outage'} ? 'Ya' : 'Tidak';
            }
        }

        $notes = [];
        if ($attendance->late_minutes > 0) {
            $notes[] = "Terlambat {$attendance->late_minutes} menit";
        }
        if ($attendance->early_leave_minutes > 0) {
            $notes[] = "Pulang cepat {$attendance->early_leave_minutes} menit";
        }
        if ($attendance->in_at && ! $attendance->out_at) {
            $notes[] = 'Tidak presensi keluar';
        }

        return [...$row, $attendance->workDuration(), implode(', ', [...$notes, ...$riskNotes])];
    }
}
