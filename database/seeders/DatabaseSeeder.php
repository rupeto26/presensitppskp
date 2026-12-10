<?php

namespace Database\Seeders;

use App\Models\EmployeeType;
use App\Models\Office;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(SettingService $settings): void
    {
        User::firstOrCreate(['username' => 'admin'], [
            'name' => 'Administrator',
            'password' => User::DEFAULT_PASSWORD,
            'role' => 'admin',
            'must_change_password' => true,
            'is_active' => true,
        ]);

        foreach (['Programmer', 'Kontrak'] as $type) {
            EmployeeType::firstOrCreate(['name' => $type]);
        }

        $settings->seedDefaults();

        $office = Office::firstOrCreate(['name' => 'Kementerian ATR/BPN'], [
            'latitude' => -6.2380009,
            'longitude' => 106.7987969,
            'radius_m' => 200,
            'is_active' => true,
        ]);
        $office->ips()->firstOrCreate(['cidr' => '103.217.146.246/32'], ['label' => 'Jaringan kantor']);

        if (app()->environment('local')) {
            foreach (['127.0.0.1/32', '::1/128'] as $cidr) {
                $office->ips()->firstOrCreate(['cidr' => $cidr], ['label' => 'Lokal (khusus pengembangan)']);
            }
        }
    }
}
