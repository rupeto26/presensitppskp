<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['units', 'employee_types'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->string('name')->unique();
                $table->timestamps();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('username')->nullable();
            $table->string('nip')->nullable()->unique();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('employee_type_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('role', ['admin', 'pegawai'])->default('pegawai');
            $table->boolean('must_change_password')->default(true);
            $table->boolean('is_active')->default(true);
            $table->string('reference_photo_path')->nullable();
            $table->json('face_descriptor')->nullable();
        });

        DB::table('users')->select('id')->chunkById(500, function ($users) {
            foreach ($users as $user) {
                DB::table('users')->where('id', $user->id)->update(['username' => 'pegawai-'.$user->id]);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->change();
            $table->unique('username');
        });

        Schema::create('offices', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_m');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('office_ips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('office_id')->constrained()->cascadeOnDelete();
            $table->string('cidr', 49);
            $table->string('label');
            $table->timestamps();
            $table->unique(['office_id', 'cidr']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('date')->index();
            $table->unique(['user_id', 'date']);

            foreach (['in', 'out'] as $side) {
                $table->dateTime($side.'_at')->nullable();
                $table->decimal($side.'_latitude', 10, 7)->nullable();
                $table->decimal($side.'_longitude', 10, 7)->nullable();
                $table->double($side.'_accuracy_m')->nullable();
                $table->unsignedInteger($side.'_distance_m')->nullable();
                $table->foreignId($side.'_office_id')->nullable()->constrained('offices')->restrictOnDelete();
                $table->ipAddress($side.'_ip')->nullable();
                $table->boolean($side.'_ip_is_office')->nullable();
                $table->enum($side.'_mode', ['WFO', 'WFH'])->nullable();
                $table->string($side.'_photo_path')->nullable();
                $table->double($side.'_face_distance')->nullable();
                $table->text($side.'_note')->nullable();
            }

            $table->unsignedInteger('late_minutes')->nullable();
            $table->unsignedInteger('early_leave_minutes')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('office_ips');
        Schema::dropIfExists('offices');

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unit_id');
            $table->dropConstrainedForeignId('employee_type_id');
            $table->dropUnique(['username']);
            $table->dropUnique(['nip']);
            $table->dropColumn([
                'username', 'nip', 'role', 'must_change_password', 'is_active',
                'reference_photo_path', 'face_descriptor',
            ]);
        });

        // Preserve accounts created without an email when rolling back.
        if (! DB::table('users')->whereNull('email')->exists()) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('email')->nullable(false)->change();
            });
        }

        Schema::dropIfExists('employee_types');
        Schema::dropIfExists('units');
    }
};
