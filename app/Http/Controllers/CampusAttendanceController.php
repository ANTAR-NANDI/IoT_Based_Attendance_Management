<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CampusAttendanceController extends Controller
{
    public function settings()
    {
        $settings = DB::table('tblCampusAttendanceSetting')->where('id', 1)->firstOrFail();
        $devices = DB::table('tblDevice')->where('Status', 1)->orderBy('DeviceName')->get();

        return view('campus-attendance.settings', compact('settings', 'devices'));
    }

    public function updateSettings(Request $request)
    {
        $values = $request->validate([
            'EntryTime' => ['required', 'date_format:H:i'],
            'EntryGraceMinutes' => ['required', 'integer', 'min:0', 'max:240'],
            'CampusDeviceID' => ['required', 'exists:tblDevice,DeviceID'],
        ]);

        $isActiveDevice = DB::table('tblDevice')->where('DeviceID', $values['CampusDeviceID'])->where('Status', 1)->exists();
        abort_unless($isActiveDevice, 422, 'Select an active campus entrance device.');
        DB::table('tblCampusAttendanceSetting')->where('id', 1)->update($values + ['updated_at' => now()]);

        return back()->with('success', 'Campus entry attendance settings updated.');
    }

    public function report(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $date = $request->input('date', now()->toDateString());
        $settings = DB::table('tblCampusAttendanceSetting as s')
            ->leftJoin('tblDevice as d', 's.CampusDeviceID', '=', 'd.DeviceID')
            ->select('s.*', 'd.DeviceName')
            ->where('s.id', 1)
            ->firstOrFail();
        $deadline = Carbon::parse("{$date} {$settings->EntryTime}")->addMinutes($settings->EntryGraceMinutes)->endOfMinute();
        if (empty($settings->CampusDeviceID)) {
            $rows = collect();
            $summary = ['Present' => 0, 'Late' => 0, 'Absent' => 0, 'Pending' => 0];

            return view('campus-attendance.report', compact('date', 'settings', 'deadline', 'rows', 'summary'));
        }
        $people = DB::table('tblRosterPerson as p')
            ->leftJoin('tblDepartment as d', 'p.DepartmentID', '=', 'd.DepartmentID')
            ->leftJoin('tblDesignation as des', 'p.DesignationID', '=', 'des.DesignationID')
            ->where('p.Status', 1)
            ->select('p.*', 'd.DepartmentName as SelectedDepartment', 'des.DesignationName as SelectedDesignation')
            ->orderBy('p.PersonName')
            ->get();
        $logsByZktId = empty($settings->CampusDeviceID) ? collect() : DB::table('tblAttendanceLog')
            ->where('DeviceID', $settings->CampusDeviceID)
            ->whereDate('PunchTime', $date)
            ->orderBy('PunchTime')
            ->get()
            ->groupBy(fn ($log) => (string) $log->EmployeeID);
        $approvals = DB::table('tblCampusAttendanceApproval')
            ->where('AttendanceDate', $date)
            ->get()
            ->keyBy('RosterPersonID');

        $rows = $people->map(function ($person) use ($logsByZktId, $approvals, $deadline, $date) {
            $punch = $person->ZKUserID ? $logsByZktId->get((string) $person->ZKUserID)?->first() : null;
            $punchTime = $punch ? Carbon::parse($punch->PunchTime) : null;
            $approval = $approvals->get($person->RosterPersonID);
            $isFutureWindow = $date === now()->toDateString() && now()->lessThanOrEqualTo($deadline);
            $status = $punchTime === null
                ? ($isFutureWindow ? 'Pending' : 'Absent')
                : ($punchTime->lessThanOrEqualTo($deadline) ? 'Present' : 'Late - Absent');

            if ($status === 'Late - Absent' && $approval) {
                $status = $approval->IsApproved ? 'Confirmed Present' : 'Absent (Not Approved)';
            }

            return [
                'RosterPersonID' => $person->RosterPersonID,
                'PersonName' => $person->PersonName,
                'ShortName' => $person->ShortName,
                'DepartmentName' => $person->SelectedDepartment,
                'DesignationName' => $person->SelectedDesignation,
                'ZKUserID' => $person->ZKUserID,
                'PunchTime' => $punchTime?->format('h:i A'),
                'LateMinutes' => $punchTime && $punchTime->greaterThan($deadline) ? $deadline->diffInMinutes($punchTime) : null,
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

        return back()->with('success', 'Campus attendance confirmation saved.');
    }
}
