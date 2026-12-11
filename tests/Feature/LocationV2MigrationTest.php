<?php

namespace Tests\Feature;

use App\Models\Office;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LocationV2MigrationTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertContains(DB::connection()->getDatabaseName(), [':memory:', 'presensi_test']);
    }

    public function test_location_migration_can_be_reversed_and_reapplied(): void
    {
        $migration = require database_path('migrations/2026_12_11_000000_add_location_v2.php');
        $validity = require database_path('migrations/2026_12_11_000001_add_validity_to_wfh_locations.php');
        $office = Office::create(['name' => 'Kantor lama', 'latitude' => 0, 'longitude' => 0, 'radius_m' => 100]);

        $validity->down();
        $migration->down();
        try {
            $this->assertModelExists($office);
            $this->assertFalse(Schema::hasTable('wfh_locations'));
            $this->assertFalse(Schema::hasTable('office_wifi_outage_logs'));
            $this->assertFalse(Schema::hasColumn('offices', 'wifi_outage_until'));
            $this->assertFalse(Schema::hasColumn('attendances', 'in_wfh_location_id'));
            $this->assertFalse(Schema::hasColumn('attendances', 'out_wifi_outage'));
        } finally {
            $migration->up();
            $validity->up();
        }

        $this->assertModelExists($office);
        $this->assertTrue(Schema::hasTable('wfh_locations'));
        $this->assertTrue(Schema::hasColumn('attendances', 'in_wifi_outage'));
    }
}
