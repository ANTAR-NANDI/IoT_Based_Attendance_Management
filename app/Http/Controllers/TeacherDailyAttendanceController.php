<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\DailyPunches;
use App\Support\ReportFilters;

class TeacherDailyAttendanceController extends Controller
{
    public function index(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate(['date' => ['nullable', 'date']]);
        $date = $request->input('date', now()->toDateString());
        $settings = DB::table('tblCampusAttendanceSetting as s')
            ->leftJoin('tblDevice as d', 's.CampusDeviceID', '=', 'd.DeviceID')
            ->select('s.*', 'd.DeviceName', 'd.IPAddress')
            ->where('s.id', 1)
            ->firstOrFail();
        $facultyTimes = DB::table('tblCampusRoleTimeSetting')->where('RoleName', 'Faculty')->where('Status', 1)->first();
        if ($facultyTimes) {
            $settings->EntryTime = $facultyTimes->EntryTime;
            $settings->EntryGraceMinutes = $facultyTimes->EntryGraceMinutes;
            $settings->LeaveTime = $facultyTimes->LeaveTime;
            $settings->LeaveGraceMinutes = $facultyTimes->LeaveGraceMinutes;
        }
        $deadline = Carbon::parse("{$date} {$settings->EntryTime}")->addMinutes($settings->EntryGraceMinutes)->endOfMinute();
        $entryTimeLabel = Carbon::parse($settings->EntryTime)->format('h:i A');

        $people = DB::table('tblRosterPerson as p')
            ->leftJoin('tblDepartment as d', 'p.DepartmentID', '=', 'd.DepartmentID')
            ->leftJoin('tblDesignation as des', 'p.DesignationID', '=', 'des.DesignationID')
            ->where('p.Status', 1)
            ->where('p.CampusRole', 'Faculty')
            ->when(!empty($filters['filter_department']), fn ($q) => $q->where('p.DepartmentID', $filters['filter_department']))
            ->when(!empty($filters['filter_teacher']), fn ($q) => $q->where('p.RosterPersonID', $filters['filter_teacher']))
            ->select('p.RosterPersonID', 'p.PersonName', 'p.EmployeeCode', 'p.ShortName', 'p.ZKUserID', 'd.DepartmentName', 'des.DesignationName')
            ->orderBy('p.PersonName')
            ->get();
        // Daily faculty attendance is based on the first and last biometric
        // punch from any registered device, not only the campus-gate device.
        $punchesByZktId = DB::table('tblAttendanceLog')
            ->whereDate('PunchTime', $date)
            ->orderBy('PunchTime')
            ->get(['EmployeeID', 'PunchTime'])
            ->groupBy(fn ($punch) => (string) $punch->EmployeeID);
        $previousDate = Carbon::parse($date)->subDay()->toDateString();
        $previousPunches = DailyPunches::lastOnDate($people, $previousDate);
        $corrections = DB::table('tblTeacherAttendanceCorrection as c')
            ->join('users as u', 'c.CorrectedByUserID', '=', 'u.id')
            ->where('c.AttendanceDate', $date)
            ->orderByDesc('c.TeacherAttendanceCorrectionID')
            ->get(['c.*', 'u.name as CorrectedByName'])
            ->unique('RosterPersonID')
            ->keyBy('RosterPersonID');
        $isFutureWindow = $date === now()->toDateString() && now()->lessThanOrEqualTo($deadline);

        $rows = $people->map(function ($person) use ($punchesByZktId, $corrections, $deadline, $isFutureWindow, $previousPunches, $previousDate) {
            $punches = $person->ZKUserID ? ($punchesByZktId->get((string) $person->ZKUserID) ?? collect()) : collect();
            $firstPunch = $punches->first();
            $lastPunch = $punches->count() > 1 ? $punches->last() : null;
            $firstTime = $firstPunch ? Carbon::parse($firstPunch->PunchTime) : null;
            $lastTime = $lastPunch ? Carbon::parse($lastPunch->PunchTime) : null;
            $correction = $corrections->get($person->RosterPersonID);
            $effectiveFirst = $correction?->CorrectedFirstIn ? Carbon::parse($correction->CorrectedFirstIn) : $firstTime;
            $effectiveLast = $correction?->CorrectedLastOut ? Carbon::parse($correction->CorrectedLastOut) : $lastTime;
            $status = !$effectiveFirst ? ($isFutureWindow ? 'Pending' : 'Absent') : ($effectiveFirst->lessThanOrEqualTo($deadline) ? 'On Time' : 'Late');

            return [
                'RosterPersonID' => $person->RosterPersonID,
                'PersonName' => $person->PersonName,
                'EmployeeCode' => $person->EmployeeCode,
                'ShortName' => $person->ShortName,
                'DepartmentName' => $person->DepartmentName,
                'DesignationName' => $person->DesignationName,
                'ZKUserID' => $person->ZKUserID,
                'OriginalFirstIn' => $firstTime?->format('h:i A'),
                'OriginalLastOut' => $lastTime?->format('h:i A'),
                'PreviousLastPunch' => $previousPunches->get(DailyPunches::biometricKey($person->ZKUserID))?->LastPunch,
                'PreviousPunchDate' => $previousDate,
                'FirstIn' => $effectiveFirst?->format('h:i A'),
                'LastOut' => $effectiveLast?->format('h:i A'),
                'FirstInValue' => $effectiveFirst?->format('H:i'),
                'LastOutValue' => $effectiveLast?->format('H:i'),
                'PunchCount' => $punches->count(),
                'LateMinutes' => $effectiveFirst && $effectiveFirst->greaterThan($deadline) ? $deadline->diffInMinutes($effectiveFirst) : null,
                'WorkingMinutes' => $effectiveFirst && $effectiveLast ? $effectiveFirst->diffInMinutes($effectiveLast) : null,
                'Status' => $status,
                'AttendanceStatus' => !$effectiveFirst
                    ? 'Absent'
                    : ($effectiveFirst->lessThanOrEqualTo($deadline) ? 'Present' : 'Late'),
                'Correction' => $correction,
            ];
        });

        $summary = [
            'OnTime' => $rows->where('Status', 'On Time')->count(),
            'Late' => $rows->where('Status', 'Late')->count(),
            'Absent' => $rows->where('Status', 'Absent')->count(),
            'Pending' => $rows->where('Status', 'Pending')->count(),
            'NoPunchOut' => $rows->filter(fn ($row) => $row['FirstIn'] && !$row['LastOut'])->count(),
        ];

        return view('reports.teacher-daily-attendance', compact('date', 'settings', 'deadline', 'entryTimeLabel', 'rows', 'summary'));
    }

