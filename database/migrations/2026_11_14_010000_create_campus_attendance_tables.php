<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tblCampusAttendanceSetting', function (Blueprint $table) {
            $table->tinyInteger('id')->primary();
            $table->time('EntryTime')->default('09:30:00');
            $table->unsignedSmallInteger('EntryGraceMinutes')->default(20);
            $table->unsignedBigInteger('CampusDeviceID')->nullable();
            $table->timestamps();
            $table->foreign('CampusDeviceID')->references('DeviceID')->on('tblDevice')->nullOnDelete();
        });

        DB::table('tblCampusAttendanceSetting')->insert([
            'id' => 1,
            'EntryTime' => '09:30:00',
            'EntryGraceMinutes' => 20,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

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
        Schema::dropIfExists('tblCampusAttendanceSetting');
    }
};
