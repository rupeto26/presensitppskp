<?php

use App\Http\Controllers\AdminCatalogController;
use App\Http\Controllers\AdminEmployeeController;
use App\Http\Controllers\AdminSettingController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Middleware\RequireAdmin;
use App\Http\Middleware\RequireChangedPassword;
use App\Http\Middleware\RequireEmployee;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(auth()->user()?->role === 'admin' ? 'rekap.index' : 'presensi.show'))
    ->middleware('auth.session');

Route::middleware(['auth.session', 'guest'])->group(function () {
    Route::view('/login', 'auth.login')->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::middleware('auth.session')->group(function () {
        Route::view('/ganti-password', 'auth.password')->name('password.edit');
        Route::post('/ganti-password', [AuthController::class, 'changePassword'])->name('password.update');

        Route::middleware([RequireEmployee::class, RequireChangedPassword::class])->group(function () {
            Route::get('/presensi', [AttendanceController::class, 'show'])->name('presensi.show');
            Route::post('/presensi', [AttendanceController::class, 'store'])->name('presensi.store');
        });

        Route::middleware(RequireChangedPassword::class)->group(function () {
            Route::get('/beranda', [AttendanceController::class, 'home'])->name('beranda');
            Route::get('/profil', ProfileController::class)->name('profil');
            Route::get('/foto-referensi/{user}', [AttendanceController::class, 'referencePhoto'])->name('reference.photo');
            Route::get('/presensi/status', [AttendanceController::class, 'status'])->name('presensi.status');
            Route::get('/rekap', [ReportController::class, 'index'])->name('rekap.index');
            Route::get('/rekap/unduh', [ReportController::class, 'download'])->name('rekap.download');
            Route::get('/rekap/unduh-lengkap', [ReportController::class, 'downloadDetailed'])->name('rekap.downloadDetailed');

            Route::middleware(RequireAdmin::class)->group(function () {
                Route::get('/presensi/{attendance}/snapshot/{side}', [AttendanceController::class, 'snapshot'])
                    ->whereNumber('attendance')->whereIn('side', ['in', 'out'])->name('presensi.snapshot');

                Route::prefix('admin')->name('admin.')->group(function () {
                    Route::get('/pegawai', [AdminEmployeeController::class, 'index'])->name('employees.index');
                    Route::post('/pegawai', [AdminEmployeeController::class, 'store'])->name('employees.store');
                    Route::patch('/pegawai/{employee}', [AdminEmployeeController::class, 'update'])->name('employees.update');
                    Route::delete('/pegawai/{employee}', [AdminEmployeeController::class, 'destroy'])->name('employees.destroy');
                    Route::post('/pegawai/{employee}/reset-password', [AdminEmployeeController::class, 'resetPassword'])->name('employees.reset');
                    Route::post('/pegawai/{employee}/wajah', [AdminEmployeeController::class, 'face'])->name('employees.face');
                    Route::post('/pegawai/{employee}/lokasi-wfh', [AdminEmployeeController::class, 'storeWfh'])
                        ->whereNumber('employee')->name('employees.wfh.store');
                    Route::patch('/pegawai/{employee}/lokasi-wfh/{location}', [AdminEmployeeController::class, 'updateWfh'])
                        ->whereNumber(['employee', 'location'])->name('employees.wfh.update');
                    Route::delete('/pegawai/{employee}/lokasi-wfh/{location}', [AdminEmployeeController::class, 'destroyWfh'])
                        ->whereNumber(['employee', 'location'])->name('employees.wfh.destroy');

                    Route::post('/kantor/{record}/gangguan-wifi', [AdminCatalogController::class, 'wifiOutage'])
                        ->whereNumber('record')->name('offices.outage.start');
                    Route::delete('/kantor/{record}/gangguan-wifi', [AdminCatalogController::class, 'wifiOutage'])
                        ->whereNumber('record')->name('offices.outage.end');

                    Route::get('/setting', [AdminSettingController::class, 'index'])->name('settings.index');
                    Route::match(['post', 'patch'], '/setting', [AdminSettingController::class, 'update'])->name('settings.update');
                    Route::delete('/setting/{key}', [AdminSettingController::class, 'destroy'])->name('settings.destroy');

                    Route::post('/hari-libur/sinkronisasi', [AdminCatalogController::class, 'syncHolidays'])->name('holidays.sync');

                    Route::prefix('{catalog}')->whereIn('catalog', ['unit', 'tipe-pegawai', 'kantor', 'ip-kantor', 'hari-libur'])->group(function () {
                        Route::get('/', [AdminCatalogController::class, 'index'])->name('catalog.index');
                        Route::post('/', [AdminCatalogController::class, 'store'])->name('catalog.store');
                        Route::patch('/{record}', [AdminCatalogController::class, 'update'])->whereNumber('record')->name('catalog.update');
                        Route::delete('/{record}', [AdminCatalogController::class, 'destroy'])->whereNumber('record')->name('catalog.destroy');
                    });
                });
            });
        });
    });
});
