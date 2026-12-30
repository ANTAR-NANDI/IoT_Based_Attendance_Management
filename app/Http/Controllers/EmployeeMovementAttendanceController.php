<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Support\ReportFilters;
use Barryvdh\DomPDF\Facade\Pdf;

class EmployeeMovementAttendanceController extends Controller
{
    /**
     * Show all biometric movements for one faculty member or employee. The query is
     * deliberately not restricted by DeviceID, so punches from every attendance
     * terminal are included in the employee's history.
     */
    public function index(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate([
            'RosterPersonID' => ['nullable', 'exists:tblRosterPerson,RosterPersonID'],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);

        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        $employees = DB::table('tblRosterPerson as p')
            ->leftJoin('tblDepartment as d', 'd.DepartmentID', '=', 'p.DepartmentID')
            ->where('p.CampusRole', '!=', 'Student')
            ->when(!empty($filters['filter_department']), fn ($q) => $q->where('p.DepartmentID', $filters['filter_department']))
            ->orderBy('p.PersonName')
            ->get(['p.RosterPersonID', 'p.PersonName', 'p.EmployeeCode', 'p.ZKUserID', 'p.CampusRole', 'p.Status', 'd.DepartmentName']);

        $employee = $request->filled('RosterPersonID')
            ? $employees->firstWhere('RosterPersonID', (int) $request->RosterPersonID)
            : null;

        if ($request->filled('RosterPersonID') && !$employee) abort(404);

        $movements = collect();
        $dailyAttendance = collect();
        if ($employee && $employee->ZKUserID) {
            $range = [Carbon::parse($fromDate)->startOfDay(), Carbon::parse($toDate)->endOfDay()];
            $base = DB::table('tblAttendanceLog as log')
                ->leftJoin('tblDevice as device', 'device.DeviceID', '=', 'log.DeviceID')
                ->where('log.EmployeeID', $employee->ZKUserID)
                ->whereBetween('log.PunchTime', $range);

            $dailyAttendance = (clone $base)
                ->selectRaw('DATE(log.PunchTime) as AttendanceDate, MIN(log.PunchTime) as FirstPunch, MAX(log.PunchTime) as LastPunch, COUNT(*) as PunchCount')
                ->groupByRaw('DATE(log.PunchTime)')
                ->orderByDesc('AttendanceDate')
                ->get();

            $movements = $base
                ->select('log.PunchTime', 'log.PunchState', 'log.VerifyMode', 'log.WorkCode', 'log.DeviceSerialNo', 'device.DeviceName')
                ->orderByDesc('log.PunchTime')
                ->paginate(100)
                ->withQueryString();
        }

        return view('roster.reports.employee-movement-attendance', compact(
            'employees', 'employee', 'fromDate', 'toDate', 'movements', 'dailyAttendance'
        ));
    }

    public function exportPdf(Request $request)
    {
        $data = $this->index($request)->getData();
        $employee = $data['employee'];
        abort_unless($employee, 422, 'Select a faculty or employee.');
        $data['movements'] = !$employee->ZKUserID ? collect() : DB::table('tblAttendanceLog as log')
            ->leftJoin('tblDevice as device', 'device.DeviceID', '=', 'log.DeviceID')
            ->where('log.EmployeeID', $employee->ZKUserID)
            ->whereBetween('log.PunchTime', [Carbon::parse($data['fromDate'])->startOfDay(), Carbon::parse($data['toDate'])->endOfDay()])
            ->select('log.PunchTime', 'log.PunchState', 'log.VerifyMode', 'log.WorkCode', 'log.DeviceSerialNo', 'device.DeviceName')
            ->orderByDesc('log.PunchTime')->get();
        return Pdf::loadView('reports.employee-movement-pdf', $data)->setPaper('a4', 'landscape')->download('movement-attendance-'.$data['fromDate'].'-to-'.$data['toDate'].'.pdf');
    }
}
