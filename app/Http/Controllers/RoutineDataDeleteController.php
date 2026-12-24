<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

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
            $rows = $this->scope($filters)->orderBy('RosterAssignmentID')->limit(self::LIMIT + 1)->get();
            $tooMany = $rows->count() > self::LIMIT;
            if (!$tooMany && $rows->isNotEmpty()) $token = $this->fingerprint($filters, $rows);
            $preview = $rows;
            $sample = $rows->take(100);
            $teacherNames = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $sample->pluck('RosterPersonID')->filter()->unique())->pluck('PersonName', 'RosterPersonID');
            $subjectNames = DB::table('tblSubject')->whereIn('SubjectID', $sample->pluck('SubjectID')->filter()->unique())->pluck('Code', 'SubjectID');
            $roomNames = DB::table('tblRosterLocation')->whereIn('RosterLocationID', $sample->pluck('RosterLocationID')->filter()->unique())->pluck('LocationName', 'RosterLocationID');
        }
        return view('roster.assignments.data-delete', compact('departments', 'subjects', 'faculties', 'filters', 'preview', 'token', 'tooMany', 'teacherNames', 'subjectNames', 'roomNames'));
    }

    public function destroy(Request $request)
    {
        $this->authorizeAccess($request);
        $filters = app(RoutineExcelUpdateController::class)->filters($request);
        $data = $request->validate(['preview_token' => ['required', 'string', 'size:64'], 'confirm_delete' => ['accepted']]);
        $initial = $this->scope($filters)->orderBy('RosterAssignmentID')->limit(self::LIMIT + 1)->get();
        if ($initial->count() > self::LIMIT) throw ValidationException::withMessages(['department_id' => '৫,০০০টির বেশি রুটিন পাওয়া গেছে। ছোট date range নির্বাচন করুন।']);
        $deleted = DB::transaction(function () use ($filters, $data, $initial) {
            $teachers = $initial->pluck('RosterPersonID')->filter()->unique()->sort()->values()->all();
            $rooms = $initial->pluck('RosterLocationID')->filter()->unique()->sort()->values()->all();
            if ($teachers) DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teachers)->orderBy('RosterPersonID')->lockForUpdate()->get();
            if ($rooms) DB::table('tblRosterLocation')->whereIn('RosterLocationID', $rooms)->orderBy('RosterLocationID')->lockForUpdate()->get();
            $current = $this->scope($filters)->orderBy('RosterAssignmentID')->lockForUpdate()->limit(self::LIMIT + 1)->get();
            if ($current->count() > self::LIMIT || $current->isEmpty() || !hash_equals($this->fingerprint($filters, $current), $data['preview_token'])) {
                throw ValidationException::withMessages(['department_id' => 'নির্বাচিত রুটিন পরিবর্তিত হয়েছে বা আর নেই। আবার তালিকা দেখে নিশ্চিত করুন; কিছু delete হয়নি।']);
            }
            $ids = $current->pluck('RosterAssignmentID')->map(fn ($id) => (int) $id)->all();
            app(RoutineExcelUpdateController::class)->preventReferencedDeletion($ids);
            DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->delete();
            return $ids;
        }, 3);
        $request->attributes->set('activity_before', ['filters' => $filters, 'deleted_assignment_ids' => $deleted]);
        $request->attributes->set('activity_after', ['deleted_count' => count($deleted), 'deleted_assignment_ids' => $deleted, 'filters' => $filters]);
        return redirect()->route('roster.assignments.data-delete.index')->with('success', count($deleted).'টি routine delete হয়েছে।');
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
