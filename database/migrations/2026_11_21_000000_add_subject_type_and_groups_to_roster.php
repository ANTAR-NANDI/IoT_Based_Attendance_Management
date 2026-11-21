<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tblAcademicSection', function (Blueprint $table) {
            $table->id('AcademicSectionID');
            $table->unsignedBigInteger('DepartmentID');
            $table->string('AcademicSectionName', 50);
            $table->boolean('Status')->default(true);
            $table->timestamps();
            $table->unique(['DepartmentID', 'AcademicSectionName']);
        });

        Schema::create('tblSubjectGroup', function (Blueprint $table) {
            $table->id('SubjectGroupID');
            $table->string('SubjectGroupName', 50)->unique();
            $table->boolean('Status')->default(true);
            $table->timestamps();
        });

        Schema::table('tblSubject', function (Blueprint $table) {
            $table->string('SubjectType', 20)->default('Theory')->after('SubjectName');
        });

        Schema::table('tblRosterAssignment', function (Blueprint $table) {
            $table->unsignedBigInteger('SubjectGroupID')->nullable()->after('SubjectID');
            $table->foreign('SubjectGroupID')->references('SubjectGroupID')->on('tblSubjectGroup')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tblRosterAssignment', function (Blueprint $table) {
            $table->dropForeign(['SubjectGroupID']);
            $table->dropColumn('SubjectGroupID');
        });

        Schema::table('tblSubject', function (Blueprint $table) {
            $table->dropColumn('SubjectType');
        });

        Schema::dropIfExists('tblSubjectGroup');
        Schema::dropIfExists('tblAcademicSection');
    }
};
