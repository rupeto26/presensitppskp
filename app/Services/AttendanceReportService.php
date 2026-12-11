<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class AttendanceReportService
{
    public function query(User $user, array $filters, ?int $riskThreshold = null): Builder
    {
        $query = Attendance::with(['user.unit', 'inOffice', 'outOffice', 'inWfhLocation', 'outWfhLocation'])
            ->whereBetween('date', [$filters['start_date'], $filters['end_date']])
            ->orderBy('date')->orderBy('id');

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
