<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('access_roles', fn (Blueprint $table) => $table->string('attendance_category', 20)->nullable());
        Schema::table('tblRosterPerson', function (Blueprint $table) {
            $table->foreignId('access_role_id')->nullable()->constrained('access_roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tblRosterPerson', fn (Blueprint $table) => $table->dropConstrainedForeignId('access_role_id'));
        Schema::table('access_roles', fn (Blueprint $table) => $table->dropColumn('attendance_category'));
    }
};
