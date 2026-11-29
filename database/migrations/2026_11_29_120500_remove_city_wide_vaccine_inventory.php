<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('vaccine_inventory')->whereNull('health_station_id')->delete();

        Schema::table('vaccine_inventory', function (Blueprint $table) {
            $table->foreignId('health_station_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('vaccine_inventory', function (Blueprint $table) {
            $table->foreignId('health_station_id')->nullable()->change();
        });
    }
};
