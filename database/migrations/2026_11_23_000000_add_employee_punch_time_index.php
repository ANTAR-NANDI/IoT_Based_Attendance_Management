<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tblAttendanceLog', function (Blueprint $table) {
            $table->index(['EmployeeID', 'PunchTime'], 'idx_attendance_employee_punch');
        });
    }

    public function down(): void
    {
        Schema::table('tblAttendanceLog', function (Blueprint $table) {
            $table->dropIndex('idx_attendance_employee_punch');
        });
    }
};
