<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoutineDataDeleteController extends Controller
{
    private const LIMIT = 5000;

    private function authorizeAccess(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('routine.view') && $request->user()?->hasPermission('routine.delete'), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAccess($request);
        $departments = DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
        $subjects = DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')->orderBy('s.Code')->get(['s.SubjectID', 's.Code', 's.SubjectName', 'ss.SubjectSectionName']);
        $faculties = DB::table('tblRosterPerson')->where(fn ($q) => $q->where('CampusRole', '<>', 'Student')->orWhereNull('CampusRole'))->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'EmployeeCode']);
        $filters = null; $preview = null; $token = null; $tooMany = false; $teacherNames = collect(); $subjectNames = collect(); $roomNames = collect();
        if ($request->filled('department_id')) {
            $filters = app(RoutineExcelUpdateController::class)->filters($request);
            $preview = $this->scope($filters)->orderBy('RosterAssignmentID')->limit(self::LIMIT + 1)->get();
            $tooMany = $preview->count() > self::LIMIT;
            if (!$tooMany && $preview->isNotEmpty()) $token = $this->fingerprint($filters, $preview);
            $sample = $preview->take(100);
            $teacherNames = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $sample->pluck('RosterPersonID')->filter()->unique())->pluck('PersonName', 'RosterPersonID');
            $subjectNames = DB::table('tblSubject')->whereIn('SubjectID', $sample->pluck('SubjectID')->filter()->unique())->pluck('Code', 'SubjectID');
            $roomNames = DB::table('tblRosterLocation')->whereIn('RosterLocationID', $sample->pluck('RosterLocationID')->filter()->unique())->pluck('LocationName', 'RosterLocationID');
        }
        return view('roster.assignments.data-delete', compact('departments', 'subjects', 'faculties', 'filters', 'preview', 'token', 'tooMany', 'teacherNames', 'subjectNames', 'roomNames'));
    }

    public function destroy(Request $request)
    {
        abort(403, 'এই page থেকে routine delete করার সুবিধা বর্তমানে বন্ধ আছে।');
    }

    private function scope(array $filters)
    {
        $query = DB::table('tblRosterAssignment')->where('AssignmentType', 'Class Duty')->whereIn('Status', ['Active', 'Hold'])->whereNull('MakeupOfRosterAssignmentID');
        app(RoutineExcelUpdateController::class)->applyFilters($query, $filters);
        return $query;
    }

    private function fingerprint(array $filters, $rows): string
    {
        $canonical = [];
        foreach (['department_id', 'from_date', 'to_date', 'subject_id', 'faculty_id', 'day'] as $key) $canonical[$key] = (string) ($filters[$key] ?? '');
        $records = $rows->map(function ($row) { $item = (array) $row; ksort($item); return $item; })->all();
        return hash_hmac('sha256', json_encode([$canonical, $records], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

}
