<?php

namespace Tests\Feature;

use App\Http\Controllers\RosterAssignmentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PanelSharedLabTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, Status INTEGER, CampusRole TEXT, SourceTeacherID INTEGER)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, SubjectType TEXT)',
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY)',
            'CREATE TABLE tblBatch (BatchID INTEGER PRIMARY KEY, DepartmentID INTEGER)',
            'CREATE TABLE tblSession (SessionID INTEGER PRIMARY KEY)',
            'CREATE TABLE tblSemester (SemesterID INTEGER PRIMARY KEY)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, DeviceID INTEGER)',
            'CREATE TABLE tblDevice (DeviceID INTEGER PRIMARY KEY, Status INTEGER)',
            'CREATE TABLE tblBatchAcademicSetup (DepartmentID INTEGER, BatchID INTEGER, SessionID INTEGER, SemesterID INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE tblRosterSetting (id INTEGER PRIMARY KEY, EntryEarlyMinutes INTEGER, EntryLateMinutes INTEGER, ExitEarlyMinutes INTEGER, ExitLateMinutes INTEGER)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY AUTOINCREMENT, RosterDate TEXT, RosterPersonID INTEGER, ProxyPersonID INTEGER, RosterLocationID INTEGER, AssignmentType TEXT, MakeupOfRosterAssignmentID INTEGER, DepartmentID INTEGER, BatchID INTEGER, SubjectID INTEGER, SubjectGroupID INTEGER, Status TEXT, DeviceID INTEGER, StartTime TEXT, EndTime TEXT, CrossesMidnight INTEGER, EntryEarlyMinutes INTEGER, EntryLateMinutes INTEGER, ExitEarlyMinutes INTEGER, ExitLateMinutes INTEGER, SeriesStartDate TEXT, SeriesEndDate TEXT, RepeatMode TEXT, Weekdays TEXT, RosterSeriesID TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblRosterPerson')->insert([['RosterPersonID' => 1, 'Status' => 1, 'CampusRole' => 'Faculty'], ['RosterPersonID' => 2, 'Status' => 1, 'CampusRole' => 'Faculty']]);
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'SubjectType' => 'Lab']);
        DB::table('tblDepartment')->insert(['DepartmentID' => 1]);
        DB::table('tblBatch')->insert(['BatchID' => 1, 'DepartmentID' => 1]);
        DB::table('tblSession')->insert(['SessionID' => 1]);
        DB::table('tblSemester')->insert(['SemesterID' => 1]);
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 1, 'DeviceID' => 1]);
        DB::table('tblDevice')->insert(['DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterSetting')->insert(['id' => 1, 'EntryEarlyMinutes' => 0, 'EntryLateMinutes' => 0, 'ExitEarlyMinutes' => 0, 'ExitLateMinutes' => 0]);
    }

    private function submit(array $overrides = []): void
    {
        $request = Request::create('/', 'POST', array_replace(['RosterDate' => '2026-12-20', 'RepeatMode' => 'Once', 'RosterPersonID' => 1, 'AddSecondFaculty' => '1', 'SecondFacultyID' => 2, 'AssignmentType' => 'Class Duty', 'DepartmentID' => 1, 'BatchID' => 1, 'SessionID' => 1, 'SemesterID' => 1, 'SubjectID' => 1, 'RosterLocationID' => 1, 'CustomStartTime' => '09:00', 'CustomEndTime' => '10:00', 'Status' => 'Active'], $overrides));
        $request->setUserResolver(fn () => new class { public function hasPermission($permission) { return true; } });
        app(RosterAssignmentController::class)->store($request);
    }

    public function test_two_faculties_get_separate_assignments(): void
    {
        $this->submit();
        $rows = DB::table('tblRosterAssignment')->orderBy('RosterPersonID')->get();
        $this->assertCount(2, $rows);
        $this->assertEquals([1, 2], $rows->pluck('RosterPersonID')->all());
        $this->assertSame($rows[0]->SubjectID, $rows[1]->SubjectID);
        $this->assertSame($rows[0]->RosterLocationID, $rows[1]->RosterLocationID);
        $this->assertSame($rows[0]->StartTime, $rows[1]->StartTime);
    }

    public function test_second_faculty_is_required_and_must_be_different(): void
    {
        foreach ([null, 1] as $id) {
            try { $this->submit(['SecondFacultyID' => $id]); $this->fail('Validation should fail'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('SecondFacultyID', $e->errors()); }
        }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_second_faculty_is_not_allowed_for_theory(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => 'Theory']);
        $this->expectException(ValidationException::class);
        $this->submit();
    }

    public function test_second_faculty_conflict_prevents_both_assignments(): void
    {
        DB::table('tblRosterAssignment')->insert(['RosterDate' => '2026-12-20', 'RosterPersonID' => 2, 'RosterLocationID' => 2, 'Status' => 'Active', 'StartTime' => '09:30', 'EndTime' => '10:30', 'CrossesMidnight' => 0]);
        try { $this->submit(); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_panel_can_add_second_teacher_to_an_existing_lab(): void
    {
        DB::table('tblRosterAssignment')->insert(['RosterDate' => '2026-12-20', 'RosterPersonID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'SubjectID' => 1, 'AssignmentType' => 'Class Duty', 'Status' => 'Active', 'StartTime' => '09:00', 'EndTime' => '10:00', 'CrossesMidnight' => 0]);
        $this->submit(['RosterPersonID' => 2, 'AddSecondFaculty' => '0', 'SecondFacultyID' => null]);
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_panel_rejects_an_overlapping_theory_class(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => 'Theory']);
        DB::table('tblRosterAssignment')->insert(['RosterDate' => '2026-12-20', 'RosterPersonID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'SubjectID' => 1, 'AssignmentType' => 'Class Duty', 'Status' => 'Active', 'StartTime' => '09:00', 'EndTime' => '10:00', 'CrossesMidnight' => 0]);
        try { $this->submit(['RosterPersonID' => 2, 'AddSecondFaculty' => '0', 'SecondFacultyID' => null]); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_mixed_series_cannot_be_recreated_by_the_old_edit_form(): void
    {
        foreach ([['2026-12-20', 1], ['2026-12-27', 2]] as [$date, $person]) {
            DB::table('tblRosterAssignment')->insert(['RosterDate' => $date, 'RosterPersonID' => $person, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'SubjectID' => 1, 'AssignmentType' => 'Class Duty', 'Status' => 'Active', 'StartTime' => '09:00', 'EndTime' => '10:00', 'CrossesMidnight' => 0, 'RosterSeriesID' => 'shared-series']);
        }
        $id = DB::table('tblRosterAssignment')->where('RosterDate', '2026-12-20')->value('RosterAssignmentID');
        $request = Request::create('/', 'PUT', ['RosterDate' => '2026-12-20', 'RepeatMode' => 'Once', 'RosterPersonID' => 1, 'AssignmentType' => 'Class Duty', 'DepartmentID' => 1, 'BatchID' => 1, 'SessionID' => 1, 'SemesterID' => 1, 'SubjectID' => 1, 'RosterLocationID' => 1, 'CustomStartTime' => '09:00', 'CustomEndTime' => '10:00', 'Status' => 'Active']);
        try { app(RosterAssignmentController::class)->update($request, $id); $this->fail('Expected mixed series warning'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Bulk Routine Update', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterDate' => '2026-12-27', 'RosterPersonID' => 2]);
    }
}
