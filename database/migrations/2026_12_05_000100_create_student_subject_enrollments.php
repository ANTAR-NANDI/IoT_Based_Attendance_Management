<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('student_subject_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('subject_id')->constrained('tblSubject', 'SubjectID')->restrictOnDelete();
            $table->foreignId('department_id')->constrained('tblDepartment', 'DepartmentID')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('tblBatch', 'BatchID')->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('tblAcademicSection', 'AcademicSectionID')->restrictOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tblSubjectGroup', 'SubjectGroupID')->restrictOnDelete();
            $table->string('enrollment_type', 20);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->string('remarks', 255)->nullable();
            $table->timestamps();
            $table->index(['student_id', 'subject_id', 'start_date'], 'student_course_date_idx');
            $table->index(['subject_id', 'batch_id', 'start_date'], 'course_batch_date_idx');
        });
    }
    public function down(): void { Schema::dropIfExists('student_subject_enrollments'); }
};
