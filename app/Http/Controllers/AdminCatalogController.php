<?php

namespace App\Http\Controllers;

use App\Models\EmployeeType;
use App\Models\Holiday;
use App\Models\Office;
use App\Models\OfficeIp;
use App\Models\Unit;
use App\Services\HolidaySyncService;
use App\Services\IpMatcher;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminCatalogController extends Controller
{
    private const CATALOGS = [
        'unit' => [Unit::class, 'Unit kerja', ['name' => 'Nama']],
        'tipe-pegawai' => [EmployeeType::class, 'Tipe pegawai', ['name' => 'Nama']],
        'kantor' => [Office::class, 'Kantor', [
            'name' => 'Nama', 'latitude' => 'Lintang', 'longitude' => 'Bujur', 'radius_m' => 'Radius (m)', 'is_active' => 'Aktif',
        ]],
        'ip-kantor' => [OfficeIp::class, 'IP kantor', ['office_id' => 'Kantor', 'cidr' => 'CIDR', 'label' => 'Label']],
        'hari-libur' => [Holiday::class, 'Hari Libur', ['date' => 'Tanggal', 'name' => 'Nama', 'type' => 'Tipe']],
    ];

    public function index(Request $request, string $catalog)
    {
        [$class, $title, $fields] = self::CATALOGS[$catalog];
        $year = null;
        $query = $class::query();
        if ($catalog === 'hari-libur') {
            $year = filter_var($request->query('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 9999]])
                ?: now('Asia/Jakarta')->year;
            $query->whereBetween('date', [sprintf('%04d-01-01', $year), sprintf('%04d-12-31', $year)])->orderBy('date');
        } else {
            $query->orderBy('id');
        }

        if ($catalog === 'kantor') {
            $query->with([
                'outageBy:id,name',
                'outageLogs' => fn ($logs) => $logs->with('user:id,name')->latest('id')->limit(10),
            ]);
        }

        return view('admin.catalog', [
            'catalog' => $catalog,
            'title' => $title,
            'currentIp' => $request->ip(),
            'fields' => $fields,
            'year' => $year,
            'records' => $query->get(),
            'offices' => $catalog === 'ip-kantor' ? Office::query()->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $request, string $catalog)
    {
        [$class] = self::CATALOGS[$catalog];
        $record = $this->saveCatalog($request, $catalog, null, fn () => $class::create($this->validated($request, $catalog)));

        return $this->back($catalog, 'Data berhasil ditambahkan.', $record)->with('highlight', $record->id);
    }

    public function update(Request $request, string $catalog, string $record)
    {
        [$class] = self::CATALOGS[$catalog];
        $record = $this->recordId($record);
        $model = $this->saveCatalog($request, $catalog, $record, function () use ($request, $catalog, $class, $record) {
            $model = $class::findOrFail($record);
            $model->update($this->validated($request, $catalog, $record));

            return $model;
        });

        return $this->back($catalog, 'Data berhasil diperbarui.', $model)->with('highlight', $record);
    }

    public function destroy(string $catalog, string $record)
    {
        [$class] = self::CATALOGS[$catalog];
        $record = $this->recordId($record);
        DB::transaction(function () use ($class, $record, $catalog) {
            $model = $class::query()->lockForUpdate()->findOrFail($record);
            if (($model instanceof Unit || $model instanceof EmployeeType) && $model->users()->exists()) {
                throw ValidationException::withMessages(['record' => 'Data masih dipakai oleh akun pengguna. Ubah data akun sebelum menghapusnya.'])
                    ->redirectTo($this->adminListUrl('admin.catalog.index', [$catalog]));
            }

            if ($model instanceof Office && ($model->arrivals()->exists() || $model->departures()->exists())) {
                throw ValidationException::withMessages(['record' => 'Kantor sudah tercatat dalam presensi. Nonaktifkan kantor untuk mengeluarkannya dari pilihan presensi.'])
                    ->redirectTo($this->adminListUrl('admin.catalog.index', [$catalog]));
            }

            $model->delete();
        });

        return $this->back($catalog, 'Data berhasil dihapus.');
    }

    public function wifiOutage(Request $request, string $record)
    {
        $id = $this->recordId($record);
        $starting = $request->isMethod('POST');
        $request->merge(['_form' => 'wifi-'.$id]);
        DB::transaction(function () use ($request, $id, $starting) {
            $office = Office::query()->lockForUpdate()->findOrFail($id);
            abort_unless($office->is_active, 422, 'Kantor nonaktif. Status gangguan Wi-Fi tidak dapat diubah.');

            $reason = null;
            if ($starting) {
                try {
                    $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']])['reason'];
                } catch (ValidationException $exception) {
                    throw $exception->redirectTo($this->adminListUrl('admin.catalog.index', ['kantor']));
                }
            }

            $office->update([
                'wifi_outage_until' => $starting ? now('Asia/Jakarta')->setTime(23, 59, 59)->setTimezone(config('app.timezone')) : null,
                'wifi_outage_reason' => $reason,
                'wifi_outage_by' => $starting ? $request->user()->id : null,
            ]);
            $office->outageLogs()->create([
                'action' => $starting ? 'start' : 'end',
                'reason' => $reason,
                'user_id' => $request->user()->id,
            ]);
        });

        return $this->back('kantor', $starting ? 'Mode gangguan Wi-Fi diaktifkan.' : 'Gangguan Wi-Fi diakhiri.')
            ->with('highlight', $id);
    }

    public function syncHolidays(HolidaySyncService $holidays)
    {
        $added = $holidays->sync();
        if ($added === null) {
            return redirect($this->adminListUrl('admin.catalog.index', ['hari-libur']))
                ->withErrors(['sync' => HolidaySyncService::FAILURE_MESSAGE]);
        }

        return $this->back('hari-libur', "{$added} tanggal baru ditambahkan.");
    }

    private function back(string $catalog, string $message, ?Model $record = null)
    {
        $url = $record instanceof Holiday
            ? route('admin.catalog.index', ['catalog' => $catalog, 'year' => (int) substr($record->date, 0, 4)])
            : $this->adminListUrl('admin.catalog.index', [$catalog]);

        return redirect($url)->with('success', $message);
    }

    private function recordId(string $record): int
    {
        $id = filter_var(ltrim($record, '0'), FILTER_VALIDATE_INT);
        abort_if($id === false, 404);

        return $id;
    }

    private function saveCatalog(Request $request, string $catalog, ?int $record, Closure $save): mixed
    {
        if ($catalog === 'ip-kantor') {
            return DB::transaction($save, 3);
        }

        try {
            return $save();
        } catch (UniqueConstraintViolationException $exception) {
            $this->validated($request, $catalog, $record);

            throw $exception;
        }
    }

    private function validated(Request $request, string $catalog, ?int $record = null): array
    {
        if ($catalog === 'ip-kantor' && is_string($cidr = $request->input('cidr'))) {
            $request->merge(['cidr' => app(IpMatcher::class)->normalize($cidr) ?? $cidr]);
        }

        $name = ['required', 'string', 'max:255'];
        $rules = match ($catalog) {
            'unit' => ['name' => [...$name, Rule::unique('units')->ignore($record)]],
            'tipe-pegawai' => ['name' => [...$name, Rule::unique('employee_types')->ignore($record)]],
            'hari-libur' => [
                'date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays')->ignore($record)],
                'name' => ['required', 'string', 'max:120'],
                'type' => ['required', Rule::in(array_keys(Holiday::TYPES))],
            ],
            'kantor' => [
                'name' => $name,
                'latitude' => ['required', 'numeric', 'between:-90,90'],
                'longitude' => ['required', 'numeric', 'between:-180,180'],
                'radius_m' => ['required', 'integer', 'between:1,5000'],
                'is_active' => ['required', 'boolean'],
            ],
            'ip-kantor' => [
                'office_id' => ['required', 'integer', 'exists:offices,id'],
                'label' => $name,
                'cidr' => [
                    'bail', 'required', 'string', 'max:49',
                    function ($attribute, $value, $fail) {
                        if (! app(IpMatcher::class)->isCidr($value)) {
                            $fail('CIDR harus berisi alamat IPv4 atau IPv6 dengan panjang prefiks yang valid.');
                        }
                    },
                ],
            ],
        };

        $request->merge(['_form' => $record === null ? 'create' : 'edit-'.$record]);
        try {
            $data = $request->validate($rules, [], $catalog === 'hari-libur' ? ['date' => 'tanggal', 'type' => 'tipe'] : []);
            if ($catalog === 'hari-libur' && $record === null) {
                $data['source'] = 'admin';
            }

            if ($catalog === 'ip-kantor') {
                $office = Office::query()->lockForUpdate()->find($data['office_id']);
                if (! $office) {
                    throw ValidationException::withMessages(['office_id' => 'Kantor tidak ditemukan.']);
                }
                $ranges = $office->ips()->when($record !== null, fn ($query) => $query->whereKeyNot($record))
                    ->sharedLock()->pluck('cidr');
                $matcher = app(IpMatcher::class);
                if ($ranges->contains(fn ($range) => $matcher->sameRange($data['cidr'], $range))) {
                    throw ValidationException::withMessages(['cidr' => 'Rentang CIDR sudah digunakan di kantor ini.']);
                }
            }

            return $data;
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->adminListUrl('admin.catalog.index', [$catalog]));
        }
    }
}
