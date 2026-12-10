<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            foreach (['in', 'out'] as $side) {
                $table->unsignedTinyInteger($side.'_risk_score')->nullable();
                $table->json($side.'_risk_flags')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $table) {
            $table->dropColumn(['in_risk_score', 'in_risk_flags', 'out_risk_score', 'out_risk_flags']);
        });
    }
};
