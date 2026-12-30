<?php

namespace Tests\Feature;

use App\Http\Controllers\FirstLastPunchReportController;
use App\Models\User;
use App\Support\DailyPunches;
use App\Support\PermissionCatalog;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FirstLastPunchReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('tblDepartment', function (Blueprint $t) { $t->id('DepartmentID'); $t->string('DepartmentName'); });
        Schema::create('tblDesignation', function (Blueprint $t) { $t->id('DesignationID'); $t->string('DesignationName'); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName'); $t->string('EmployeeCode')->nullable(); $t->string('ZKUserID')->nullable(); $t->string('CampusRole'); $t->unsignedBigInteger('DepartmentID')->nullable(); $t->unsignedBigInteger('DesignationID')->nullable(); });
        Schema::create('tblAttendanceLog', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('EmployeeID'); $t->dateTime('PunchTime'); });
        Schema::create('tblCampusRoleTimeSetting', function (Blueprint $t) { $t->id(); $t->string('RoleName'); $t->time('EntryTime'); $t->integer('EntryGraceMinutes'); $t->boolean('Status'); });
        Schema::create('tblCampusAttendanceSetting', function (Blueprint $t) { $t->id(); $t->time('EntryTime'); $t->integer('EntryGraceMinutes'); });
        Schema::create('tblCampusAttendanceApproval', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->date('AttendanceDate'); $t->boolean('IsApproved'); });
        DB::table('tblDepartment')->insert(['DepartmentID' => 1, 'DepartmentName' => 'CSE']);
        DB::table('tblDesignation')->insert(['DesignationID' => 1, 'DesignationName' => 'Lecturer']);
        DB::table('tblCampusAttendanceSetting')->insert(['id' => 1, 'EntryTime' => '09:00', 'EntryGraceMinutes' => 10]);
        DB::table('tblCampusRoleTimeSetting')->insert([['RoleName' => 'Faculty', 'EntryTime' => '09:00', 'EntryGraceMinutes' => 10, 'Status' => 1], ['RoleName' => 'Staff', 'EntryTime' => '09:00', 'EntryGraceMinutes' => 10, 'Status' => 1]]);
        DB::table('tblRosterPerson')->insert([
            ['RosterPersonID' => 1, 'PersonName' => 'Faculty One', 'EmployeeCode' => 'F-1', 'ZKUserID' => '00123', 'CampusRole' => 'Faculty', 'DepartmentID' => 1, 'DesignationID' => 1],
            ['RosterPersonID' => 2, 'PersonName' => 'Staff Two', 'EmployeeCode' => 'E-2', 'ZKUserID' => '456', 'CampusRole' => 'Staff', 'DepartmentID' => 1, 'DesignationID' => 1],
            ['RosterPersonID' => 3, 'PersonName' => 'Student', 'EmployeeCode' => 'S-3', 'ZKUserID' => '789', 'CampusRole' => 'Student', 'DepartmentID' => 1, 'DesignationID' => 1],
            ['RosterPersonID' => 4, 'PersonName' => 'Ambiguous One', 'EmployeeCode' => 'A-4', 'ZKUserID' => '099', 'CampusRole' => 'Faculty', 'DepartmentID' => 1, 'DesignationID' => 1],
            ['RosterPersonID' => 5, 'PersonName' => 'Ambiguous Two', 'EmployeeCode' => 'A-5', 'ZKUserID' => '99', 'CampusRole' => 'Staff', 'DepartmentID' => 1, 'DesignationID' => 1],
        ]);
        DB::table('tblAttendanceLog')->insert([
            ['EmployeeID' => 123, 'PunchTime' => '2026-11-25 17:00:00'],
            ['EmployeeID' => 123, 'PunchTime' => '2026-11-26 09:05:00'],
            ['EmployeeID' => 123, 'PunchTime' => '2026-11-26 09:05:00'],
            ['EmployeeID' => 123, 'PunchTime' => '2026-11-27 00:05:00'],
            ['EmployeeID' => 456, 'PunchTime' => '2026-11-26 09:20:00'],
            ['EmployeeID' => 456, 'PunchTime' => '2026-11-26 17:00:00'],
            ['EmployeeID' => 789, 'PunchTime' => '2026-11-26 08:00:00'],
            ['EmployeeID' => 99, 'PunchTime' => '2026-11-26 08:00:00'],
        ]);
        DB::table('tblCampusAttendanceApproval')->insert(['RosterPersonID' => 2, 'AttendanceDate' => '2026-11-26', 'IsApproved' => 1]);
    }

    private function report(array $filters)
    {
        return app(FirstLastPunchReportController::class)->index(Request::create('/', 'GET', $filters))->getData()['rows'];
    }

    public function test_report_excludes_students_and_ambiguous_ids_and_keeps_calendar_days_separate(): void
    {
        $rows = $this->report(['from_date' => '2026-11-26', 'to_date' => '2026-11-26']);
        $this->assertCount(2, $rows);
        $faculty = $rows->firstWhere('name', 'Faculty One');
        $this->assertSame('09:05:00 AM', $faculty['first']);
        $this->assertSame('09:05:00 AM', $faculty['last']);
        $this->assertNull($faculty['elapsed']);
        $this->assertSame('Present', $faculty['status']);
        $staff = $rows->firstWhere('name', 'Staff Two');
        $this->assertSame('05:00:00 PM', $staff['last']);
        $this->assertSame(460, $staff['elapsed']);
        $this->assertSame('Confirmed Present', $staff['status']);
        $this->assertSame(['Staff Two'], $this->report(['from_date' => '2026-11-26', 'to_date' => '2026-11-26', 'type' => 'Staff', 'search' => 'E-2'])->pluck('name')->all());
        $this->assertSame(['Faculty One'], $this->report(['from_date' => '2026-11-26', 'to_date' => '2026-11-26', 'filter_teacher' => 1])->pluck('name')->all());
        $this->assertCount(0, $this->report(['from_date' => '2026-11-26', 'to_date' => '2026-11-26', 'search' => 'Student']));
    }

    public function test_previous_day_uses_latest_even_for_a_single_punch_and_numeric_id_mapping(): void
    {
        $people = DB::table('tblRosterPerson')->whereIn('RosterPersonID', [1, 2, 4])->get();
        $previous = DailyPunches::lastOnDate($people, '2026-11-25');
        $this->assertSame('2026-11-25 17:00:00', $previous->get('123')->LastPunch);
        $this->assertNull($previous->get('456'));
        $this->assertNull($previous->get('99'));
    }

    public function test_csv_uses_the_same_filters_as_the_report(): void
    {
        $response = app(FirstLastPunchReportController::class)->export(Request::create('/', 'GET', ['from_date' => '2026-11-26', 'to_date' => '2026-11-26', 'type' => 'Staff']));
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        $this->assertStringContainsString('Staff Two', $csv);
        $this->assertStringContainsString('05:00:00 PM', $csv);
        $this->assertStringNotContainsString('Faculty One', $csv);
        $this->assertStringNotContainsString('Student', $csv);
    }

    public function test_pdf_uses_the_same_filters_and_includes_all_matching_pages(): void
    {
        for ($i = 10; $i < 61; $i++) {
            DB::table('tblRosterPerson')->insert(['RosterPersonID' => $i, 'PersonName' => 'Staff '.$i, 'EmployeeCode' => 'E-'.$i, 'ZKUserID' => (string) (1000 + $i), 'CampusRole' => 'Staff', 'DepartmentID' => 1, 'DesignationID' => 1]);
            DB::table('tblAttendanceLog')->insert(['EmployeeID' => 1000 + $i, 'PunchTime' => '2026-11-26 09:00:00']);
        }
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->with('first-last-punch-2026-11-26-to-2026-11-26.pdf')->andReturn(response('pdf'));
        Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) {
            $this->assertSame('reports.first-last-punch-pdf', $view);
            $this->assertCount(52, $data['rows']);
            $this->assertSame(['Employee'], $data['rows']->pluck('type')->unique()->values()->all());
            $this->assertSame('05:00:00 PM', $data['rows']->firstWhere('name', 'Staff Two')['last']);
            return true;
        })->andReturn($pdf);

        $response = app(FirstLastPunchReportController::class)->exportPdf(Request::create('/', 'GET', ['from_date' => '2026-11-26', 'to_date' => '2026-11-26', 'type' => 'Staff']));
        $this->assertSame('pdf', $response->getContent());
    }

    public function test_pdf_route_requires_report_download_permission(): void
    {
        $this->assertSame('report.download', PermissionCatalog::forRoute('reports.first-last-punch.pdf'));
        $user = new User(['name' => 'Restricted', 'role' => 'employee']);
        $user->permission_overrides = '{"attendance.view":true,"report.download":false}';
        $this->actingAs($user)->get(route('reports.first-last-punch.pdf'))->assertForbidden();
    }
}
