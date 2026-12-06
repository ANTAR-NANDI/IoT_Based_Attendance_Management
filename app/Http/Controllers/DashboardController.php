<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;

class DashboardController extends RosterReportController
{
    public function index(Request $request)
    {
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'status_from_date' => ['nullable', 'date'],
            'status_to_date' => ['nullable', 'date', 'after_or_equal:status_from_date'],
        ]);
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', $fromDate);
        $statusFromDate = $request->input('status_from_date', $fromDate);
        $statusToDate = $request->input('status_to_date', $statusFromDate);
        $totalRosterPeople = DB::table('tblRosterPerson')->where('Status', 1)->where('CampusRole', '!=', 'Student')->count();
        $totalDevices = DB::table('tblDevice')->where('Status', 1)->count();
        $totalRosterShifts = DB::table('tblRosterShift')->where('Status', 1)->count();
        $todayAssignments = DB::table('tblRosterAssignment')
            ->whereBetween('RosterDate', [$fromDate, $toDate])
            ->where('Status', 'Active')
            ->count();
        $reportLocations = DB::table('tblRosterLocation')->where('Status', 1)->orderBy('LocationName')->get();
        $reportPeople = DB::table('tblRosterPerson')->where('Status', 1)->where('CampusRole', '!=', 'Student')->orderBy('PersonName')->get();
        $attendanceRows = $this->attendanceRows($fromDate, $toDate);
        // Use the same rule as the Teacher Attendance Report: a punch from
        // any machine makes an active faculty member present, even if late.
        $statusCounts = $this->dailyFacultyStatusCounts($statusFromDate, $statusToDate);
        $teacherAccuracy = $attendanceRows->groupBy('PersonName')->map(function ($rows) {
            $rows = $rows->reject(fn ($row) => $row['Status'] === 'Holiday');
            $accurate = $rows->filter(fn ($row) => $row['Status'] === 'Present' && $row['LateMinutes'] === null && $row['EarlyOutMinutes'] === null)->count();
            return round($rows->isNotEmpty() ? ($accurate / $rows->count()) * 100 : 0, 1);
        })->sortDesc();
        $todayDate = now()->toDateString();
        $todayRows = ($fromDate === $todayDate && $toDate === $todayDate)
            ? $attendanceRows
            : $this->attendanceRows($todayDate, $todayDate);
        $todayTeacherCounts = ['Scheduled' => 0, 'Present' => 0, 'Absent' => 0, 'Proxy' => 0, 'Pending' => 0];
        foreach ($todayRows->reject(fn ($row) => $row['Status'] === 'Holiday')->groupBy('RosterPersonID') as $teacherRows) {
            $todayTeacherCounts['Scheduled']++;
            $hasPendingDuty = $teacherRows->whereIn('Status', ['Upcoming', 'Running'])->isNotEmpty();
            $hasProxy = $teacherRows->where('Status', 'Proxy')->isNotEmpty();

            if ($hasProxy) {
                $todayTeacherCounts['Proxy']++;
            } elseif ($hasPendingDuty) {
                $todayTeacherCounts['Pending']++;
            } else {
                $todayTeacherCounts['Absent']++;
            }
        }

        // Keep the dashboard total aligned with the Teacher Attendance Report:
        // any biometric punch from any machine makes an active faculty member
        // present, even if the punch is late or is not for a scheduled class.
        $todayTeacherCounts['Present'] = $this->dailyFacultyPresentCount($todayDate);

        // A class is "not taken" only after its check-in grace period has
        // expired and neither the assigned faculty member nor a planned proxy
        // has a valid attendance entry. Upcoming and running classes stay out
        // of this operational exception list.
        $classesToday = $todayRows->whereIn('AssignmentType', ['Class Duty', 'Makeup Class', 'Rescheduled Class'])->unique('RosterAssignmentID');
        $classesNotTakenToday = $classesToday
            ->whereIn('Status', ['Absent', 'Late - Absent'])
            ->values();
        $classesTakenToday = $classesToday->whereIn('Status', ['Present', 'No Punch-out', 'Proxy'])->values();
        $employees = $this->todayEmployeeRows($todayDate);
        $employeeCounts = ['total' => $employees->count(), 'present' => $employees->whereIn('Status', ['Present', 'Confirmed Present'])->count(), 'absent' => $employees->whereIn('Status', ['Absent', 'Absent (Not Approved)', 'Late - Absent'])->count(), 'pending' => $employees->where('Status', 'Pending')->count()];
        return view('dashboard', compact('totalRosterPeople', 'totalDevices', 'totalRosterShifts', 'todayAssignments', 'reportLocations', 'reportPeople', 'fromDate', 'toDate', 'statusFromDate', 'statusToDate', 'statusCounts', 'teacherAccuracy', 'todayDate', 'todayTeacherCounts', 'classesNotTakenToday', 'classesTakenToday', 'employeeCounts'));
    }

    private function todayEmployeeRows(string $date)
    {
        $report = app(CampusAttendanceController::class)->report(Request::create('/', 'GET', ['date' => $date]));
        return $report->getData()['rows']->filter(fn ($row) => in_array($row['RoleName'], ['Faculty', 'Staff'], true))->values();
    }

    private function dailyFacultyPresentCount(string $date): int
    {
        $faculty = DB::table('tblRosterPerson')
            ->where('Status', 1)
            ->where('CampusRole', 'Faculty')
            ->get(['RosterPersonID', 'ZKUserID']);

        $punchedZkIds = DB::table('tblAttendanceLog')
            ->whereDate('PunchTime', $date)
            ->whereNotNull('EmployeeID')
            ->pluck('EmployeeID')
            ->map(fn ($employeeId) => (string) $employeeId)
            ->flip();

        // A saved first-in correction is treated exactly as it is in the
        // Teacher Attendance Report when no original device punch is present.
        $correctedFacultyIds = DB::table('tblTeacherAttendanceCorrection')
            ->where('AttendanceDate', $date)
            ->whereNotNull('CorrectedFirstIn')
            ->pluck('RosterPersonID')
            ->flip();

        return $faculty->filter(function ($person) use ($punchedZkIds, $correctedFacultyIds) {
            return ($person->ZKUserID && $punchedZkIds->has((string) $person->ZKUserID))
                || $correctedFacultyIds->has($person->RosterPersonID);
        })->count();
    }

    /** Count active-faculty attendance by day, instead of by roster assignment. */
    private function dailyFacultyStatusCounts(string $fromDate, string $toDate): array
    {
        return $this->dailyFacultyStatusData($fromDate, $toDate)['counts'];
    }

    private function dailyFacultyStatusData(string $fromDate, string $toDate, bool $includeRows = false): array
    {
        $faculty = DB::table('tblRosterPerson')
            ->where('Status', 1)
            ->where('CampusRole', 'Faculty')
            ->get(['RosterPersonID', 'PersonName', 'EmployeeCode', 'ZKUserID']);

        $punches = DB::table('tblAttendanceLog')
            ->whereBetween('PunchTime', [
                Carbon::parse($fromDate)->startOfDay(),
                Carbon::parse($toDate)->endOfDay(),
            ])
            ->whereNotNull('EmployeeID')
            ->get(['EmployeeID', 'PunchTime'])
            ->groupBy(fn ($punch) => Carbon::parse($punch->PunchTime)->toDateString().'|'.(string) $punch->EmployeeID);

        $corrections = DB::table('tblTeacherAttendanceCorrection')
            ->whereBetween('AttendanceDate', [$fromDate, $toDate])
            ->whereNotNull('CorrectedFirstIn')
            ->orderByDesc('TeacherAttendanceCorrectionID')
            ->get(['RosterPersonID', 'AttendanceDate'])
            ->unique(fn ($correction) => $correction->AttendanceDate.'|'.$correction->RosterPersonID)
            ->keyBy(fn ($correction) => $correction->AttendanceDate.'|'.$correction->RosterPersonID);

        $present = 0;
        $absent = 0;
        $rows = [];
        $lastDate = Carbon::parse($toDate)->startOfDay();

        for ($date = Carbon::parse($fromDate)->startOfDay(); $date->lte($lastDate); $date->addDay()) {
            $dateKey = $date->toDateString();

            foreach ($faculty as $person) {
                $hasPunch = $person->ZKUserID
                    && $punches->has($dateKey.'|'.(string) $person->ZKUserID);
                $hasCorrection = $corrections->has($dateKey.'|'.$person->RosterPersonID);

                if ($hasPunch || $hasCorrection) {
                    $present++;
                } else {
                    $absent++;
                }
                if ($includeRows) $rows[] = ['date' => $dateKey, 'person' => $person, 'status' => $hasPunch || $hasCorrection ? 'Present' : 'Absent'];
            }
        }

        return ['counts' => ['Present' => $present, 'Absent' => $absent], 'rows' => $rows];
    }

    public function details(Request $request, string $category)
    {
        abort_unless(in_array($category, ['present', 'absent', 'today-present', 'scheduled', 'proxy', 'employees', 'employees-present', 'employees-absent', 'students-unavailable'], true), 404);
        if ($category === 'students-unavailable') return view('dashboard-students-unavailable');
        if (in_array($category, ['employees', 'employees-present', 'employees-absent'], true)) {
            $fromDate = $toDate = now()->toDateString();
            $rows = $this->todayEmployeeRows($fromDate);
            if ($category === 'employees-present') $rows = $rows->whereIn('Status', ['Present', 'Confirmed Present']);
            if ($category === 'employees-absent') $rows = $rows->whereIn('Status', ['Absent', 'Absent (Not Approved)', 'Late - Absent']);
            $rows = $rows->map(fn ($row) => ['date' => $fromDate, 'name' => $row['PersonName'], 'code' => $row['EmployeeCode'], 'zk' => $row['ZKUserID'], 'detail' => $row['Status']])->values();
            $title = ['employees' => 'Employees', 'employees-present' => 'Employees Present Today', 'employees-absent' => 'Employees Absent Today'][$category];
            return view('dashboard-details', compact('title', 'rows', 'fromDate', 'toDate'));
        }
        $request->validate(['from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date', 'after_or_equal:from_date']]);
        $fromDate = $category === 'today-present' || in_array($category, ['scheduled', 'proxy'], true) ? now()->toDateString() : ($request->input('from_date') ?: now()->toDateString());
        $toDate = $category === 'today-present' || in_array($category, ['scheduled', 'proxy'], true) ? $fromDate : ($request->input('to_date') ?: $fromDate);
        if (in_array($category, ['present', 'absent', 'today-present'], true)) {
            $status = $category === 'absent' ? 'Absent' : 'Present';
            $rows = collect($this->dailyFacultyStatusData($fromDate, $toDate, true)['rows'])->where('status', $status)->values()->map(fn ($row) => ['date' => $row['date'], 'name' => $row['person']->PersonName, 'code' => $row['person']->EmployeeCode, 'zk' => $row['person']->ZKUserID, 'detail' => $row['status']]);
            $title = $category === 'today-present' ? 'Present Today' : 'Faculty '.$status;
        } else {
            $groups = $this->attendanceRows($fromDate, $toDate)->reject(fn ($row) => $row['Status'] === 'Holiday')->groupBy('RosterPersonID');
            if ($category === 'proxy') $groups = $groups->filter(fn ($group) => $group->where('Status', 'Proxy')->isNotEmpty());
            $rows = $groups->map(fn ($group) => ['date' => $fromDate, 'name' => $group->first()['PersonName'], 'code' => null, 'zk' => null, 'detail' => $category === 'proxy' ? 'Proxy coverage' : $group->count().' scheduled duty/duties'])->values();
            $title = $category === 'proxy' ? 'Proxy Coverage Today' : 'Scheduled Faculty Today';
        }
        return view('dashboard-details', compact('title', 'rows', 'fromDate', 'toDate'));
    }

    public function searchId(Request $request)
    {
        $data = $request->validate(['id_type' => ['required', 'in:employee,biometric,roster'], 'id_value' => ['required', 'string', 'max:50']]);
        $value = trim($data['id_value']);
        $column = ['employee' => 'p.EmployeeCode', 'biometric' => 'p.ZKUserID', 'roster' => 'p.RosterPersonID'][$data['id_type']];
        $query = DB::table('tblRosterPerson as p')->leftJoin('tblDepartment as d', 'd.DepartmentID', '=', 'p.DepartmentID')->leftJoin('tblDesignation as des', 'des.DesignationID', '=', 'p.DesignationID')->select('p.*', 'd.DepartmentName as department', 'des.DesignationName as designation');
        if ($data['id_type'] === 'roster' && !ctype_digit($value)) $person = null;
        else $person = $query->where($column, $value)->first();
        return view('dashboard-id-search', compact('person', 'value', 'data'));
    }
}
