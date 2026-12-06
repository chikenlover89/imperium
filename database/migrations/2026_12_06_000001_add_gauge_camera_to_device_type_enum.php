<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE devices MODIFY COLUMN type ENUM('th_sensor','power_switch','water_sensor','gauge_camera','unknown') NOT NULL DEFAULT 'unknown'");
        }
    }

    public function down(): void
    {
        DB::table('devices')->where('type', 'gauge_camera')->update(['type' => 'unknown']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE devices MODIFY COLUMN type ENUM('th_sensor','power_switch','water_sensor','unknown') NOT NULL DEFAULT 'unknown'");
        }
    }
};
