<?php

namespace App\Http\Controllers;

use App\Support\DailyPunches;
use App\Support\ReportFilters;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FirstLastPunchReportController extends Controller
{
    public function index(Request $request)
    {
        $data = $this->reportData($request);
        $punches = $data['query']->paginate(50)->withQueryString();
        $rows = $punches->getCollection()->map(fn ($punch) => $this->row($punch, $data));
        $departments = DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
        return view('reports.first-last-punch', compact('rows', 'punches', 'departments') + ['fromDate' => $data['fromDate'], 'toDate' => $data['toDate']]);
    }

    public function export(Request $request)
    {
        $data = $this->reportData($request);
        return response()->streamDownload(function () use ($data) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Employee ID', 'Biometric ID', 'Name', 'Department', 'Designation', 'User type', 'Attendance date', 'First punch', 'Last punch', 'Elapsed minutes', 'Attendance status']);
            foreach ($data['query']->cursor() as $punch) {
                $row = $this->row($punch, $data);
                $values = [$row['code'], $row['biometric'], $row['name'], $row['department'], $row['designation'], $row['type'], $row['date'], $row['first'], $row['last'], $row['elapsed'], $row['status']];
                fputcsv($output, array_map(function ($value) {
                    $value = (string) ($value ?? '');
                    return preg_match('/^[\t\r\n]|^[\s\x00-\x1f]*[=+\-@]/u', $value) ? "'".$value : $value;
                }, $values));
            }
            fclose($output);
        }, 'first-last-punch-'.$data['fromDate'].'-to-'.$data['toDate'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportPdf(Request $request)
    {
        $data = $this->reportData($request);
        $rows = $data['query']->get()->map(fn ($punch) => $this->row($punch, $data));

        return Pdf::loadView('reports.first-last-punch-pdf', [
            'rows' => $rows,
            'fromDate' => $data['fromDate'],
            'toDate' => $data['toDate'],
        ])->setPaper('a4', 'landscape')->download('first-last-punch-'.$data['fromDate'].'-to-'.$data['toDate'].'.pdf');
    }

    private function reportData(Request $request): array
    {
        $filters = ReportFilters::validate($request);
        $input = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'], 'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'search' => ['nullable', 'string', 'max:100'], 'department' => ['nullable', 'integer', 'exists:tblDepartment,DepartmentID'],
            'type' => ['nullable', Rule::in(['Faculty', 'Staff'])],
        ]);
        $fromDate = $input['from_date'] ?? now()->toDateString();
        $toDate = $input['to_date'] ?? $fromDate;
        if ($toDate < $fromDate) throw \Illuminate\Validation\ValidationException::withMessages(['to_date' => 'The end date must be on or after the start date.']);
        $people = DB::table('tblRosterPerson as p')
            ->leftJoin('tblDepartment as d', 'd.DepartmentID', '=', 'p.DepartmentID')
            ->leftJoin('tblDesignation as des', 'des.DesignationID', '=', 'p.DesignationID')
            ->whereIn('p.CampusRole', ['Faculty', 'Staff'])
            ->when(!empty($filters['filter_teacher']), fn ($q) => $q->where('p.RosterPersonID', $filters['filter_teacher']))
            ->when(!empty($input['department']), fn ($q) => $q->where('p.DepartmentID', $input['department']))
            ->when(!empty($input['type']), fn ($q) => $q->where('p.CampusRole', $input['type']))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q->where('p.PersonName', 'like', '%'.$input['search'].'%')->orWhere('p.EmployeeCode', 'like', '%'.$input['search'].'%')->orWhere('p.ZKUserID', 'like', '%'.$input['search'].'%')))
            ->get(['p.RosterPersonID', 'p.PersonName', 'p.EmployeeCode', 'p.ZKUserID', 'p.CampusRole', 'd.DepartmentName', 'des.DesignationName']);
        $uniqueGlobal = DailyPunches::uniquePeople(DB::table('tblRosterPerson')->get(['RosterPersonID', 'ZKUserID']));
        $peopleById = DailyPunches::uniquePeople($people)->filter(fn ($person, $key) => $uniqueGlobal->has($key));
        $query = DB::table('tblAttendanceLog')->whereIn('EmployeeID', $peopleById->keys()->all())
            ->where('PunchTime', '>=', Carbon::parse($fromDate)->startOfDay())
            ->where('PunchTime', '<', Carbon::parse($toDate)->startOfDay()->addDay())
            ->selectRaw('EmployeeID, DATE(PunchTime) as AttendanceDate, MIN(PunchTime) as FirstPunch, MAX(PunchTime) as LastPunch, COUNT(DISTINCT PunchTime) as PunchCount')
            ->groupBy('EmployeeID')->groupByRaw('DATE(PunchTime)')->orderByDesc('AttendanceDate')->orderBy('EmployeeID');
        $settings = DB::table('tblCampusRoleTimeSetting')->where('Status', 1)->get()->keyBy('RoleName');
        $fallback = DB::table('tblCampusAttendanceSetting')->where('id', 1)->firstOrFail();
        $approvals = DB::table('tblCampusAttendanceApproval')->whereBetween('AttendanceDate', [$fromDate, $toDate])
            ->whereIn('RosterPersonID', $peopleById->pluck('RosterPersonID')->all())->get()->keyBy(fn ($approval) => $approval->RosterPersonID.'|'.$approval->AttendanceDate);
        return compact('query', 'peopleById', 'settings', 'fallback', 'approvals', 'fromDate', 'toDate');
    }

    private function row($punch, array $data): array
    {
        $person = $data['peopleById']->get(DailyPunches::biometricKey($punch->EmployeeID));
        $settings = $data['settings']->get($person->CampusRole, $data['fallback']);
        $first = Carbon::parse($punch->FirstPunch);
        $last = Carbon::parse($punch->LastPunch);
        $deadline = Carbon::parse($punch->AttendanceDate.' '.$settings->EntryTime)->addMinutes($settings->EntryGraceMinutes)->endOfMinute();
        $approval = $data['approvals']->get($person->RosterPersonID.'|'.$punch->AttendanceDate);
        $status = $first->lessThanOrEqualTo($deadline) ? 'Present' : 'Late - Absent';
        if ($status === 'Late - Absent' && $approval) $status = $approval->IsApproved ? 'Confirmed Present' : 'Absent (Not Approved)';
        return ['code' => $person->EmployeeCode, 'biometric' => $person->ZKUserID, 'name' => $person->PersonName, 'department' => $person->DepartmentName, 'designation' => $person->DesignationName, 'type' => $person->CampusRole === 'Staff' ? 'Employee' : 'Faculty', 'date' => $punch->AttendanceDate, 'first' => $first->format('h:i:s A'), 'last' => $last->format('h:i:s A'), 'elapsed' => $punch->PunchCount > 1 ? (int) $first->diffInMinutes($last) : null, 'status' => $status];
    }
}
