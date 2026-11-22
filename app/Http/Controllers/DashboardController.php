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
        $totalRosterPeople = DB::table('tblRosterPerson')->where('Status', 1)->count();
        $totalDevices = DB::table('tblDevice')->where('Status', 1)->count();
        $totalRosterShifts = DB::table('tblRosterShift')->where('Status', 1)->count();
        $todayAssignments = DB::table('tblRosterAssignment')
            ->whereBetween('RosterDate', [$fromDate, $toDate])
            ->where('Status', 'Active')
            ->count();
        $reportLocations = DB::table('tblRosterLocation')->where('Status', 1)->orderBy('LocationName')->get();
        $reportPeople = DB::table('tblRosterPerson')->where('Status', 1)->orderBy('PersonName')->get();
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
        $classesNotTakenToday = $todayRows
            ->whereIn('AssignmentType', ['Class Duty', 'Makeup Class', 'Rescheduled Class', 'Exam Duty'])
            ->whereIn('Status', ['Absent', 'Late - Absent'])
            ->values();
        return view('dashboard', compact('totalRosterPeople', 'totalDevices', 'totalRosterShifts', 'todayAssignments', 'reportLocations', 'reportPeople', 'fromDate', 'toDate', 'statusFromDate', 'statusToDate', 'statusCounts', 'teacherAccuracy', 'todayDate', 'todayTeacherCounts', 'classesNotTakenToday'));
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
        $faculty = DB::table('tblRosterPerson')
            ->where('Status', 1)
            ->where('CampusRole', 'Faculty')
            ->get(['RosterPersonID', 'ZKUserID']);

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
            }
        }

        return ['Present' => $present, 'Absent' => $absent];
    }
}
