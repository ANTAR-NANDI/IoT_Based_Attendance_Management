<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tblRosterSetting', function (Blueprint $table) {
            $table->unsignedSmallInteger('StaffGraceMinutes')->default(0)->after('TeacherGraceMinutes');
            $table->unsignedSmallInteger('VisitorGraceMinutes')->default(0)->after('StaffGraceMinutes');
        });
    }

    public function down(): void
    {
        Schema::table('tblRosterSetting', function (Blueprint $table) {
            $table->dropColumn(['StaffGraceMinutes', 'VisitorGraceMinutes']);
        });
    }
};
