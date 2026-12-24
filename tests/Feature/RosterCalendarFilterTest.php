<?php

namespace Tests\Feature;

use App\Http\Controllers\RosterAssignmentController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RosterCalendarFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY, DepartmentName TEXT)',
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, RoleName TEXT, CampusRole TEXT, EmployeeCode TEXT, Status INTEGER)',
            'CREATE TABLE tblRosterShift (RosterShiftID INTEGER PRIMARY KEY, ShiftName TEXT)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, LocationName TEXT)',
            'CREATE TABLE tblDevice (DeviceID INTEGER PRIMARY KEY, DeviceName TEXT)',
            'CREATE TABLE tblBatch (BatchID INTEGER PRIMARY KEY, BatchName TEXT, Session TEXT, Semester TEXT)',
            'CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, Code TEXT, SubjectName TEXT, SubjectSectionID INTEGER, DepartmentID INTEGER)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY, RosterDate TEXT, StartTime TEXT, EndTime TEXT, CrossesMidnight INTEGER, RosterPersonID INTEGER, ProxyPersonID INTEGER, RosterShiftID INTEGER, RosterLocationID INTEGER, DeviceID INTEGER, DepartmentID INTEGER, BatchID INTEGER, SubjectID INTEGER, AssignmentType TEXT, Remarks TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblDepartment')->insert([['DepartmentID' => 1, 'DepartmentName' => 'CSE'], ['DepartmentID' => 2, 'DepartmentName' => 'EEE']]);
        DB::table('tblRosterPerson')->insert([['RosterPersonID' => 1, 'PersonName' => 'Teacher One', 'RoleName' => 'Faculty', 'CampusRole' => 'Faculty', 'EmployeeCode' => 'T1', 'Status' => 1], ['RosterPersonID' => 2, 'PersonName' => 'Teacher Two', 'RoleName' => 'Faculty', 'CampusRole' => 'Faculty', 'EmployeeCode' => 'T2', 'Status' => 1]]);
        DB::table('tblSubjectSection')->insert([['SubjectSectionID' => 1, 'SubjectSectionName' => 'A'], ['SubjectSectionID' => 2, 'SubjectSectionName' => 'B']]);
        DB::table('tblSubject')->insert([['SubjectID' => 1, 'Code' => 'EEE234', 'SubjectName' => 'Circuits', 'SubjectSectionID' => 1, 'DepartmentID' => 2], ['SubjectID' => 2, 'Code' => 'EEE234', 'SubjectName' => 'Circuits', 'SubjectSectionID' => 2, 'DepartmentID' => 2]]);
        foreach ([
            [1, '2026-12-20', '13:30', 1, 1, 1],
            [2, '2026-12-20', '15:14', 1, 1, 1],
            [3, '2026-12-20', '14:30', 1, 1, 1],
            [4, '2026-12-21', '08:00', 1, 1, 1],
            [5, '2026-12-20', '16:00', 1, 1, 2],
            [6, '2026-12-20', '17:00', 2, 1, 1],
            [7, '2027-01-01', '09:00', 1, 1, 1],
        ] as [$id, $date, $time, $person, $department, $subject]) {
            DB::table('tblRosterAssignment')->insert(['RosterAssignmentID' => $id, 'RosterDate' => $date, 'StartTime' => $time, 'EndTime' => '18:00', 'CrossesMidnight' => 0, 'RosterPersonID' => $person, 'DepartmentID' => $department, 'SubjectID' => $subject, 'AssignmentType' => 'Class Duty']);
        }
    }

    private function data(array $query): array
    {
        return app(RosterAssignmentController::class)->index(Request::create('/', 'GET', $query))->getData();
    }

    public function test_date_subject_and_faculty_filters_combine_and_sort_latest_first(): void
    {
        $data = $this->data(['from_date' => '2026-12-20', 'to_date' => '2026-12-21', 'subject_id' => 1, 'faculty_id' => 1, 'department_id' => 1]);
        $this->assertSame([4, 2, 3, 1], $data['assignments']->pluck('RosterAssignmentID')->all());
        $this->assertSame('2026-12-20', $data['fromDate']);
        $this->assertSame('2026-12-21', $data['toDate']);
        $this->assertCount(2, $data['subjects']);
    }

    public function test_legacy_month_still_selects_a_calendar_month(): void
    {
        $data = $this->data(['month' => '2026-12']);
        $this->assertSame('2026-12-01', $data['fromDate']);
        $this->assertSame('2026-12-31', $data['toDate']);
        $this->assertSame(6, $data['assignments']->total());
    }

    public function test_day_filter_combines_with_other_filters_and_accepts_sunday_zero(): void
    {
        $filters = ['from_date' => '2026-12-20', 'to_date' => '2026-12-21', 'subject_id' => 1, 'faculty_id' => 1];
        $this->assertSame([2, 3, 1], $this->data($filters + ['day' => '0'])['assignments']->pluck('RosterAssignmentID')->all());
        $this->assertSame([4], $this->data($filters + ['day' => '1'])['assignments']->pluck('RosterAssignmentID')->all());
        $this->assertSame([4, 2, 3, 1], $this->data($filters)['assignments']->pluck('RosterAssignmentID')->all());
        try { $this->data($filters + ['day' => '7']); $this->fail('Expected invalid day'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('day', $e->errors()); }
    }

    public function test_missing_or_reversed_range_is_rejected(): void
    {
        foreach ([['from_date' => '2026-12-20'], ['from_date' => '2026-12-21', 'to_date' => '2026-12-20']] as $query) {
            try { $this->data($query); $this->fail('Expected invalid date range'); }
            catch (ValidationException $e) { $this->assertArrayHasKey('to_date', $e->errors()); }
        }
    }

    public function test_calendar_page_displays_date_and_subject_filters(): void
    {
        $user = new User(['name' => 'Admin', 'role' => 'superadmin']);
        $user->id = 1;
        $this->actingAs($user)->get(route('roster.assignments.index', ['from_date' => '2026-12-20', 'to_date' => '2026-12-21', 'subject_id' => 1]))
            ->assertOk()->assertSee('From date')->assertSee('To date')->assertSee('calendar-day')->assertSee('All days')->assertSee('calendar-subject')->assertSee('Section A')->assertSee('Section B');
    }
}
