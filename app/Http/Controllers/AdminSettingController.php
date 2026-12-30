<?php

namespace App\Http\Controllers;

use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminSettingController extends Controller
{
    public function index(SettingService $settings)
    {
        return view('admin.settings', ['settings' => array_intersect_key($settings->all(), SettingService::DEFAULTS)]);
    }

    public function update(Request $request, SettingService $settings)
    {
        $rules = [
            'jam_masuk' => ['sometimes', 'required', 'date_format:H:i'],
            'jam_pulang' => ['sometimes', 'required', 'date_format:H:i'],
            'jam_batas_masuk_keluar' => ['sometimes', 'required', 'date_format:H:i'],
            'face_threshold' => ['bail', 'sometimes', 'required', 'numeric', 'between:0.30,0.70'],
            'wfh_allowed' => ['sometimes', 'required', 'boolean'],
        ];
        foreach (['max_gps_accuracy_m', 'max_gps_accuracy_office_m'] as $key) {
            $rules[$key] = ['bail', 'sometimes', 'required', is_string($request->input($key)) ? 'integer' : 'integer:strict', 'between:10,1000'];
        }
        foreach (['risk_flag_threshold', 'risk_reject_threshold'] as $key) {
            $rules[$key] = ['bail', 'sometimes', 'required', is_string($request->input($key)) ? 'integer' : 'integer:strict', 'between:0,100'];
        }
        $list = $this->adminListUrl('admin.settings.index');
        try {
            $data = $request->validate($rules) + $request->only('photo_retention_months');
            if ($data !== []) {
                $settings->update($data);
            }
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($list);
        }

        return redirect($list)->with('success', 'Pengaturan berhasil disimpan.');
    }

    public function destroy(SettingService $settings, string $key)
    {
        abort_unless(array_key_exists($key, SettingService::DEFAULTS), 404, 'Pengaturan tidak ditemukan.');
        $list = $this->adminListUrl('admin.settings.index');
        try {
            $settings->reset($key);
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($list);
        }

        return redirect($list)->with('success', 'Nilai bawaan pengaturan dipulihkan.');
    }
}
