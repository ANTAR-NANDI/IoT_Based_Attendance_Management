<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        // Refuse to merge existing subjects: routines and student enrollments
        // may reference their distinct IDs.
        $duplicate = DB::table('tblSubject')
            ->selectRaw('LOWER(TRIM(Code)) AS normalized_code, COALESCE(SubjectSectionID, 0) AS section_key, COUNT(*) AS total')
            ->groupByRaw('LOWER(TRIM(Code)), COALESCE(SubjectSectionID, 0)')
            ->havingRaw('COUNT(*) > 1')->first();
        if ($duplicate) {
            throw new RuntimeException('Duplicate subject code and section records exist (example: '.$duplicate->normalized_code.', section ID '.$duplicate->section_key.'). Review their routine and enrollment references before applying this migration. No subjects were changed.');
        }

        $driver = DB::getDriverName();
        if ($driver === 'sqlite') {
            DB::statement('CREATE UNIQUE INDEX uq_subject_identity_code_section ON tblSubject (LOWER(TRIM(Code)), COALESCE(SubjectSectionID, 0))');
        } elseif ($driver === 'mysql' || $driver === 'mariadb') {
            // One atomic ALTER prevents a partial schema if uniqueness fails.
            DB::statement('ALTER TABLE `tblSubject` ADD COLUMN `SubjectIdentityCode` VARCHAR(20) GENERATED ALWAYS AS (LOWER(TRIM(`Code`))) STORED, ADD COLUMN `SubjectIdentitySectionID` BIGINT UNSIGNED GENERATED ALWAYS AS (COALESCE(`SubjectSectionID`, 0)) STORED, ADD UNIQUE INDEX `uq_subject_identity_code_section` (`SubjectIdentityCode`, `SubjectIdentitySectionID`)');
        } else {
            throw new RuntimeException('Subject identity uniqueness is supported only on MySQL, MariaDB and SQLite.');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX uq_subject_identity_code_section');
        } else {
            DB::statement('ALTER TABLE `tblSubject` DROP INDEX `uq_subject_identity_code_section`, DROP COLUMN `SubjectIdentityCode`, DROP COLUMN `SubjectIdentitySectionID`');
        }
    }
};
