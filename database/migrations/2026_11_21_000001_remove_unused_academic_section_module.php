<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tblAcademicSection')) {
            return;
        }

        if (!Schema::hasColumn('tblAcademicSection', 'DepartmentID')) {
            Schema::table('tblAcademicSection', function (Blueprint $table) {
                $table->unsignedBigInteger('DepartmentID')->nullable()->after('AcademicSectionID');
            });

            Schema::table('tblAcademicSection', function (Blueprint $table) {
                $table->dropUnique(['AcademicSectionName']);
                $table->unique(['DepartmentID', 'AcademicSectionName']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tblAcademicSection') && Schema::hasColumn('tblAcademicSection', 'DepartmentID')) {
            Schema::table('tblAcademicSection', function (Blueprint $table) {
                $table->dropUnique(['DepartmentID', 'AcademicSectionName']);
                $table->dropColumn('DepartmentID');
                $table->unique('AcademicSectionName');
            });
        }
    }
};
