<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\DailyPunches;
use App\Support\ReportFilters;
use Barryvdh\DomPDF\Facade\Pdf;

class CampusAttendanceController extends Controller
{
    public function settings()
    {
        $settings = DB::table('tblCampusAttendanceSetting')->where('id', 1)->firstOrFail();
        $roleSettings = DB::table('tblCampusRoleTimeSetting')->orderBy('RoleName')->get()->keyBy('RoleName');

        return view('campus-attendance.settings', compact('settings', 'roleSettings'));
    }

    public function updateSettings(Request $request)
    {
        $values = $request->validate([
            'roles' => ['required', 'array'],
            'roles.*.EntryTime' => ['required', 'date_format:H:i'],
            'roles.*.EntryGraceMinutes' => ['required', 'integer', 'min:0', 'max:240'],
            'roles.*.LeaveTime' => ['required', 'date_format:H:i'],
            'roles.*.LeaveGraceMinutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);
        // Visitors are admitted at the configured time with no grace period.
        $values['roles']['Visitor']['EntryGraceMinutes'] = 0;
        $values['roles']['Visitor']['LeaveGraceMinutes'] = 0;

        DB::transaction(function () use ($values) {
            DB::table('tblCampusAttendanceSetting')->where('id', 1)->update(['updated_at' => now()]);
            foreach (['Staff', 'Faculty', 'Visitor', 'Student'] as $role) {
                $roleValues = $values['roles'][$role];
                DB::table('tblCampusRoleTimeSetting')->updateOrInsert(
                    ['RoleName' => $role],
                    $roleValues + ['Status' => true, 'updated_at' => now(), 'created_at' => now()]
                );
            }
        });

        return back()->with('success', 'Campus entry and leave time settings updated for every role.');
    }

    public function report(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate(['date' => ['nullable', 'date']]);
        $date = $request->input('date', now()->toDateString());
        $settings = DB::table('tblCampusAttendanceSetting as s')
            ->leftJoin('tblDevice as d', 's.CampusDeviceID', '=', 'd.DeviceID')
            ->select('s.*', 'd.DeviceName')
            ->where('s.id', 1)
            ->firstOrFail();
        $roleSettings = DB::table('tblCampusRoleTimeSetting')->where('Status', 1)->get()->keyBy('RoleName');
        $fallback = (object) ['EntryTime' => $settings->EntryTime, 'EntryGraceMinutes' => $settings->EntryGraceMinutes, 'LeaveTime' => '17:00:00', 'LeaveGraceMinutes' => 0];
        $deadline = Carbon::parse("{$date} {$fallback->EntryTime}")->addMinutes($fallback->EntryGraceMinutes)->endOfMinute();
        $people = DB::table('tblRosterPerson as p')
            ->leftJoin('tblDepartment as d', 'p.DepartmentID', '=', 'd.DepartmentID')
            ->leftJoin('tblDesignation as des', 'p.DesignationID', '=', 'des.DesignationID')
            ->where('p.Status', 1)
            ->where('p.CampusRole', '!=', 'Student')
            ->when(!empty($filters['filter_department']), fn ($q) => $q->where('p.DepartmentID', $filters['filter_department']))
            ->when(!empty($filters['filter_teacher']), fn ($q) => $q->where('p.RosterPersonID', $filters['filter_teacher']))
            ->select('p.*', 'd.DepartmentName as SelectedDepartment', 'des.DesignationName as SelectedDesignation')
            ->orderBy('p.PersonName')
            ->get();
        $logsByZktId = DB::table('tblAttendanceLog')
            ->whereDate('PunchTime', $date)
            ->orderBy('PunchTime')
            ->get()
            ->groupBy(fn ($log) => (string) $log->EmployeeID);
        $previousDate = Carbon::parse($date)->subDay()->toDateString();
        $previousPunches = DailyPunches::lastOnDate($people, $previousDate);
        $approvals = DB::table('tblCampusAttendanceApproval')
            ->where('AttendanceDate', $date)
            ->get()
            ->keyBy('RosterPersonID');

        $rows = $people->map(function ($person) use ($logsByZktId, $approvals, $roleSettings, $fallback, $date, $previousPunches, $previousDate) {
            $role = ucfirst(strtolower(trim((string) $person->CampusRole)));
            $roleSetting = $roleSettings->get($role, $fallback);
            $personDeadline = Carbon::parse("{$date} {$roleSetting->EntryTime}")->addMinutes($roleSetting->EntryGraceMinutes)->endOfMinute();
            $punch = $person->ZKUserID ? $logsByZktId->get((string) $person->ZKUserID)?->first() : null;
            $punchTime = $punch ? Carbon::parse($punch->PunchTime) : null;
            $approval = $approvals->get($person->RosterPersonID);
            $isFutureWindow = $date === now()->toDateString() && now()->lessThanOrEqualTo($personDeadline);
            $status = $punchTime === null
                ? ($isFutureWindow ? 'Pending' : 'Absent')
                : ($punchTime->lessThanOrEqualTo($personDeadline) ? 'Present' : 'Late - Absent');

            if ($status === 'Late - Absent' && $approval) {
                $status = $approval->IsApproved ? 'Confirmed Present' : 'Absent (Not Approved)';
            }

            return [
                'RosterPersonID' => $person->RosterPersonID,
                'PersonName' => $person->PersonName,
                'EmployeeCode' => $person->EmployeeCode,
                'ShortName' => $person->ShortName,
                'DepartmentName' => $person->SelectedDepartment,
                'DesignationName' => $person->SelectedDesignation,
                'ZKUserID' => $person->ZKUserID,
                'RoleName' => $role,
                'EntryTime' => Carbon::parse($roleSetting->EntryTime)->format('h:i A'),
                'LeaveTime' => Carbon::parse($roleSetting->LeaveTime)->format('h:i A'),
                'PunchTime' => $punchTime?->format('h:i A'),
                'PreviousLastPunch' => in_array($role, ['Faculty', 'Staff'], true) ? $previousPunches->get(DailyPunches::biometricKey($person->ZKUserID))?->LastPunch : null,
                'PreviousPunchDate' => $previousDate,
                'LateMinutes' => $punchTime && $punchTime->greaterThan($personDeadline) ? $personDeadline->diffInMinutes($punchTime) : null,
                'Status' => $status,
                'Approval' => $approval,
            ];
        });

        $summary = [
            'Present' => $rows->whereIn('Status', ['Present', 'Confirmed Present'])->count(),
            'Late' => $rows->where('Status', 'Late - Absent')->count(),
            'Absent' => $rows->whereIn('Status', ['Absent', 'Absent (Not Approved)'])->count(),
            'Pending' => $rows->where('Status', 'Pending')->count(),
        ];

        return view('campus-attendance.report', compact('date', 'settings', 'deadline', 'rows', 'summary'));
    }

    public function exportPdf(Request $request)
    {
        $data = $this->report($request)->getData();
        return Pdf::loadView('campus-attendance.report-pdf', $data)->setPaper('a4', 'landscape')->download('campus-attendance-'.$data['date'].'.pdf');
    }

    public function saveApproval(Request $request, int $personId)
    {
        $values = $request->validate([
            'AttendanceDate' => ['required', 'date'],
            'IsApproved' => ['required', 'boolean'],
            'Remarks' => ['required', 'string', 'max:500'],
        ]);
        abort_unless(DB::table('tblRosterPerson')->where('RosterPersonID', $personId)->exists(), 404);

        DB::table('tblCampusAttendanceApproval')->updateOrInsert(
            ['RosterPersonID' => $personId, 'AttendanceDate' => $values['AttendanceDate']],
            [...$values, 'ApprovedByUserID' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]
        );
        try {
            $approvalId = DB::table('tblCampusAttendanceApproval')->where('RosterPersonID', $personId)->where('AttendanceDate', $values['AttendanceDate'])->value('CampusAttendanceApprovalID');
            if ($approvalId) $request->attributes->set('activity_record_id', $approvalId);
        } catch (\Throwable) { /* The approval remains valid if audit metadata is unavailable. */ }

        return back()->with('success', 'Campus attendance confirmation saved.');
    }
}
