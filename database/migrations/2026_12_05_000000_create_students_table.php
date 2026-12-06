<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->foreignId('roster_person_id')->unique()->constrained('tblRosterPerson', 'RosterPersonID')->restrictOnDelete();
            $table->string('student_id', 50)->unique();
            $table->foreignId('department_id')->constrained('tblDepartment', 'DepartmentID')->restrictOnDelete();
            $table->foreignId('batch_id')->constrained('tblBatch', 'BatchID')->restrictOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('tblAcademicSection', 'AcademicSectionID')->restrictOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('tblSubjectGroup', 'SubjectGroupID')->restrictOnDelete();
            $table->string('email')->nullable();
            $table->timestamps();
            $table->index(['department_id', 'batch_id']);
        });
    }
    public function down(): void { Schema::dropIfExists('students'); }
};
