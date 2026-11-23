<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Repairs databases where the original campus-attendance migration stopped
     * after creating the settings table but before creating approvals.
     */
    public function up(): void
    {
        if (Schema::hasTable('tblCampusAttendanceApproval')) return;

        Schema::create('tblCampusAttendanceApproval', function (Blueprint $table) {
            $table->id('CampusAttendanceApprovalID');
            $table->unsignedBigInteger('RosterPersonID');
            $table->date('AttendanceDate');
            $table->boolean('IsApproved')->default(false);
            $table->string('Remarks', 500);
            $table->unsignedBigInteger('ApprovedByUserID')->nullable();
            $table->timestamps();

            $table->foreign('RosterPersonID')->references('RosterPersonID')->on('tblRosterPerson')->cascadeOnDelete();
            $table->foreign('ApprovedByUserID')->references('id')->on('users')->nullOnDelete();
            $table->unique(['RosterPersonID', 'AttendanceDate'], 'UQ_CampusAttendanceApproval_PersonDate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tblCampusAttendanceApproval');
    }
};
