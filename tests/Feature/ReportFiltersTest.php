<?php

namespace Tests\Feature;

use App\Support\ReportFilters;
use App\Http\Controllers\RosterReportController;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReportFiltersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach (['CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY)', 'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY)', 'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, EmployeeCode TEXT, RoleName TEXT, CampusRole TEXT, Status INTEGER)', 'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY)', 'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY, DepartmentID INTEGER, SubjectID INTEGER, RosterPersonID INTEGER, RosterLocationID INTEGER)'] as $sql) DB::statement($sql);
        foreach (['tblDepartment' => 'DepartmentID', 'tblSubject' => 'SubjectID', 'tblRosterPerson' => 'RosterPersonID', 'tblRosterLocation' => 'RosterLocationID'] as $table => $key) DB::table($table)->insert([[$key => 1], [$key => 2]]);
        DB::table('tblRosterPerson')->update(['PersonName'=>'Teacher', 'EmployeeCode'=>'1', 'RoleName'=>'Faculty', 'CampusRole'=>'Faculty', 'Status'=>1]);
        DB::table('tblRosterAssignment')->insert([
            ['RosterAssignmentID'=>1, 'DepartmentID'=>1, 'SubjectID'=>1, 'RosterPersonID'=>1, 'RosterLocationID'=>1],
            ['RosterAssignmentID'=>2, 'DepartmentID'=>1, 'SubjectID'=>2, 'RosterPersonID'=>1, 'RosterLocationID'=>1],
            ['RosterAssignmentID'=>3, 'DepartmentID'=>1, 'SubjectID'=>1, 'RosterPersonID'=>2, 'RosterLocationID'=>1],
            ['RosterAssignmentID'=>4, 'DepartmentID'=>1, 'SubjectID'=>1, 'RosterPersonID'=>1, 'RosterLocationID'=>2],
            ['RosterAssignmentID'=>5, 'DepartmentID'=>2, 'SubjectID'=>1, 'RosterPersonID'=>1, 'RosterLocationID'=>1],
        ]);
    }

    public function test_filters_apply_together_and_reject_invalid_ids(): void
    {
        $request = Request::create('/', 'GET', ['filter_department'=>1, 'filter_subject'=>1, 'filter_teacher'=>1, 'filter_room'=>1]);
        $filters = ReportFilters::validate($request);
        $query = DB::table('tblRosterAssignment as ra');
        ReportFilters::apply($query, $filters);
        $this->assertSame([1], $query->pluck('RosterAssignmentID')->all());
        $this->expectException(ValidationException::class);
        ReportFilters::validate(Request::create('/', 'GET', ['filter_room'=>999]));
    }

    public function test_roster_page_and_pdf_use_the_same_combined_filters(): void
    {
        $controller = new class extends RosterReportController {
            public array $matched = [];
            public function attendanceRows(string $fromDate, string $toDate, ?callable $filter = null, array $reportFilters = [])
            {
                $query = DB::table('tblRosterAssignment as ra')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 'ra.RosterPersonID');
                if ($filter) $filter($query);
                ReportFilters::apply($query, $reportFilters);
                $this->matched = $query->pluck('RosterAssignmentID')->all();
                return collect();
            }
        };
        $params = ['from_date'=>'2026-12-30', 'to_date'=>'2026-12-30', 'RosterPersonIDs'=>[1], 'filter_department'=>1, 'filter_subject'=>1, 'filter_room'=>1];
        $controller->index(Request::create('/', 'GET', $params));
        $this->assertSame([1], $controller->matched);
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->andReturn(response('pdf'));
        Pdf::shouldReceive('loadView')->once()->andReturn($pdf);
        $controller->exportPdf(Request::create('/', 'GET', $params));
        $this->assertSame([1], $controller->matched);
    }

    public function test_roster_page_and_pdf_allow_no_employee_and_exclude_students(): void
    {
        DB::table('tblRosterPerson')->insert(['RosterPersonID'=>3, 'PersonName'=>'Student', 'CampusRole'=>'Student', 'Status'=>1]);
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>6, 'DepartmentID'=>1, 'SubjectID'=>1, 'RosterPersonID'=>3, 'RosterLocationID'=>1]);
        $controller = new class extends RosterReportController {
            public array $matched = [];
            public function attendanceRows(string $fromDate, string $toDate, ?callable $filter = null, array $reportFilters = [])
            {
                $query = DB::table('tblRosterAssignment as ra')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 'ra.RosterPersonID');
                if ($filter) $filter($query);
                ReportFilters::apply($query, $reportFilters);
                $this->matched = $query->pluck('ra.RosterAssignmentID')->all();
                return collect();
            }
        };
        $params = ['from_date'=>'2026-12-30', 'to_date'=>'2026-12-30', 'filter_department'=>1, 'filter_subject'=>1, 'filter_room'=>1];
        $controller->index(Request::create('/', 'GET', $params));
        $this->assertSame([1, 3], $controller->matched);
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->andReturn(response('pdf'));
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) {
            $this->assertTrue($data['selectedPeople']->isEmpty());
            return true;
        })->andReturn($pdf);
        $controller->exportPdf(Request::create('/', 'GET', $params));
        $this->assertSame([1, 3], $controller->matched);
    }
}
