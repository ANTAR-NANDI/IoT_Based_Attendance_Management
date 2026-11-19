<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tblRosterAssignment', function (Blueprint $table) {
            $table->unsignedBigInteger('MakeupOfRosterAssignmentID')->nullable()->unique()->after('RosterAssignmentID');
            $table->foreign('MakeupOfRosterAssignmentID', 'fk_roster_makeup_source')
                ->references('RosterAssignmentID')->on('tblRosterAssignment')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tblRosterAssignment', function (Blueprint $table) {
            $table->dropForeign('fk_roster_makeup_source');
            $table->dropUnique(['MakeupOfRosterAssignmentID']);
            $table->dropColumn('MakeupOfRosterAssignmentID');
        });
    }
};
