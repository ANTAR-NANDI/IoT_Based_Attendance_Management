<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\ReportFilters;

class RosterReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate(['from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date', 'after_or_equal:from_date'], 'RosterPersonIDs' => ['nullable', 'array'], 'RosterPersonIDs.*' => ['integer', 'exists:tblRosterPerson,RosterPersonID']]);
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', $fromDate);
        $personIds = collect($request->input('RosterPersonIDs') ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $rows = $this->attendanceRows($fromDate, $toDate, $this->peopleFilter($personIds), $filters);
        $summary = $this->summaryFor($rows);

        $people = DB::table('tblRosterPerson')->where(fn ($q) => $q->where('CampusRole', '!=', 'Student')->orWhereNull('CampusRole'))->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'EmployeeCode', 'RoleName', 'Status']);
        return view('roster.reports.index', compact('rows', 'summary', 'fromDate', 'toDate', 'people', 'personIds'));
    }

    public function exportPdf(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate(['from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date', 'after_or_equal:from_date'], 'RosterPersonIDs' => ['nullable', 'array'], 'RosterPersonIDs.*' => ['integer', 'exists:tblRosterPerson,RosterPersonID']]);
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', $fromDate);
        $personIds = collect($request->input('RosterPersonIDs') ?? [])->map(fn ($id) => (int) $id)->unique()->values();
        $rows = $this->attendanceRows($fromDate, $toDate, $this->peopleFilter($personIds), $filters);
        $summary = $this->summaryFor($rows);
        $selectedPeople = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $personIds->all())->orderBy('PersonName')->get(['PersonName', 'EmployeeCode']);
        return Pdf::loadView('roster.reports.pdf', compact('rows', 'summary', 'fromDate', 'toDate', 'selectedPeople'))
            ->setPaper('a4', 'landscape')
            ->download("roster-attendance-{$fromDate}-to-{$toDate}.pdf");
    }

    private function peopleFilter($personIds): \Closure
    {
        return function ($query) use ($personIds) {
            $query->where(fn ($q) => $q->where('p.CampusRole', '!=', 'Student')->orWhereNull('p.CampusRole'));
            if ($personIds->isNotEmpty()) $query->whereIn('ra.RosterPersonID', $personIds->all());
        };
    }

    protected function summaryFor($rows)
    {
        return $rows->reject(fn ($row) => $row['Status'] === 'Holiday')
            ->groupBy('RosterPersonID')->map(function ($items) {
            return [
                'RoleName' => $items->first()['RoleName'], 'PersonName' => $items->first()['PersonName'],
                'Scheduled' => $items->count(), 'Present' => $items->where('Status', 'Present')->count(),
                'Proxy' => $items->where('Status', 'Proxy')->count(), 'Late' => $items->whereNotNull('LateMinutes')->count(),
                'EarlyOut' => $items->whereNotNull('EarlyOutMinutes')->count(), 'NoPunchOut' => $items->filter(fn ($row) => $row['CheckIn'] !== null && $row['CheckOut'] === null)->count(),
                'Absent' => $items->whereIn('Status', ['Absent', 'Late - Absent'])->count(),
                'ScheduledMinutes' => $items->sum('ScheduledMinutes'), 'ActualMinutes' => $items->sum('ActualMinutes'), 'ShortMinutes' => $items->sum('ShortMinutes'),
            ];
            })->values();
    }

    public function attendanceRows(string $fromDate, string $toDate, ?callable $filter = null, array $reportFilters = [])
    {
        $query = DB::table('tblRosterAssignment as ra')
            ->join('tblRosterPerson as p', 'ra.RosterPersonID', '=', 'p.RosterPersonID')
            ->leftJoin('tblRosterPerson as proxy', 'ra.ProxyPersonID', '=', 'proxy.RosterPersonID')
            ->leftJoin('tblRosterLocation as l', 'ra.RosterLocationID', '=', 'l.RosterLocationID')
            ->leftJoin('tblDevice as d', 'ra.DeviceID', '=', 'd.DeviceID')
            ->leftJoin('tblDepartment as dept', 'ra.DepartmentID', '=', 'dept.DepartmentID')
            ->leftJoin('tblBatch as batch', 'ra.BatchID', '=', 'batch.BatchID')
            ->leftJoin('tblAcademicSection as academicSection', 'ra.AcademicSectionID', '=', 'academicSection.AcademicSectionID')
            ->leftJoin('tblSubjectGroup as subjectGroup', 'ra.SubjectGroupID', '=', 'subjectGroup.SubjectGroupID')
            ->leftJoin('tblSubject as subject', 'ra.SubjectID', '=', 'subject.SubjectID')
            ->leftJoin('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')
            ->select('ra.*', 'p.PersonName', 'p.RoleName', 'p.CampusRole', 'p.ZKUserID', 'proxy.PersonName as ProxyPersonName', 'proxy.ZKUserID as ProxyZKUserID', 'l.LocationName', 'd.DeviceName', 'dept.DepartmentName as AcademicDepartmentName', 'batch.BatchName', 'batch.Session as AcademicSession', 'batch.Semester as AcademicSemester', 'academicSection.AcademicSectionName', 'subjectGroup.SubjectGroupName', 'subject.Code as SubjectCode', 'subject.SubjectName', 'subject.SubjectSectionID', 'section.SubjectSectionName as SubjectSection')
            ->whereBetween('ra.RosterDate', [$fromDate, $toDate])->where('ra.Status', 'Active');
        if ($filter) $filter($query);
        ReportFilters::apply($query, $reportFilters);
        $assignments = $query->orderBy('ra.RosterDate')->orderBy('ra.StartTime')->get();

        $holidays = DB::table('tblHolidaySetup')
            ->whereBetween('holidaydate', [$fromDate, $toDate])
            ->pluck('HolidayName', 'holidaydate');
        $weeklyHolidayDays = collect(json_decode(
            DB::table('tblHolidaySetting')->where('id', 1)->value('WeeklyHolidayDays') ?? '[]',
            true
        ))->map(fn ($day) => (int) $day);

        $logs = $assignments->isEmpty() ? collect() : DB::table('tblAttendanceLog')
            ->select('DeviceID', 'EmployeeID', 'PunchTime')
            ->whereIn('DeviceID', $assignments->pluck('DeviceID')->filter()->unique())
            ->whereBetween('PunchTime', [Carbon::parse($fromDate)->subDay(), Carbon::parse($toDate)->endOfDay()->addDay()])
            ->orderBy('PunchTime')->get()->groupBy('DeviceID');

        $grace = DB::table('tblRosterSetting')->where('id', 1)->firstOrFail();
        return $assignments->map(function ($assignment) use ($logs, $grace, $holidays, $weeklyHolidayDays) {
            $holidayName = $holidays->get($assignment->RosterDate)
                ?? ($weeklyHolidayDays->contains(Carbon::parse($assignment->RosterDate)->dayOfWeek) ? 'Weekly Holiday' : null);

            // An explicitly scheduled exam remains active on a holiday and
            // is evaluated from its own time frame and biometric punches.
            if ($assignment->AssignmentType === 'Exam Duty') $holidayName = null;

            return $this->evaluate($assignment, $logs, $grace, $holidayName);
        });
    }

    protected function evaluate($a, $logs, $grace, ?string $holidayName = null): array
    {
        $start = Carbon::parse($a->RosterDate.' '.$a->StartTime);
        $end = Carbon::parse($a->RosterDate.' '.$a->EndTime);
        if ($a->CrossesMidnight || $end->lessThanOrEqualTo($start)) $end->addDay();
        $entryOpen = $start->copy()->subMinutes($grace->EntryEarlyMinutes);
        $entryClose = $start->copy()->addMinutes($this->entryGraceMinutes($grace, $a->CampusRole ?? $a->RoleName))->endOfMinute();
        $exitOpen = $end->copy()->subMinutes($grace->ExitEarlyMinutes);
        $exitClose = $end->copy()->addMinutes($grace->ExitLateMinutes)->endOfMinute();
        $deviceLogs = ($logs->get($a->DeviceID) ?? collect())->filter(fn ($log) => Carbon::parse($log->PunchTime)->betweenIncluded($entryOpen, $exitClose))->values();
        $result = ['RosterAssignmentID' => $a->RosterAssignmentID, 'MakeupOfRosterAssignmentID' => $a->MakeupOfRosterAssignmentID, 'RosterDate' => $a->RosterDate, 'RosterPersonID' => $a->RosterPersonID, 'RosterLocationID' => $a->RosterLocationID, 'DepartmentID' => $a->DepartmentID, 'BatchID' => $a->BatchID, 'SubjectID' => $a->SubjectID, 'SubjectSectionID' => $a->SubjectSectionID, 'PersonName' => $a->PersonName, 'RoleName' => $a->RoleName, 'ProxyPersonName' => $a->ProxyPersonName, 'LocationName' => $a->LocationName, 'DeviceName' => $a->DeviceName, 'AcademicDepartmentName' => $a->AcademicDepartmentName, 'BatchName' => $a->BatchName, 'AcademicSession' => $a->AcademicSession, 'AcademicSemester' => $a->AcademicSemester, 'SubjectCode' => $a->SubjectCode, 'SubjectName' => $a->SubjectName, 'SubjectSection' => $a->SubjectSection, 'AssignmentType' => $a->AssignmentType, 'Start' => $start->format('h:i A'), 'End' => $end->format('H:i A'), 'StartRaw' => $start->format('H:i:s'), 'EndRaw' => $end->format('H:i:s'), 'CheckIn' => null, 'CheckOut' => null, 'ActualPerson' => null, 'Status' => $holidayName ? 'Holiday' : (now()->lt($start) ? 'Upcoming' : (now()->lte($entryClose) ? 'Running' : 'Absent')), 'HolidayName' => $holidayName, 'ScheduledMinutes' => $holidayName ? 0 : $start->diffInMinutes($end), 'ActualMinutes' => 0, 'ShortMinutes' => $holidayName ? 0 : $start->diffInMinutes($end), 'LateMinutes' => null, 'EarlyOutMinutes' => null, 'EarlyOutSeconds' => null];
        $result['LateByMinutes'] = null;
        $result['EarlyByMinutes'] = null;
        $importedSection = collect(explode(' | ', $a->Remarks ?? ''))->first(fn ($part) => str_starts_with($part, 'Section '));
        $result['AcademicSectionName'] = $a->AcademicSectionName ?: ($importedSection ? substr($importedSection, 8) : null);
        $result['AcademicSectionID'] = $a->AcademicSectionID ?? null;
        $result['SubjectGroupID'] = $a->SubjectGroupID ?? null;
        $result['SubjectGroupName'] = $a->SubjectGroupName;
        if ($holidayName) return $result;
        foreach ([['zk' => $a->ZKUserID, 'name' => $a->PersonName, 'proxy' => false], ['zk' => $a->ProxyZKUserID, 'name' => $a->ProxyPersonName, 'proxy' => true]] as $candidate) {
            if (!$candidate['zk']) continue;
            $personLogs = $deviceLogs->filter(fn ($log) => (string) $log->EmployeeID === (string) $candidate['zk'])->values();
            $entries = $personLogs->filter(fn ($log) => Carbon::parse($log->PunchTime)->betweenIncluded($entryOpen, $entryClose));
            if ($entries->isEmpty()) continue;
            $in = Carbon::parse($entries->first()->PunchTime);
            // The first valid punch is check-in and the last later punch before
            // the close of the duty window is check-out. This deliberately
            // includes an early departure so it can be reported as Early out.
            $outs = $personLogs->filter(fn ($log) => Carbon::parse($log->PunchTime)->gt($in) && Carbon::parse($log->PunchTime)->lte($exitClose));
            $out = $outs->isNotEmpty() ? Carbon::parse($outs->last()->PunchTime) : null;
            $result['ActualPerson'] = $candidate['name']; $result['CheckIn'] = $in->format('h:i A'); $result['CheckOut'] = $out?->format('h:i A');
            $result['LateByMinutes'] = max(0, $in->getTimestamp() - $start->getTimestamp()) / 60;
            $result['EarlyByMinutes'] = $out ? max(0, $end->getTimestamp() - $out->getTimestamp()) / 60 : null;
            $result['Status'] = $candidate['proxy'] ? 'Proxy' : (($out || $a->AssignmentType === 'Class Duty') ? 'Present' : 'No Punch-out');
            $result['ActualMinutes'] = $out ? $in->diffInMinutes($out) : 0;
            $result['ShortMinutes'] = !$out && $a->AssignmentType === 'Class Duty' ? null : max(0, $result['ScheduledMinutes'] - $result['ActualMinutes']);
            // Grace time decides whether a deviation is reported. A punch that
            // falls inside the permitted entry/exit window is still Present,
            // but is not labelled Late or Early out.
            $result['LateMinutes'] = $in->gt($entryClose) ? $entryClose->diffInMinutes($in) : null;
            if ($out && $out->lt($exitOpen)) {
                $result['EarlyOutSeconds'] = $out->diffInSeconds($exitOpen);
                $result['EarlyOutMinutes'] = $result['EarlyOutSeconds'] / 60;
            }
            return $result;
        }
        return $result;
    }

    /** Returns the configured arrival grace period for the assigned person's role. */
    protected function entryGraceMinutes($grace, string $roleName): int
    {
        return match (strtolower(trim($roleName))) {
            'student' => (int) $grace->StudentGraceMinutes,
            'teacher', 'faculty' => (int) $grace->TeacherGraceMinutes,
            'staff' => (int) $grace->StaffGraceMinutes,
            'visitor' => (int) $grace->VisitorGraceMinutes,
            default => 0,
        };
    }
}
