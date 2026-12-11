<?php

namespace App\Http\Controllers;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\Unit;
use App\Models\User;
use App\Services\FaceMatcher;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminEmployeeController extends Controller
{
    public function index(Request $request)
    {
        try {
            $request->validate(['cari' => ['nullable', 'string']]);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('admin.employees.index'));
        }
        $search = trim($request->string('cari')->limit(100)->toString());

        return view('admin.employees', [
            'search' => $search,
            'today' => today('Asia/Jakarta'),
            'employees' => User::with(['unit', 'employeeType', 'wfhLocations' => fn ($locations) => $locations->orderBy('id')])
                ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                    ->whereLike('name', '%'.$search.'%')
                    ->orWhereLike('username', '%'.$search.'%')
                    ->orWhereLike('nik', '%'.$search.'%')))
                ->orderBy('name')->paginate(25)->withQueryString(),
            'units' => Unit::query()->orderBy('name')->get(),
            'types' => EmployeeType::query()->orderBy('name')->get(),
            'firstActiveOffice' => Office::where('is_active', true)->orderBy('id')->first(['latitude', 'longitude']),
        ]);
    }

    public function store(Request $request)
    {
        $employee = $this->saveAccount($request, null, fn ($data) => User::create($data + [
            'role' => 'pegawai',
            'password' => User::DEFAULT_PASSWORD,
            'must_change_password' => true,
        ]));

        return $this->back('Akun berhasil ditambahkan.')->with('highlight', $employee->id);
    }

    public function update(Request $request, User $employee)
    {
        $this->saveAccount($request, $employee, fn ($data) => DB::transaction(function () use ($request, $employee, $data) {
            $admins = $this->lockActiveAdmins();
            $record = User::query()->lockForUpdate()->findOrFail($employee->id);
            if (($data['role'] ?? $record->role) !== 'admin' || ! ($data['is_active'] ?? $record->is_active)) {
                $this->protectAdmin($request, $record, $admins);
            }
            $record->update($data);
        }, 3));

        return $this->back('Akun berhasil diperbarui.')->with('highlight', $employee->id);
    }

    public function destroy(Request $request, User $employee)
    {
        $deleted = DB::transaction(function () use ($request, $employee) {
            $admins = $this->lockActiveAdmins();
            $record = User::query()->lockForUpdate()->findOrFail($employee->id);
            $this->protectAdmin($request, $record, $admins);
            if ($record->attendances()->exists()) {
                return false;
            }

            $record->delete();

            return $record;
        }, 3);

        if (! $deleted) {
            return redirect($this->adminListUrl('admin.employees.index'))
                ->withErrors(['pegawai' => 'Pegawai sudah memiliki presensi. Nonaktifkan akunnya untuk menutup akses.']);
        }

        if ($deleted->reference_photo_path) {
            Storage::disk('local')->delete($deleted->reference_photo_path);
        }

        return $this->back('Akun berhasil dihapus.');
    }

    public function resetPassword(User $employee)
    {
        $employee->forceFill([
            'password' => User::DEFAULT_PASSWORD,
            'must_change_password' => true,
            'remember_token' => null,
        ])->save();

        return $this->back('Kata sandi akun berhasil direset.')->with('highlight', $employee->id);
    }

    public function face(Request $request, User $employee, FaceMatcher $face)
    {
        $this->authorizeEmployee($employee);
        if (is_string($request->input('face_descriptor'))) {
            $request->merge(['face_descriptor' => json_decode($request->input('face_descriptor'))]);
        }

        $request->merge(['_form' => 'face-'.$employee->id]);
        try {
            $data = $request->validate([
                'face_descriptor' => ['required', $face],
                'reference_photo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->adminListUrl('admin.employees.index'));
        }

        $disk = Storage::disk('local');
        $path = $data['reference_photo']->store('reference-photos', 'local');
        abort_unless($path, 500, 'Foto referensi gagal disimpan.');

        try {
            $oldPath = DB::transaction(function () use ($employee, $data, $path) {
                $record = User::query()->lockForUpdate()->findOrFail($employee->id);
                $this->authorizeEmployee($record);
                $oldPath = $record->reference_photo_path;
                $record->update(['reference_photo_path' => $path, 'face_descriptor' => $data['face_descriptor']]);

                return $oldPath;
            });
        } catch (Throwable $exception) {
            $disk->delete($path);

            throw $exception;
        }

        if ($oldPath) {
            $disk->delete($oldPath);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Wajah referensi berhasil disimpan.'])
            : $this->back('Wajah referensi berhasil disimpan.')->with('highlight', $employee->id);
    }

    public function storeWfh(Request $request, User $employee)
    {
        return $this->saveWfh($request, $employee);
    }

    public function updateWfh(Request $request, User $employee, string $location)
    {
        return $this->saveWfh($request, $employee, $location);
    }

    public function destroyWfh(User $employee, string $location)
    {
        DB::transaction(function () use ($employee, $location) {
            $employee = User::query()->lockForUpdate()->findOrFail($employee->id);
            $this->authorizeEmployee($employee);
            $employee->wfhLocations()->findOrFail($location)->delete();
        });

        return $this->back('Lokasi WFH dihapus.')->with('highlight', $employee->id);
    }

    private function saveWfh(Request $request, User $employee, ?string $location = null)
    {
        $request->merge(['_form' => 'wfh-'.$employee->id.($location === null ? '' : '-'.$location)]);
        try {
            DB::transaction(function () use ($request, $employee, $location) {
                $employee = User::query()->lockForUpdate()->findOrFail($employee->id);
                $this->authorizeEmployee($employee);
                $locations = $employee->wfhLocations();
                $record = $location === null ? null : $locations->findOrFail($location);
                $data = $request->validate([
                    'name' => ['required', 'string', 'max:100'],
                    'latitude' => ['required', 'numeric', 'between:-90,90'],
                    'longitude' => ['required', 'numeric', 'between:-180,180'],
                    'radius_m' => ['required', 'integer', 'between:20,1000'],
                    'is_active' => ['required', 'boolean'],
                    'valid_from' => ['bail', 'required', 'date_format:Y-m-d'],
                    'valid_until' => ['bail', 'nullable', 'date_format:Y-m-d', 'after_or_equal:valid_from'],
                ], ['valid_until.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.']);
                if ($record) {
                    $record->update($data + ['valid_until' => null]);

                    return;
                }
                if ($locations->count() >= 5) {
                    throw ValidationException::withMessages(['name' => 'Maksimal 5 lokasi WFH per pegawai.']);
                }
                $locations->create(['is_active' => true] + $data);
            });
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->adminListUrl('admin.employees.index'));
        }

        return $this->back('Lokasi WFH disimpan.')->with('highlight', $employee->id);
    }

    private function authorizeEmployee(User $employee): void
    {
        abort_unless($employee->role === 'pegawai', 404, 'Pegawai tidak ditemukan.');
    }

    private function lockActiveAdmins(): int
    {
        return User::where('role', 'admin')->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->get(['id'])->count();
    }

    private function protectAdmin(Request $request, User $record, int $activeAdmins): void
    {
        if ($record->role === 'admin' && $record->is_active && $activeAdmins <= 1) {
            throw ValidationException::withMessages(['role' => 'Minimal satu akun administrator harus tetap aktif.'])
                ->redirectTo($this->adminListUrl('admin.employees.index'));
        }

        if ($request->user()->is($record)) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat menonaktifkan, menurunkan peran, atau menghapus akun sendiri.'])
                ->redirectTo($this->adminListUrl('admin.employees.index'));
        }
    }

    private function validated(Request $request, ?User $employee = null): array
    {
        if (is_string($request->input('username'))) {
            $request->merge(['username' => Str::lower($request->input('username'))]);
        }

        $presence = $employee ? ['sometimes', 'required'] : ['required'];

        $request->merge(['_form' => $employee ? 'edit-'.$employee->id : 'create']);
        try {
            return $request->validate([
                'name' => [...$presence, 'string', 'max:255'],
                'username' => [...$presence, 'string', 'max:255', 'regex:'.User::USERNAME_PATTERN, Rule::unique('users')->ignore($employee)],
                'nik' => ['bail', 'nullable', 'string', 'regex:/^[0-9]{16}$/D', Rule::unique('users')->ignore($employee)],
                'email' => ['nullable', 'email', 'max:255', Rule::unique('users')->ignore($employee)],
                'unit_id' => ['nullable', 'integer', 'exists:units,id'],
                'employee_type_id' => ['nullable', 'integer', 'exists:employee_types,id'],
                'is_active' => [...$presence, 'boolean'],
                'role' => ['sometimes', 'required', Rule::in(['admin', 'pegawai'])],
            ], [
                'nik.string' => 'NIK harus ditulis sebagai teks yang berisi tepat 16 digit angka.',
                'nik.regex' => 'NIK harus terdiri dari tepat 16 digit angka.',
                'nik.unique' => 'NIK sudah digunakan oleh akun lain.',
                'role.in' => 'Pilih peran administrator atau pegawai.',
            ]);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($this->adminListUrl('admin.employees.index'));
        }
    }

    private function saveAccount(Request $request, ?User $employee, Closure $save): mixed
    {
        $data = $this->validated($request, $employee);
        try {
            return $save($data);
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === '23000') {
                $this->validated($request, $employee);
            }

            throw $exception;
        }
    }

    private function back(string $message)
    {
        return redirect($this->adminListUrl('admin.employees.index'))->with('success', $message);
    }
}
