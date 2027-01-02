<?php

namespace Tests\Unit;

use App\Http\Controllers\RosterReportController;
use Carbon\Carbon;
use Tests\TestCase;

class ClassMonitoringAttendanceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_class_status_respects_grace_proxy_and_holidays(): void
    {
        $controller = new class extends RosterReportController {
            public function statusAt($assignment, $logs, $grace, $holiday = null): array
            {
                return $this->evaluate($assignment, $logs, $grace, $holiday);
            }
        };
        $assignment = (object) [
            'RosterAssignmentID' => 1, 'MakeupOfRosterAssignmentID' => null, 'RosterDate' => '2026-11-26',
            'RosterPersonID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1,
            'SubjectID' => 1, 'SubjectSectionID' => 1, 'PersonName' => 'Teacher', 'RoleName' => 'Faculty',
            'CampusRole' => 'Faculty', 'ZKUserID' => '101', 'ProxyZKUserID' => '102', 'ProxyPersonName' => 'Proxy',
            'DeviceID' => 1, 'LocationName' => 'Room', 'DeviceName' => 'Device', 'AcademicDepartmentName' => 'Dept',
            'BatchName' => 'Batch', 'AcademicSession' => '', 'AcademicSemester' => '', 'SubjectCode' => 'C1',
            'SubjectName' => 'Course', 'SubjectSection' => 'A', 'AcademicSectionName' => 'A', 'SubjectGroupName' => null,
            'AssignmentType' => 'Class Duty', 'Remarks' => 'Level 1 | Term 1 | Section B', 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'CrossesMidnight' => false,
        ];
        $grace = (object) ['EntryEarlyMinutes' => 15, 'TeacherGraceMinutes' => 10, 'ExitEarlyMinutes' => 10, 'ExitLateMinutes' => 15];
        $empty = collect();
        Carbon::setTestNow('2026-11-26 09:05:00');
        $this->assertSame('Running', $controller->statusAt($assignment, $empty, $grace)['Status']);
        $this->assertSame('A', $controller->statusAt($assignment, $empty, $grace)['AcademicSectionName']);
        $assignment->AcademicSectionName = null;
        $this->assertSame('B', $controller->statusAt($assignment, $empty, $grace)['AcademicSectionName']);
        Carbon::setTestNow('2026-11-26 09:11:00');
        $this->assertSame('Absent', $controller->statusAt($assignment, $empty, $grace)['Status']);
        $punches = collect([1 => collect([(object) ['EmployeeID' => 102, 'PunchTime' => '2026-11-26 09:05:00']])]);
        $this->assertSame('Proxy', $controller->statusAt($assignment, $punches, $grace)['Status']);
        $this->assertSame('Holiday', $controller->statusAt($assignment, $punches, $grace, 'Holiday')['Status']);
        $entryOnly = collect([1 => collect([(object) ['EmployeeID' => 101, 'PunchTime' => '2026-11-26 09:05:00']])]);
        $result = $controller->statusAt($assignment, $entryOnly, $grace);
        $this->assertSame('Present', $result['Status']);
        $this->assertSame('09:05 AM', $result['CheckIn']);
        $this->assertNull($result['CheckOut']);
        $this->assertNull($result['ShortMinutes']);
        $this->assertEquals(5, $result['LateByMinutes']);
        $this->assertNull($result['EarlyByMinutes']);
        $both = collect([1 => collect([(object) ['EmployeeID' => 101, 'PunchTime' => '2026-11-26 09:05:00'], (object) ['EmployeeID' => 101, 'PunchTime' => '2026-11-26 10:00:00']])]);
        $this->assertSame('10:00 AM', $controller->statusAt($assignment, $both, $grace)['CheckOut']);
        $early = collect([1 => collect([(object) ['EmployeeID' => 101, 'PunchTime' => '2026-11-26 08:59:00'], (object) ['EmployeeID' => 101, 'PunchTime' => '2026-11-26 09:45:30']])]);
        $earlyResult = $controller->statusAt($assignment, $early, $grace);
        $this->assertEquals(0, $earlyResult['LateByMinutes']);
        $this->assertEquals(14.5, $earlyResult['EarlyByMinutes']);
        $this->assertEquals(4.5, $earlyResult['EarlyOutMinutes']);
        $latePunch = collect([1 => collect([(object) ['EmployeeID' => 101, 'PunchTime' => '2026-11-26 09:11:00']])]);
        $this->assertSame('Absent', $controller->statusAt($assignment, $latePunch, $grace)['Status']);
        $assignment->AssignmentType = 'General Duty';
        $this->assertSame('No Punch-out', $controller->statusAt($assignment, $entryOnly, $grace)['Status']);
    }
}
