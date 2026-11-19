<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('tblSubject', 'Section')) {
            Schema::table('tblSubject', function (Blueprint $table) {
                $table->string('Section', 50)->default('General')->after('SubjectName');
            });
        }

        // Older subject records did not have a teaching-section field. Keep
        // all duplicates rather than deleting or merging them, and give each
        // duplicate a distinct temporary label that an administrator can
        // rename to the actual Section A, Section B, etc.
        DB::table('tblSubject')
            ->select('DepartmentID', 'Code')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('DepartmentID', 'Code')
            ->having('total', '>', 1)
            ->get()
            ->each(function ($group) {
                DB::table('tblSubject')
                    ->where('DepartmentID', $group->DepartmentID)
                    ->where('Code', $group->Code)
                    ->orderBy('SubjectID')
                    ->get(['SubjectID', 'Section'])
                    ->values()
                    ->each(function ($subject, $index) {
                        if ($subject->Section === 'General' && $index > 0) {
                            DB::table('tblSubject')
                                ->where('SubjectID', $subject->SubjectID)
                                ->update(['Section' => 'Legacy '.($index + 1)]);
                        }
                    });
            });

        $hasCompositeIndex = collect(DB::select('SHOW INDEX FROM tblSubject'))
            ->contains(fn ($index) => $index->Key_name === 'uq_subject_department_code_section');
        if (!$hasCompositeIndex) {
            Schema::table('tblSubject', function (Blueprint $table) {
            $table->unique(['DepartmentID', 'Code', 'Section'], 'uq_subject_department_code_section');
            });
        }
    }
    public function down(): void
    {
        $hasCompositeIndex = collect(DB::select('SHOW INDEX FROM tblSubject'))
            ->contains(fn ($index) => $index->Key_name === 'uq_subject_department_code_section');
        Schema::table('tblSubject', function (Blueprint $table) use ($hasCompositeIndex) {
            if ($hasCompositeIndex) $table->dropUnique('uq_subject_department_code_section');
            $table->dropColumn('Section');
        });
    }
};
