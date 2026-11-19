<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tblTeacherAttendanceCorrection')) Schema::create('tblTeacherAttendanceCorrection', function (Blueprint $table) {
            $table->bigIncrements('TeacherAttendanceCorrectionID');
            $table->unsignedBigInteger('RosterPersonID');
            $table->date('AttendanceDate');
            $table->time('OriginalFirstIn')->nullable();
            $table->time('OriginalLastOut')->nullable();
            $table->time('CorrectedFirstIn')->nullable();
            $table->time('CorrectedLastOut')->nullable();
            $table->string('Reason', 500);
            $table->unsignedBigInteger('CorrectedByUserID');
            $table->timestamps();
            $table->foreign('RosterPersonID')->references('RosterPersonID')->on('tblRosterPerson')->cascadeOnDelete();
            $table->foreign('CorrectedByUserID')->references('id')->on('users')->restrictOnDelete();
            $table->index(['AttendanceDate', 'RosterPersonID'], 'idx_teacher_attendance_date_person');
        });
        else {
            $hasIndex = collect(\Illuminate\Support\Facades\DB::select('SHOW INDEX FROM tblTeacherAttendanceCorrection'))
                ->contains(fn ($index) => $index->Key_name === 'idx_teacher_attendance_date_person');
            if (!$hasIndex) Schema::table('tblTeacherAttendanceCorrection', function (Blueprint $table) {
                $table->index(['AttendanceDate', 'RosterPersonID'], 'idx_teacher_attendance_date_person');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tblTeacherAttendanceCorrection');
    }
};
