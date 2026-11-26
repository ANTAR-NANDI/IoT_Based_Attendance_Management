<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $oldUnique = collect(Schema::getIndexes('tblSubjectGroup'))->first(fn ($index) => $index['unique'] && !$index['primary'] && array_map('strtolower', $index['columns']) === ['subjectgroupname']);
        Schema::table('tblSubjectGroup', function (Blueprint $table) use ($oldUnique) {
            if ($oldUnique) $table->dropUnique($oldUnique['name']);
            $table->unsignedBigInteger('DepartmentID')->nullable();
            $table->unsignedBigInteger('BatchID')->nullable();
            $table->foreign('DepartmentID')->references('DepartmentID')->on('tblDepartment')->restrictOnDelete();
            $table->foreign('BatchID')->references('BatchID')->on('tblBatch')->restrictOnDelete();
            $table->unique(['DepartmentID', 'BatchID', 'SubjectGroupName'], 'group_department_batch_name_unique');
        });
        Schema::table('tblRosterAssignment', function (Blueprint $table) {
            $table->unsignedBigInteger('AcademicSectionID')->nullable();
            $table->foreign('AcademicSectionID')->references('AcademicSectionID')->on('tblAcademicSection')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tblRosterAssignment', function (Blueprint $table) {
            $table->dropForeign(['AcademicSectionID']);
            $table->dropColumn('AcademicSectionID');
        });
        Schema::table('tblSubjectGroup', function (Blueprint $table) {
            $table->dropUnique('group_department_batch_name_unique');
            $table->dropForeign(['DepartmentID']);
            $table->dropForeign(['BatchID']);
            $table->dropColumn(['DepartmentID', 'BatchID']);
        });
    }
};
