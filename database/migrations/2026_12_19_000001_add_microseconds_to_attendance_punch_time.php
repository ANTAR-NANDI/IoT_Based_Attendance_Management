<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `tblAttendanceLog` MODIFY `PunchTime` DATETIME(6) NOT NULL');
        }
    }

    public function down(): void
    {
        // Reducing precision would discard punch information.
    }
};
