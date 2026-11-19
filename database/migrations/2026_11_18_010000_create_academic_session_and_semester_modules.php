<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tblSession', function (Blueprint $table) {
            $table->id('SessionID');
            $table->string('SessionName', 50)->unique();
            $table->boolean('Status')->default(true);
            $table->timestamps();
        });
        Schema::create('tblSemester', function (Blueprint $table) {
            $table->id('SemesterID');
            $table->string('SemesterName', 50)->unique();
            $table->unsignedSmallInteger('SortOrder')->default(0);
            $table->boolean('Status')->default(true);
            $table->timestamps();
        });
        Schema::table('tblBatch', function (Blueprint $table) {
            $table->unsignedBigInteger('SessionID')->nullable()->after('Session');
            $table->unsignedBigInteger('SemesterID')->nullable()->after('Semester');
        });

        DB::table('tblBatch')->orderBy('BatchID')->get()->each(function ($batch) {
            $sessionId = DB::table('tblSession')->where('SessionName', $batch->Session)->value('SessionID')
                ?? DB::table('tblSession')->insertGetId(['SessionName' => $batch->Session, 'Status' => true, 'created_at' => now(), 'updated_at' => now()]);
            $semesterId = DB::table('tblSemester')->where('SemesterName', $batch->Semester)->value('SemesterID')
                ?? DB::table('tblSemester')->insertGetId(['SemesterName' => $batch->Semester, 'SortOrder' => 0, 'Status' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('tblBatch')->where('BatchID', $batch->BatchID)->update(['SessionID' => $sessionId, 'SemesterID' => $semesterId]);
        });

        Schema::table('tblBatch', function (Blueprint $table) {
            $table->foreign('SessionID')->references('SessionID')->on('tblSession')->nullOnDelete();
            $table->foreign('SemesterID')->references('SemesterID')->on('tblSemester')->nullOnDelete();
            $table->index(['DepartmentID', 'SessionID', 'SemesterID'], 'idx_batch_academic_setup');
        });
    }

    public function down(): void
    {
        Schema::table('tblBatch', function (Blueprint $table) {
            $table->dropForeign(['SessionID']);
            $table->dropForeign(['SemesterID']);
            $table->dropIndex('idx_batch_academic_setup');
            $table->dropColumn(['SessionID', 'SemesterID']);
        });
        Schema::dropIfExists('tblSemester');
        Schema::dropIfExists('tblSession');
    }
};
