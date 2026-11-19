<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tblCampusRoleTimeSetting', function (Blueprint $table) {
            $table->bigIncrements('CampusRoleTimeSettingID');
            $table->string('RoleName', 30)->unique();
            $table->time('EntryTime');
            $table->unsignedSmallInteger('EntryGraceMinutes')->default(0);
            $table->time('LeaveTime');
            $table->unsignedSmallInteger('LeaveGraceMinutes')->default(0);
            $table->boolean('Status')->default(true);
            $table->timestamps();
        });

        $legacy = DB::table('tblCampusAttendanceSetting')->where('id', 1)->first();
        foreach (['Staff', 'Faculty', 'Visitor', 'Student'] as $role) {
            DB::table('tblCampusRoleTimeSetting')->insert([
                'RoleName' => $role,
                'EntryTime' => $legacy->EntryTime ?? '09:30:00',
                'EntryGraceMinutes' => $legacy->EntryGraceMinutes ?? 0,
                'LeaveTime' => '17:00:00',
                'LeaveGraceMinutes' => 0,
                'Status' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tblCampusRoleTimeSetting');
    }
};
