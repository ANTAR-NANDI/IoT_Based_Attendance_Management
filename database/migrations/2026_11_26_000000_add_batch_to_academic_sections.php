<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $oldUnique = collect(Schema::getIndexes('tblAcademicSection'))->first(fn ($index) => $index['unique'] && !$index['primary'] && array_map('strtolower', $index['columns']) === ['departmentid', 'academicsectionname']);
        Schema::table('tblAcademicSection', function (Blueprint $table) use ($oldUnique) {
            if ($oldUnique) $table->dropUnique($oldUnique['name']);
            $table->unsignedBigInteger('BatchID')->nullable();
            $table->foreign('BatchID')->references('BatchID')->on('tblBatch')->restrictOnDelete();
            $table->unique(['DepartmentID', 'BatchID', 'AcademicSectionName'], 'academic_section_dept_batch_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('tblAcademicSection', function (Blueprint $table) {
            $table->dropUnique('academic_section_dept_batch_name_unique');
            $table->dropForeign(['BatchID']);
            $table->dropColumn('BatchID');
        });
        // Sections may now share a name across batches; do not discard them on rollback.
    }
};
