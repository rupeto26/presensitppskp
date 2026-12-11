<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offices', function (Blueprint $table) {
            $table->dateTime('wifi_outage_until')->nullable();
            $table->string('wifi_outage_reason')->nullable();
            $table->foreignId('wifi_outage_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('office_wifi_outage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('action', ['start', 'end']);
            $table->string('reason')->nullable();
            $table->dateTime('created_at');
        });

        Schema::create('wfh_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_m')->default(100);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('attendances', function (Blueprint $table) {
            foreach (['in', 'out'] as $side) {
                $table->foreignId($side.'_wfh_location_id')->nullable()->constrained('wfh_locations')->nullOnDelete();
                $table->boolean($side.'_wifi_outage')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            foreach (['in', 'out'] as $side) {
                $table->dropConstrainedForeignId($side.'_wfh_location_id');
                $table->dropColumn($side.'_wifi_outage');
            }
        });
        Schema::dropIfExists('wfh_locations');
        Schema::dropIfExists('office_wifi_outage_logs');
        Schema::table('offices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('wifi_outage_by');
            $table->dropColumn(['wifi_outage_until', 'wifi_outage_reason']);
        });
    }
};
