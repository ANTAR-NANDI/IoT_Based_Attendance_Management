<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\ReportFilters;

class TeacherExceptionReportController extends Controller
{
    public function index(Request $request)
    {
        [$fromDate, $toDate, $teacherId, $locationId] = $this->filters($request);
        $filters = ReportFilters::validate($request);
        $data = $this->reportData($fromDate, $toDate, $teacherId, $locationId, $filters['filter_department'] ?? null);
        return view('roster.reports.teacher-exceptions', $data + compact('fromDate', 'toDate', 'teacherId', 'locationId'));
    }

    public function exportPdf(Request $request)
    {
        [$fromDate, $toDate, $teacherId, $locationId] = $this->filters($request);
        $filters = ReportFilters::validate($request);
        $data = $this->reportData($fromDate, $toDate, $teacherId, $locationId, $filters['filter_department'] ?? null);
        return Pdf::loadView('roster.reports.teacher-exceptions-pdf', $data + compact('fromDate', 'toDate'))
            ->setPaper('a4', 'landscape')
            ->download("teacher-exceptions-{$fromDate}-to-{$toDate}.pdf");
    }

    private function filters(Request $request): array
    {
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'RosterPersonID' => ['nullable', 'exists:tblRosterPerson,RosterPersonID'],
            'RosterLocationID' => ['nullable', 'exists:tblRosterLocation,RosterLocationID'],
        ]);
        return [
            $request->input('from_date', now()->toDateString()),
            $request->input('to_date', $request->input('from_date', now()->toDateString())),
            $request->filled('RosterPersonID') ? (int) $request->RosterPersonID : null,
            $request->filled('RosterLocationID') ? (int) $request->RosterLocationID : null,
        ];
    }

    private function reportData(string $fromDate, string $toDate, ?int $teacherId, ?int $locationId, $departmentId = null): array
    {
        $people = DB::table('tblRosterPerson')->where('Status', 1)->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'RoleName']);
        $locations = DB::table('tblRosterLocation')->where('Status', 1)->orderBy('LocationName')->get(['RosterLocationID', 'LocationName']);
        $punches = DB::table('tblAttendanceLog as log')
            ->join('tblRosterPerson as p', 'log.EmployeeID', '=', 'p.ZKUserID')
            ->join('tblRosterLocation as l', 'log.DeviceID', '=', 'l.DeviceID')
            ->leftJoin('tblDepartment as d', 'p.DepartmentID', '=', 'd.DepartmentID')
            ->where('p.Status', 1)->where('l.Status', 1)
            ->whereBetween('log.PunchTime', [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()])
            ->when($teacherId, fn ($query) => $query->where('p.RosterPersonID', $teacherId))
            ->when($locationId, fn ($query) => $query->where('l.RosterLocationID', $locationId))
            ->when($departmentId, fn ($query) => $query->where('p.DepartmentID', $departmentId))
            ->orderBy('log.PunchTime')
            ->select('log.PunchTime', 'log.DeviceID', 'p.RosterPersonID', 'p.PersonName', 'p.RoleName', 'd.DepartmentName', 'l.RosterLocationID', 'l.LocationName')
            ->get();
        $assignments = $punches->isEmpty() ? collect() : DB::table('tblRosterAssignment')
            ->where('Status', 'Active')
            ->whereIn('DeviceID', $punches->pluck('DeviceID')->unique())
            ->whereBetween('RosterDate', [Carbon::parse($fromDate)->subDay()->toDateString(), Carbon::parse($toDate)->addDay()->toDateString()])
            ->get(['RosterDate', 'RosterPersonID', 'ProxyPersonID', 'DeviceID', 'StartTime', 'EndTime', 'CrossesMidnight', 'EntryEarlyMinutes', 'ExitLateMinutes', 'AssignmentType']);
        $assignmentsByDevice = $assignments->groupBy('DeviceID');

        $rows = $punches->filter(function ($punch) use ($assignmentsByDevice) {
            $punchTime = Carbon::parse($punch->PunchTime);
            return !($assignmentsByDevice->get($punch->DeviceID) ?? collect())->contains(function ($assignment) use ($punch, $punchTime) {
                if ((int) $assignment->RosterPersonID !== (int) $punch->RosterPersonID && (int) $assignment->ProxyPersonID !== (int) $punch->RosterPersonID) return false;
                $start = Carbon::parse($assignment->RosterDate.' '.$assignment->StartTime)->subMinutes($assignment->EntryEarlyMinutes);
                $end = Carbon::parse($assignment->RosterDate.' '.$assignment->EndTime);
                if ($assignment->CrossesMidnight || $end->lessThanOrEqualTo($start)) $end->addDay();
                $end->addMinutes($assignment->ExitLateMinutes);
                return $punchTime->betweenIncluded($start, $end);
            });
        })->groupBy(fn ($punch) => Carbon::parse($punch->PunchTime)->toDateString().'|'.$punch->RosterPersonID.'|'.$punch->RosterLocationID)
            ->map(function ($items) {
                $first = $items->first();
                return [
                    'Date' => Carbon::parse($first->PunchTime)->toDateString(),
                    'DateLabel' => Carbon::parse($first->PunchTime)->format('d M Y'),
                    'Teacher' => $first->PersonName, 'RoleName' => $first->RoleName,
                    'Department' => $first->DepartmentName, 'Location' => $first->LocationName,
                    'FirstPunch' => Carbon::parse($items->first()->PunchTime)->format('h:i A'),
                    'LastPunch' => Carbon::parse($items->last()->PunchTime)->format('h:i A'),
                    'PunchCount' => $items->count(),
                ];
            })->sortByDesc(fn ($row) => $row['Date'].' '.$row['FirstPunch'])->values();

        return compact('people', 'locations', 'rows');
    }
}
