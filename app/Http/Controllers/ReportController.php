<?php

namespace App\Http\Controllers;

use App\Models\EmployeeType;
use App\Models\Unit;
use App\Models\User;
use App\Services\AttendanceReportService;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private SettingService $settings) {}

    public function index(Request $request, AttendanceReportService $report)
    {
        try {
            $filters = $this->filters($request);
        } catch (ValidationException $exception) {
            return $this->invalidFilters($request, $exception);
        }

        $admin = $request->user()->role === 'admin';
        $riskThreshold = $this->riskThreshold($request);

        $results = $report->rows($request->user(), $filters, $riskThreshold);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $rows = new LengthAwarePaginator($results->forPage($page, 50), $results->count(), 50, $page, [
            'path' => $request->url(),
            'query' => $filters,
        ]);

        return view('rekap', [
            'filters' => $filters,
            'today' => now('Asia/Jakarta')->toDateString(),
            'rows' => $rows,
            'absentCount' => $results->filter(fn ($row) => ! $row->exists)->count(),
            'employee' => $admin ? null : ($rows->first()?->user ?? $request->user()->loadMissing('unit')),
            'riskThreshold' => $riskThreshold,
            'units' => $admin ? Unit::orderBy('name')->get() : collect(),
            'types' => $admin ? EmployeeType::orderBy('name')->get() : collect(),
            'employees' => $admin ? User::where('role', 'pegawai')->orWhereHas('attendances')->orderBy('name')->get() : collect(),
        ]);
    }

    public function download(Request $request, AttendanceReportService $report)
    {
        return $this->export($request, $report, false);
    }

    public function downloadDetailed(Request $request, AttendanceReportService $report)
    {
        return $this->export($request, $report, true);
    }

    private function export(Request $request, AttendanceReportService $report, bool $detailed)
    {
        try {
            $filters = $this->filters($request);
        } catch (ValidationException $exception) {
            return $this->invalidFilters($request, $exception);
        }
        $riskThreshold = $this->riskThreshold($request);
        $rows = $report->rows($request->user(), $filters, $riskThreshold);
        $filename = $detailed ? 'rekap-presensi-lengkap.xlsx' : 'rekap-presensi.xlsx';

        return response()->streamDownload(function () use ($rows, $report, $detailed, $riskThreshold) {
            $book = new Spreadsheet;
            $sheet = $book->getActiveSheet();
            $sheet->setTitle('Rekap Presensi');
            $sheet->fromArray($report->headings($detailed, $riskThreshold !== null));
            $sheet->freezePane('A2');
            $index = 2;

            foreach ($rows as $attendance) {
                foreach ($report->row($attendance, $detailed, $riskThreshold) as $column => $value) {
                    if ($value !== null) {
                        $sheet->setCellValueExplicit(
                            [$column + 1, $index],
                            $value,
                            is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC,
                        );
                    }
                }

                $index++;
            }

            (new Xlsx($book))->save('php://output');
            $book->disconnectWorksheets();
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function filters(Request $request): array
    {
        $today = now('Asia/Jakarta');
        $request->mergeIfMissing([
            'start_date' => $today->copy()->startOfMonth()->toDateString(),
            'end_date' => $today->toDateString(),
        ]);
        $rules = [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];

        if ($request->user()->role === 'admin') {
            $rules += [
                'unit_id' => ['nullable', 'integer', 'exists:units,id'],
                'employee_type_id' => ['nullable', 'integer', 'exists:employee_types,id'],
                'user_id' => ['nullable', 'integer', 'exists:users,id'],
                'risk_only' => ['sometimes', 'boolean'],
            ];
        }

        $filters = $request->validate($rules);
        if (Carbon::parse($filters['start_date'])->diffInDays(Carbon::parse($filters['end_date'])) >= 93) {
            throw ValidationException::withMessages(['end_date' => 'Periode rekap maksimal 93 hari, termasuk tanggal awal dan akhir.']);
        }

        return $filters;
    }

    private function riskThreshold(Request $request): ?int
    {
        return $request->user()->role === 'admin' ? (int) $this->settings->all()['risk_flag_threshold'] : null;
    }

    private function invalidFilters(Request $request, ValidationException $exception): Response
    {
        if ($request->expectsJson()) {
            throw $exception;
        }

        return response()->view('errors.request', [
            'message' => $exception->validator->errors()->first(),
            'returnUrl' => route('rekap.index'),
            'returnLabel' => 'Kembali ke filter periode',
        ], 422);
    }
}
