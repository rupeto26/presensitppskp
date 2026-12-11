<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $today = today('Asia/Jakarta')->toDateString();

        Schema::table('wfh_locations', function (Blueprint $table) {
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
        });

        DB::table('wfh_locations')->whereNull('valid_from')->update(['valid_from' => $today]);

        Schema::table('wfh_locations', function (Blueprint $table) {
            $table->date('valid_from')->change();
        });
    }

    public function down(): void
    {
        Schema::table('wfh_locations', function (Blueprint $table) {
            $table->dropColumn(['valid_from', 'valid_until']);
        });
    }
};
