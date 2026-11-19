<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tblSubjectSection')) {
            Schema::create('tblSubjectSection', function (Blueprint $table) {
                $table->bigIncrements('SubjectSectionID');
                $table->string('SubjectSectionName', 50)->unique();
                $table->boolean('Status')->default(true);
                $table->timestamps();
            });
        }

        DB::table('tblSubject')->select('Section')->distinct()->orderBy('Section')->get()
            ->each(fn ($row) => DB::table('tblSubjectSection')->insertOrIgnore([
                'SubjectSectionName' => $row->Section,
                'Status' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        if (!Schema::hasColumn('tblSubject', 'SubjectSectionID')) {
            Schema::table('tblSubject', function (Blueprint $table) {
                $table->unsignedBigInteger('SubjectSectionID')->nullable()->after('Section');
            });
        }

        DB::table('tblSubject as subject')
            ->join('tblSubjectSection as section', 'subject.Section', '=', 'section.SubjectSectionName')
            ->update(['subject.SubjectSectionID' => DB::raw('section.SubjectSectionID')]);

        $hasSectionIndex = collect(DB::select('SHOW INDEX FROM tblSubject'))
            ->contains(fn ($index) => $index->Key_name === 'tblsubject_subjectsectionid_index');
        if (!$hasSectionIndex) {
            Schema::table('tblSubject', function (Blueprint $table) {
                $table->index('SubjectSectionID', 'tblsubject_subjectsectionid_index');
            });
        }

        $hasSectionForeignKey = !empty(DB::select("SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'tblsubject' AND COLUMN_NAME = 'SubjectSectionID' AND REFERENCED_TABLE_NAME IS NOT NULL"));
        if (!$hasSectionForeignKey) {
            Schema::table('tblSubject', function (Blueprint $table) {
                $table->foreign('SubjectSectionID')->references('SubjectSectionID')->on('tblSubjectSection')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::table('tblSubject', function (Blueprint $table) {
            $table->dropForeign(['SubjectSectionID']);
            $table->dropIndex('tblsubject_subjectsectionid_index');
            $table->dropColumn('SubjectSectionID');
        });
        Schema::dropIfExists('tblSubjectSection');
    }
};