    public function storeCorrection(Request $request, int $personId)
    {
        $data = $request->validate([
            'AttendanceDate' => ['required', 'date'],
            'CorrectedFirstIn' => ['nullable', 'date_format:H:i'],
            'CorrectedLastOut' => ['nullable', 'date_format:H:i'],
            'Reason' => ['required', 'string', 'max:500'],
        ]);
        if (!$data['CorrectedFirstIn'] && !$data['CorrectedLastOut']) return back()->withErrors(['CorrectedFirstIn' => 'Enter a corrected first-in or last-out time.']);
        $person = DB::table('tblRosterPerson')->where('RosterPersonID', $personId)->where('CampusRole', 'Faculty')->firstOrFail();
        $punches = $person->ZKUserID
            ? DB::table('tblAttendanceLog')->whereDate('PunchTime', $data['AttendanceDate'])->where('EmployeeID', $person->ZKUserID)->orderBy('PunchTime')->get(['PunchTime'])
            : collect();
        $originalFirst = $punches->first() ? Carbon::parse($punches->first()->PunchTime)->format('H:i:s') : null;
        $originalLast = $punches->count() > 1 ? Carbon::parse($punches->last()->PunchTime)->format('H:i:s') : null;
        $correctionId = DB::table('tblTeacherAttendanceCorrection')->insertGetId([
            'RosterPersonID' => $personId, 'AttendanceDate' => $data['AttendanceDate'],
            'OriginalFirstIn' => $originalFirst, 'OriginalLastOut' => $originalLast,
            'CorrectedFirstIn' => $data['CorrectedFirstIn'], 'CorrectedLastOut' => $data['CorrectedLastOut'],
            'Reason' => $data['Reason'], 'CorrectedByUserID' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $request->attributes->set('activity_record_id', $correctionId);
        return back()->with('success', 'Teacher attendance correction saved. The original device punches remain in the audit record.');
    }

    public function exportPdf(Request $request)
    {
        $data = $this->index($request)->getData();

        return Pdf::loadView('reports.teacher-daily-attendance-pdf', $data)
            ->setPaper('a4', 'landscape')
            ->stream("teacher-attendance-{$data['date']}.pdf");
    }
}
