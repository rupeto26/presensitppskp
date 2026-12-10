<?php

namespace App\Http\Controllers;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\OfficeIp;
use App\Models\Unit;
use App\Services\IpMatcher;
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
    ];

    public function index(Request $request, string $catalog)
    {
        [$class, $title, $fields] = self::CATALOGS[$catalog];
        $query = $class::query()->orderBy('id');

        return view('admin.catalog', [
            'catalog' => $catalog,
            'title' => $title,
            'currentIp' => $request->ip(),
            'fields' => $fields,
            'records' => $query->get(),
            'offices' => $catalog === 'ip-kantor' ? Office::query()->orderBy('name')->get() : collect(),
        ]);
    }

    public function store(Request $request, string $catalog)
    {
        [$class] = self::CATALOGS[$catalog];
        $record = $class::create($this->validated($request, $catalog));

        return $this->back($catalog, 'Data berhasil ditambahkan.')->with('highlight', $record->id);
    }

    public function update(Request $request, string $catalog, int $record)
    {
        [$class] = self::CATALOGS[$catalog];
        $class::findOrFail($record)->update($this->validated($request, $catalog, $record));

        return $this->back($catalog, 'Data berhasil diperbarui.')->with('highlight', $record);
    }

    public function destroy(string $catalog, int $record)
    {
        [$class] = self::CATALOGS[$catalog];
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

    private function back(string $catalog, string $message)
    {
        return redirect($this->adminListUrl('admin.catalog.index', [$catalog]))->with('success', $message);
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
                    Rule::unique('office_ips')->where('office_id', $request->integer('office_id'))->ignore($record),
                ],
            ],
        };

        $request->merge(['_form' => $record === null ? 'create' : 'edit-'.$record]);
        try {
            return $request->validate($rules);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->adminListUrl('admin.catalog.index', [$catalog]));
        }
    }
}
