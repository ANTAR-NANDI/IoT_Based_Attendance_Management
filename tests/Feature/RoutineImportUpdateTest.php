<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineImportController;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoutineImportUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY)',
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, EmployeeCode TEXT, ZKUserID TEXT, Status INTEGER)',
            'CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, Code TEXT, SubjectSectionID INTEGER, SubjectType TEXT)',
            'CREATE TABLE tblDevice (DeviceID INTEGER PRIMARY KEY, Status INTEGER)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, LocationName TEXT, DeviceID INTEGER, Status INTEGER)',
            'CREATE TABLE tblRosterSetting (id INTEGER PRIMARY KEY, EntryEarlyMinutes INTEGER, EntryLateMinutes INTEGER, ExitEarlyMinutes INTEGER, ExitLateMinutes INTEGER)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY AUTOINCREMENT, RosterSeriesID TEXT, RosterDate TEXT, SeriesStartDate TEXT, SeriesEndDate TEXT, RepeatMode TEXT, Weekdays TEXT, RosterPersonID INTEGER, ProxyPersonID INTEGER, RosterShiftID INTEGER, RosterLocationID INTEGER, DeviceID INTEGER, AssignmentType TEXT, DepartmentID INTEGER, BatchID INTEGER, SubjectID INTEGER, SubjectGroupID INTEGER, AcademicSectionID INTEGER, StartTime TEXT, EndTime TEXT, CrossesMidnight INTEGER, EntryEarlyMinutes INTEGER, EntryLateMinutes INTEGER, ExitEarlyMinutes INTEGER, ExitLateMinutes INTEGER, Status TEXT, Remarks TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblDepartment')->insert(['DepartmentID' => 1]);
        DB::table('tblRosterPerson')->insert([['RosterPersonID' => 1, 'PersonName' => 'Teacher One', 'EmployeeCode' => 'T1', 'ZKUserID' => '123', 'Status' => 1], ['RosterPersonID' => 2, 'PersonName' => 'Teacher Two', 'EmployeeCode' => 'T2', 'ZKUserID' => '456', 'Status' => 1], ['RosterPersonID' => 3, 'PersonName' => 'Teacher Three', 'EmployeeCode' => 'T3', 'ZKUserID' => '789', 'Status' => 1]]);
        DB::table('tblSubjectSection')->insert(['SubjectSectionID' => 1, 'SubjectSectionName' => 'A']);
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'Code' => 'CSE101', 'SubjectSectionID' => 1, 'SubjectType' => 'Lab']);
        DB::table('tblDevice')->insert(['DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 1, 'LocationName' => '101', 'DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterSetting')->insert(['id' => 1, 'EntryEarlyMinutes' => 15, 'EntryLateMinutes' => 15, 'ExitEarlyMinutes' => 10, 'ExitLateMinutes' => 15]);
    }

    private function oldAssignment(array $changes = []): int
    {
        return DB::table('tblRosterAssignment')->insertGetId(array_replace(['RosterSeriesID' => 'old-series', 'RosterDate' => '2026-12-21', 'RosterPersonID' => 1, 'ProxyPersonID' => 2, 'RosterLocationID' => 1, 'DeviceID' => 1, 'AssignmentType' => 'Class Duty', 'DepartmentID' => 1, 'SubjectID' => 1, 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'Status' => 'Active', 'Remarks' => 'old'], $changes));
    }

    private function import(string $lines, bool $canEdit = true): void
    {
        $csv = "Day,In Time,Out Time,Subject Code,Subject Section,Teacher Code,Room Number,Room ID\n".$lines;
        $file = UploadedFile::fake()->createWithContent('routine.csv', $csv);
        $request = Request::create('/', 'POST', ['DepartmentID' => 1, 'StartDate' => '2026-12-21', 'EndDate' => '2026-12-21'], [], ['routine_file' => $file]);
        $request->setUserResolver(fn () => new class($canEdit) {
            public function __construct(private bool $canEdit) {}
            public function hasPermission($key) { return $key !== 'routine.edit' || $this->canEdit; }
        });
        app(RoutineImportController::class)->store($request);
    }

    public function test_changed_time_updates_existing_row_and_adds_other_teacher(): void
    {
        $id = $this->oldAssignment();
        $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $id, 'RosterPersonID' => 1, 'StartTime' => '10:30', 'EndTime' => '11:30', 'ProxyPersonID' => 2, 'RosterSeriesID' => 'old-series', 'Remarks' => 'old']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 2, 'StartTime' => '10:30', 'RosterLocationID' => 1]);
    }

    public function test_reimport_does_not_create_duplicates(): void
    {
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n");
        $id = DB::table('tblRosterAssignment')->value('RosterAssignmentID');
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n");
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
        $this->assertSame($id, DB::table('tblRosterAssignment')->value('RosterAssignmentID'));
    }

    public function test_ambiguous_existing_matches_abort_the_whole_import(): void
    {
        $this->oldAssignment();
        $this->oldAssignment(['StartTime' => '12:00:00', 'EndTime' => '13:00:00']);
        try { $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T2,101,1\n"); $this->fail('Expected ambiguity'); }
        catch (ValidationException $e) { $this->assertStringContainsString('multiple existing classes', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00:00']);
    }

    public function test_updating_requires_edit_permission(): void
    {
        $this->oldAssignment();
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Routine Edit permission');
        $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\n", false);
    }

    public function test_existing_different_batch_is_not_overwritten(): void
    {
        $this->oldAssignment(['BatchID' => 55]);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n"); $this->fail('Expected conflicting audience'); }
        catch (ValidationException $e) { $this->assertStringContainsString('different department, batch, section or group', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['BatchID' => 55, 'StartTime' => '09:00:00']);
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_new_class_can_be_imported_without_edit_permission(): void
    {
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n", false);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00']);
    }

    public function test_repeated_same_class_at_different_times_in_one_file_is_rejected(): void
    {
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected duplicate file rows'); }
        catch (ValidationException $e) { $this->assertStringContainsString('repeated', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_update_cannot_collide_with_another_batch(): void
    {
        $this->oldAssignment();
        $this->oldAssignment(['BatchID' => 55, 'StartTime' => '10:30:00', 'EndTime' => '11:30:00']);
        try { $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected conflicting audience'); }
        catch (ValidationException $e) { $this->assertStringContainsString('different department, batch, section or group', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['BatchID' => null, 'StartTime' => '09:00:00']);
    }

    public function test_same_teacher_subject_and_time_in_two_rooms_is_rejected(): void
    {
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 2, 'LocationName' => '102', 'DeviceID' => 1, 'Status' => 1]);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T1,102,2\n"); $this->fail('Expected conflicting rows'); }
        catch (ValidationException $e) { $this->assertStringContainsString('repeated at the same time', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_teachers_can_share_the_same_lab_slot(): void
    {
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_theory_cannot_share_a_room_at_the_same_time(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => 'Theory']);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_third_lab_teacher_is_rejected(): void
    {
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\nMonday,09:00,10:00,CSE101,A,T3,101,1\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_conflicting_existing_room_is_rejected(): void
    {
        $this->oldAssignment();
        DB::table('tblSubject')->insert(['SubjectID' => 2, 'Code' => 'CSE102', 'SubjectSectionID' => 1, 'SubjectType' => 'Lab']);
        try { $this->import("Monday,09:30,10:30,CSE102,A,T2,101,1\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_existing_lab_teachers_can_move_together(): void
    {
        $this->oldAssignment();
        $this->oldAssignment(['RosterPersonID' => 2, 'ProxyPersonID' => null, 'RosterSeriesID' => 'other-series']);
        $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->where('StartTime', '10:30')->count());
    }

    public function test_existing_class_room_is_not_overridden_by_import(): void
    {
        $this->oldAssignment();
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 2, 'LocationName' => '102', 'DeviceID' => 1, 'Status' => 1]);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,102,2\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'RosterLocationID' => 1, 'StartTime' => '09:00:00']);
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }
}
