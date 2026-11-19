<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tblBatchAcademicSetup', function (Blueprint $table) {
            $table->id('BatchAcademicSetupID');
            $table->unsignedBigInteger('DepartmentID');
            $table->unsignedBigInteger('BatchID');
            $table->unsignedBigInteger('SessionID');
            $table->unsignedBigInteger('SemesterID');
            $table->timestamps();
            $table->unique(['DepartmentID', 'BatchID', 'SessionID', 'SemesterID'], 'uq_batch_academic_setup');
            $table->foreign('DepartmentID')->references('DepartmentID')->on('tblDepartment')->cascadeOnDelete();
            $table->foreign('BatchID')->references('BatchID')->on('tblBatch')->cascadeOnDelete();
            $table->foreign('SessionID')->references('SessionID')->on('tblSession')->restrictOnDelete();
            $table->foreign('SemesterID')->references('SemesterID')->on('tblSemester')->restrictOnDelete();
        });

        DB::table('tblBatch')->whereNotNull('SessionID')->whereNotNull('SemesterID')->orderBy('BatchID')->each(function ($batch) {
            DB::table('tblBatchAcademicSetup')->insertOrIgnore([
                'DepartmentID' => $batch->DepartmentID,
                'BatchID' => $batch->BatchID,
                'SessionID' => $batch->SessionID,
                'SemesterID' => $batch->SemesterID,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tblBatchAcademicSetup');
    }
};
