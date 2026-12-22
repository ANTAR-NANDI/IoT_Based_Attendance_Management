<?php

namespace Tests\Feature;

use App\Http\Controllers\SubjectController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubjectEditSectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)');
        DB::statement('CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, DepartmentID INTEGER, Code TEXT, SubjectName TEXT, SubjectType TEXT, Section TEXT, SubjectSectionID INTEGER, updated_at TEXT)');
        DB::table('tblSubjectSection')->insert([['SubjectSectionID' => 1, 'SubjectSectionName' => 'A'], ['SubjectSectionID' => 2, 'SubjectSectionName' => 'B']]);
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'DepartmentID' => 1, 'Code' => 'EEE-234', 'SubjectName' => 'Original', 'SubjectType' => 'Lab', 'Section' => 'A', 'SubjectSectionID' => 1]);
    }

    private function update(array $extra = []): void
    {
        $request = Request::create('/', 'PUT', array_replace(['Code' => 'EEE-234', 'SubjectName' => 'Updated', 'SubjectType' => 'Lab', 'DepartmentID' => 1], $extra));
        app(SubjectController::class)->update($request, 1);
    }

    public function test_other_fields_can_be_edited_without_submitting_section(): void
    {
        $this->update();
        $this->assertDatabaseHas('tblSubject', ['SubjectID' => 1, 'SubjectName' => 'Updated', 'SubjectSectionID' => 1, 'Section' => 'A']);
    }

    public function test_direct_request_cannot_change_or_clear_section(): void
    {
        foreach ([2, null] as $value) {
            try { $this->update(['SubjectSectionID' => $value]); $this->fail('Expected section validation error'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('SubjectSectionID', $e->errors()); }
        }
        $this->assertDatabaseHas('tblSubject', ['SubjectID' => 1, 'SubjectName' => 'Original', 'SubjectSectionID' => 1]);
    }

    public function test_subject_without_section_keeps_its_existing_legacy_value(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectSectionID' => null, 'Section' => 'General']);
        $this->update();
        $this->assertDatabaseHas('tblSubject', ['SubjectID' => 1, 'SubjectName' => 'Updated', 'SubjectSectionID' => null, 'Section' => 'General']);
    }
}
