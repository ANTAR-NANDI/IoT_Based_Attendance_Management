<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MorningYesterdayOutReportController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date']]);
        $date = Carbon::parse($request->input('date') ?: now()->toDateString())->startOfDay();
        $yesterday = $date->copy()->subDay();

        $people = DB::table('tblRosterPerson as p')
            ->leftJoin('tblDepartment as d', 'd.DepartmentID', '=', 'p.DepartmentID')
            ->where('p.Status', 1)
            ->whereIn('p.CampusRole', ['Faculty', 'Staff'])
            ->orderBy('p.PersonName')
            ->get(['p.PersonName', 'p.EmployeeCode', 'p.ZKUserID', 'p.CampusRole', 'd.DepartmentName']);

        $logs = DB::table('tblAttendanceLog')
            ->whereIn('EmployeeID', $people->pluck('ZKUserID')->filter()->unique())
            ->where('PunchTime', '>=', $yesterday)
            ->where('PunchTime', '<', $date->copy()->addDay())
            ->selectRaw('EmployeeID, DATE(PunchTime) as punch_date, MIN(PunchTime) as first_punch, MAX(PunchTime) as last_punch, COUNT(*) as punch_count')
            ->groupBy('EmployeeID')->groupByRaw('DATE(PunchTime)')
            ->get()->keyBy(fn ($log) => $log->EmployeeID.'|'.$log->punch_date);

        $rows = $people->map(function ($person) use ($logs, $date, $yesterday) {
            $previous = $logs->get($person->ZKUserID.'|'.$yesterday->toDateString());
            $current = $logs->get($person->ZKUserID.'|'.$date->toDateString());
            return (object) [
                'person' => $person,
                'yesterdayOut' => $previous && $previous->punch_count > 1 ? $previous->last_punch : null,
                'todayIn' => $current?->first_punch,
            ];
        });

        return view('reports.morning-yesterday-out', compact('date', 'yesterday', 'rows'));
    }
}
