<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $duplicate = DB::table('tblDesignation')->selectRaw('LOWER(TRIM(DesignationName)) AS normalized_name, COUNT(*) AS total')
            ->groupByRaw('LOWER(TRIM(DesignationName))')->havingRaw('COUNT(*) > 1')->first();
        if ($duplicate) {
            throw new RuntimeException('Duplicate designation names exist (example: '.$duplicate->normalized_name.'). Review faculty references and resolve them before migrating. No designation records were changed.');
        }
        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX uq_designation_normalized_name ON tblDesignation (LOWER(TRIM(DesignationName)))');
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `tblDesignation` ADD COLUMN `DesignationIdentityName` VARCHAR(150) GENERATED ALWAYS AS (LOWER(TRIM(`DesignationName`))) STORED, ADD UNIQUE INDEX `uq_designation_normalized_name` (`DesignationIdentityName`)');
        } else {
            throw new RuntimeException('Designation name uniqueness requires MySQL, MariaDB or SQLite.');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') DB::statement('DROP INDEX uq_designation_normalized_name');
        else DB::statement('ALTER TABLE `tblDesignation` DROP INDEX `uq_designation_normalized_name`, DROP COLUMN `DesignationIdentityName`');
    }
};
