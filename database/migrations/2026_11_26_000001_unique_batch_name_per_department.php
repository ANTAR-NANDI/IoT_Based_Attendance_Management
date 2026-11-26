<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $duplicates = DB::table('tblBatch')->whereNotNull('DepartmentID')
            ->select('DepartmentID', 'BatchName')->groupBy('DepartmentID', 'BatchName')
            ->havingRaw('COUNT(*) > 1')->exists();
        if ($duplicates) {
            throw new RuntimeException('Duplicate batch names exist within a department. Resolve them before applying the batch uniqueness migration.');
        }
        Schema::table('tblBatch', function (Blueprint $table) {
            $table->unique(['DepartmentID', 'BatchName'], 'batch_department_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tblBatch', fn (Blueprint $table) => $table->dropUnique('batch_department_name_unique'));
    }
};
