<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineImportController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

class RoutineImportGroupTest extends TestCase
{
    public function test_template_section_dropdown_shows_each_name_once_but_keeps_all_reference_rows(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'routine-test-');
        copy(public_path('templates/routine-import-template.xlsx'), $path);
        try {
            $sections = [
                (object) ['AcademicSectionName' => 'A', 'AcademicSectionID' => 1, 'DepartmentName' => 'CSE', 'BatchName' => '50'],
                (object) ['AcademicSectionName' => 'a', 'AcademicSectionID' => 2, 'DepartmentName' => 'EEE', 'BatchName' => '51'],
                (object) ['AcademicSectionName' => 'B', 'AcademicSectionID' => 3, 'DepartmentName' => 'CSE', 'BatchName' => '50'],
            ];
            $subjects = [
                (object) ['SubjectID' => 10, 'Code' => 'CSE101', 'SubjectSectionName' => 'A', 'DepartmentName' => 'CSE'],
                (object) ['SubjectID' => 11, 'Code' => 'CSE101', 'SubjectSectionName' => 'B', 'DepartmentName' => 'CSE'],
            ];
            $subjectSections = [(object) ['SubjectSectionID' => 1, 'SubjectSectionName' => 'A'], (object) ['SubjectSectionID' => 2, 'SubjectSectionName' => 'B'], (object) ['SubjectSectionID' => 3, 'SubjectSectionName' => 'C']];
            (new ReflectionMethod(RoutineImportController::class, 'refreshLookupWorksheets'))->invoke(app(RoutineImportController::class), $path, [], $subjects, [], [], $sections, $subjectSections);
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path));
            $main = $zip->getFromName('xl/worksheets/sheet1.xml');
            $reference = $zip->getFromName('xl/worksheets/sheet7.xml');
            $subjectReference = $zip->getFromName('xl/worksheets/sheet3.xml');
            $zip->close();
            $this->assertStringContainsString('Sections!$E$2:$E$3', $main);
            $this->assertStringContainsString('Subjects!$F$2:$F$4', $main);
            $this->assertStringContainsString('EEE', $reference);
            $this->assertStringContainsString('r="E2"', $reference);
            $this->assertStringContainsString('r="E3"', $reference);
            $this->assertStringNotContainsString('r="E4"', $reference);
            $this->assertStringContainsString('SUBSTITUTE(D2', $main);
            $this->assertStringContainsString('TRIM(E2)', $main);
            $this->assertStringContainsString('CSE101|A', $subjectReference);
            $this->assertStringContainsString('CSE101|B', $subjectReference);
            $this->assertStringContainsString('r="F4"', $subjectReference);
        } finally {
            unlink($path);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('tblSubjectSection', function (Blueprint $t) { $t->id('SubjectSectionID'); $t->string('SubjectSectionName'); });
        Schema::create('tblSubject', function (Blueprint $t) { $t->id('SubjectID'); $t->string('Code'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('SubjectSectionID'); $t->string('SubjectType'); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName')->nullable(); $t->string('EmployeeCode'); $t->string('ZKUserID')->nullable(); $t->boolean('Status'); });
        Schema::create('tblDevice', function (Blueprint $t) { $t->id('DeviceID'); $t->boolean('Status'); });
        Schema::create('tblRosterLocation', function (Blueprint $t) { $t->id('RosterLocationID'); $t->unsignedBigInteger('DeviceID'); $t->boolean('Status'); });
        Schema::create('tblAcademicSection', function (Blueprint $t) { $t->id('AcademicSectionID'); $t->string('AcademicSectionName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblSubjectGroup', function (Blueprint $t) { $t->id('SubjectGroupID'); $t->string('SubjectGroupName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        DB::table('tblSubjectSection')->insert(['SubjectSectionID' => 1, 'SubjectSectionName' => 'A']);
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'Code' => 'CSE101', 'DepartmentID' => 1, 'SubjectSectionID' => 1, 'SubjectType' => 'Theory']);
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 1, 'PersonName' => 'Teacher One', 'EmployeeCode' => 'T-01', 'ZKUserID' => '123', 'Status' => 1]);
        DB::table('tblDevice')->insert(['DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 1, 'DeviceID' => 1, 'Status' => 1]);
        DB::table('tblAcademicSection')->insert(['AcademicSectionID' => 1, 'AcademicSectionName' => 'A', 'DepartmentID' => 1, 'BatchID' => 1, 'Status' => 1]);
        DB::table('tblSubjectGroup')->insert(['SubjectGroupID' => 1, 'SubjectGroupName' => 'G1', 'DepartmentID' => 1, 'BatchID' => 1, 'Status' => 1]);
    }

    private function resolve(int $batch, string $section = ''): array
    {
        return (new ReflectionMethod(RoutineImportController::class, 'resolveRows'))->invoke(app(RoutineImportController::class), [
            ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Teacher Code', 'Room Number', 'Room ID', 'Group', 'Section'],
            ['Sunday', '09:00', '10:00', 'CSE101', 'A', 'T-01', '101', '1', 'G1', $section],
        ], 1, $batch, '2026-01-01', '2026-01-31');
    }

    public function test_theory_subject_accepts_group_for_its_department_and_batch(): void
    {
        $this->assertSame(1, $this->resolve(1)[0]['group']->SubjectGroupID);
    }

    public function test_multiple_teacher_codes_on_one_class_produce_separate_assignments(): void
    {
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 2, 'PersonName' => 'Teacher Two', 'EmployeeCode' => 'T-02', 'ZKUserID' => '456', 'Status' => 1]);
        $rows = (new ReflectionMethod(RoutineImportController::class, 'resolveRows'))->invoke(app(RoutineImportController::class), [
            ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Teacher Name', 'Teacher Code', 'Room Number', 'Room ID'],
            ['Sunday', '09:00', '10:00', 'CSE101', 'A', "Teacher One\nTeacher Two", "T-01\nT-02", '101', '1'],
        ], 1, 1, '2026-01-01', '2026-01-31');
        $this->assertCount(2, $rows);
        $this->assertSame([1, 2], array_map(fn ($r) => $r['teacher']->RosterPersonID, $rows));
        $this->assertSame($rows[0]['subject']->SubjectID, $rows[1]['subject']->SubjectID);
        $this->assertSame($rows[0]['room']->RosterLocationID, $rows[1]['room']->RosterLocationID);
    }

    public function test_multiple_teacher_names_require_matching_codes(): void
    {
        $this->expectExceptionMessage('enter one Teacher Code for each teacher name');
        (new ReflectionMethod(RoutineImportController::class, 'resolveRows'))->invoke(app(RoutineImportController::class), [
            ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Teacher Name', 'Teacher Code', 'Room Number', 'Room ID'],
            ['Sunday', '09:00', '10:00', 'CSE101', 'A', "Teacher One\nTeacher Two", 'T-01', '101', '1'],
        ], 1, 1, '2026-01-01', '2026-01-31');
    }

    public function test_routine_accepts_subject_owned_by_another_department(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['DepartmentID' => 2]);
        $this->assertSame(1, $this->resolve(1)[0]['subject']->SubjectID);
    }

    public function test_ambiguous_subject_code_and_section_are_rejected(): void
    {
        DB::table('tblSubject')->insert(['SubjectID' => 2, 'Code' => 'CSE101', 'DepartmentID' => 2, 'SubjectSectionID' => 1, 'SubjectType' => 'Theory']);
        $this->expectExceptionMessage('match multiple subjects');
        $this->resolve(1);
    }

    public function test_section_is_resolved_for_selected_batch(): void
    {
        $this->assertSame(1, $this->resolve(1, 'A')[0]['section']->AcademicSectionID);
    }

    public function test_section_from_another_batch_is_rejected(): void
    {
        $this->expectExceptionMessage("section 'A' was not found or is inactive");
        $this->resolve(2, 'A');
    }

    public function test_routine_rejects_missing_or_ambiguous_teacher_biometric_id(): void
    {
        DB::table('tblRosterPerson')->where('RosterPersonID', 1)->update(['ZKUserID' => null]);
        try {
            $this->resolve(1);
            $this->fail('A teacher without a ZKT ID must not be imported.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('valid numeric ZKT user ID', $exception->getMessage());
        }
        DB::table('tblRosterPerson')->where('RosterPersonID', 1)->update(['ZKUserID' => '123']);
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 2, 'EmployeeCode' => 'T-02', 'ZKUserID' => '00123', 'Status' => 0]);
        $this->expectExceptionMessage('ZKT user ID is assigned to multiple people');
        $this->resolve(1);
    }

    public function test_group_from_another_batch_is_rejected(): void
    {
        $this->expectExceptionMessage("group 'G1' was not found or is inactive");
        $this->resolve(2);
    }
}
