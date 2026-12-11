<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class WfhValidityMigrationTest extends TestCase
{
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        $this->assertContains(DB::connection()->getDatabaseName(), [':memory:', 'presensi_test']);
    }

    public function test_migration_backfills_jakarta_date_and_preserves_attendance_reference(): void
    {
        $migration = require database_path('migrations/2026_12_11_000001_add_validity_to_wfh_locations.php');
        $this->travelTo(Carbon::parse('2026-12-15 17:01:00', 'UTC'));
        $migration->down();
        try {
            $this->assertFalse(Schema::hasColumn('wfh_locations', 'valid_from'));
            $this->assertFalse(Schema::hasColumn('wfh_locations', 'valid_until'));
            $employee = User::factory()->create();
            $locationId = DB::table('wfh_locations')->insertGetId([
                'user_id' => $employee->id, 'name' => 'Rumah lama', 'latitude' => -6.2, 'longitude' => 106.8,
            ]);
            $employee->attendances()->create(['date' => '2026-12-15', 'in_wfh_location_id' => $locationId]);
        } finally {
            $migration->up();
        }

        $this->assertDatabaseHas('wfh_locations', ['id' => $locationId, 'valid_from' => '2026-12-16', 'valid_until' => null]);
        $this->assertDatabaseHas('attendances', ['in_wfh_location_id' => $locationId]);
        $columns = collect(Schema::getColumns('wfh_locations'))->keyBy('name');
        $this->assertFalse($columns['valid_from']['nullable']);
        $this->assertNull($columns['valid_from']['default']);
        $this->assertTrue($columns['valid_until']['nullable']);
    }
}
