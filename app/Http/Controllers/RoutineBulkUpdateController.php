<?php

namespace App\Http\Controllers;

use App\Support\RoutineSlotGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoutineBulkUpdateController extends Controller
{
    private const LIMIT = 5000;
    private const SNAPSHOT = ['RosterDate', 'RosterPersonID', 'ProxyPersonID', 'SubjectID', 'RosterLocationID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID', 'StartTime', 'EndTime', 'CrossesMidnight', 'Status', 'RosterSeriesID', 'updated_at'];

    public function edit(Request $request)
    {
        $this->requireView($request);
        $filters = $this->filters($request, false);
        $query = DB::table('tblRosterAssignment as ra')
            ->join('tblRosterPerson as person', 'person.RosterPersonID', '=', 'ra.RosterPersonID')
            ->leftJoin('tblSubject as subject', 'subject.SubjectID', '=', 'ra.SubjectID')
            ->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 'subject.SubjectSectionID')
            ->leftJoin('tblDepartment as department', 'department.DepartmentID', '=', 'ra.DepartmentID')
            ->leftJoin('tblBatch as batch', 'batch.BatchID', '=', 'ra.BatchID')
            ->leftJoin('tblAcademicSection as academic', 'academic.AcademicSectionID', '=', 'ra.AcademicSectionID')
            ->leftJoin('tblSubjectGroup as subject_group', 'subject_group.SubjectGroupID', '=', 'ra.SubjectGroupID')
            ->leftJoin('tblRosterLocation as room', 'room.RosterLocationID', '=', 'ra.RosterLocationID')
            ->select('ra.*', 'person.PersonName', 'person.EmployeeCode', 'subject.Code as SubjectCode', 'subject.SubjectName', 'ss.SubjectSectionName', 'department.DepartmentName', 'batch.BatchName', 'academic.AcademicSectionName', 'subject_group.SubjectGroupName', 'room.LocationName');
        $this->applyFilters($query, $filters);
        $rows = $query->orderBy('ra.RosterDate')->orderBy('ra.StartTime')->orderBy('ra.RosterAssignmentID')->limit(self::LIMIT + 1)->get();
        $tooMany = $rows->count() > self::LIMIT;
        $rows = $rows->take(self::LIMIT);
        $faculties = DB::table('tblRosterPerson')->where(function ($q) { $q->where('CampusRole', '!=', 'Student')->orWhereNull('CampusRole'); })
            ->orderBy('PersonName')->orderBy('RosterPersonID')->get(['RosterPersonID', 'PersonName', 'EmployeeCode', 'Status', 'CampusRole']);
        $subjects = DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')
            ->orderBy('s.Code')->orderBy('ss.SubjectSectionName')->orderBy('s.SubjectID')->get(['s.SubjectID', 's.Code', 's.SubjectName', 'ss.SubjectSectionName']);
        $departments = DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
        return view('roster.assignments.bulk-edit', compact('filters', 'rows', 'tooMany', 'faculties', 'subjects', 'departments'));
    }

    public function update(Request $request)
    {
        $this->requireView($request);
        $filters = $this->filters($request, true);
        $input = $request->validate([
            'selected_json' => ['required', 'string', 'json', 'max:2000000'],
            'new_faculty_id' => ['nullable', 'integer', Rule::exists('tblRosterPerson', 'RosterPersonID')->where(fn ($q) => $q->where('Status', 1)->where('CampusRole', '!=', 'Student'))],
            'new_start_time' => ['nullable', 'required_with:new_end_time', 'date_format:H:i'],
            'new_end_time' => ['nullable', 'required_with:new_start_time', 'date_format:H:i', 'after:new_start_time'],
        ]);
        if (!$request->filled('new_faculty_id') && !$request->filled('new_start_time')) {
            throw ValidationException::withMessages(['new_faculty_id' => 'Choose a new faculty, a new time, or both.']);
        }
        $decoded = json_decode($input['selected_json'], true);
        $validated = Validator::make(['items' => $decoded], [
            'items' => ['required', 'array', 'min:1', 'max:'.self::LIMIT],
            'items.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.snapshot' => ['required', 'array'],
        ])->validate();
        $snapshots = collect($validated['items'])->keyBy(fn ($item) => (string) $item['id']);
        $ids = $snapshots->keys()->map(fn ($id) => (int) $id)->all();

        // Read resources first; after locking them the rows are re-read and
        // checked against the displayed snapshots before any update.
        $initial = DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->get();
        if ($initial->count() !== count($ids)) throw ValidationException::withMessages(['selected_json' => 'Some selected routines no longer exist. Refresh and select them again.']);
        $changes = DB::transaction(function () use ($request, $filters, $input, $snapshots, $ids, $initial) {
            $teacherIds = $initial->pluck('RosterPersonID')->push($input['new_faculty_id'] ?? null)->filter()->unique()->sort()->values()->all();
            $roomIds = $initial->pluck('RosterLocationID')->filter()->unique()->sort()->values()->all();
            DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teacherIds)->orderBy('RosterPersonID')->lockForUpdate()->get();
            if ($roomIds) DB::table('tblRosterLocation')->whereIn('RosterLocationID', $roomIds)->orderBy('RosterLocationID')->lockForUpdate()->get();
            $current = DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->orderBy('RosterAssignmentID')->lockForUpdate()->get();
            if ($current->count() !== count($ids)) throw ValidationException::withMessages(['selected_json' => 'Some selected routines no longer exist. Refresh and select them again.']);
            $initialById = $initial->keyBy('RosterAssignmentID');
            $currentById = $current->keyBy('RosterAssignmentID');
            $plans = [];
            foreach ($current as $row) {
                $snapshot = $snapshots[(string) $row->RosterAssignmentID]['snapshot'];
                foreach (self::SNAPSHOT as $field) {
                    if (!array_key_exists($field, $snapshot) || (!is_scalar($snapshot[$field]) && $snapshot[$field] !== null) || (string) ($snapshot[$field] ?? '') !== (string) ($row->$field ?? '')) {
                        throw ValidationException::withMessages(['selected_json' => "Routine #{$row->RosterAssignmentID} changed since it was displayed. Refresh and select again; nothing was updated."]);
                    }
                }
                $old = $initialById[$row->RosterAssignmentID];
                if ((string) $old->RosterPersonID !== (string) $row->RosterPersonID || (string) ($old->RosterLocationID ?? '') !== (string) ($row->RosterLocationID ?? '')) {
                    throw ValidationException::withMessages(['selected_json' => 'A selected routine changed while it was being updated. Refresh and try again.']);
                }
                if (!$this->matchesFilters($row, $filters)) throw ValidationException::withMessages(['selected_json' => "Routine #{$row->RosterAssignmentID} no longer matches the filters. Nothing was updated."]);
                $plan = (array) $row;
                if ($request->filled('new_faculty_id')) $plan['RosterPersonID'] = (int) $input['new_faculty_id'];
                if ($request->filled('new_start_time')) {
                    if ($row->CrossesMidnight) throw ValidationException::withMessages(['new_start_time' => "Routine #{$row->RosterAssignmentID} crosses midnight and cannot use a same-day time update."]);
                    $plan['StartTime'] = $input['new_start_time']; $plan['EndTime'] = $input['new_end_time'];
                }
                if (!empty($row->ProxyPersonID) && (string) $plan['RosterPersonID'] === (string) $row->ProxyPersonID) {
                    throw ValidationException::withMessages(['new_faculty_id' => "Routine #{$row->RosterAssignmentID} already has this person as proxy. Choose another faculty or update the proxy first."]);
                }
                $plan['_changed'] = (string) $row->RosterPersonID !== (string) $plan['RosterPersonID']
                    || Carbon::parse($row->StartTime)->format('H:i:s') !== Carbon::parse($plan['StartTime'])->format('H:i:s')
                    || Carbon::parse($row->EndTime)->format('H:i:s') !== Carbon::parse($plan['EndTime'])->format('H:i:s');
                $plans[] = $plan;
            }
            $existing = DB::table('tblRosterAssignment')->where('Status', 'Active')
                ->whereBetween('RosterDate', [Carbon::parse($filters['from_date'])->subDay()->toDateString(), Carbon::parse($filters['to_date'])->addDay()->toDateString()])
                ->where(function ($q) use ($teacherIds, $roomIds) { $q->whereIn('RosterPersonID', $teacherIds); if ($roomIds) $q->orWhereIn('RosterLocationID', $roomIds); })
                ->whereNotIn('RosterAssignmentID', $ids)->lockForUpdate()->get()->groupBy('RosterDate');
            $plannedByDate = collect($plans)->groupBy('RosterDate');
            $people = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teacherIds)->get(['RosterPersonID', 'SourceTeacherID', 'Status', 'CampusRole'])->keyBy('RosterPersonID');
            if ($request->filled('new_faculty_id')) {
                $selectedFaculty = $people[$input['new_faculty_id']] ?? null;
                if (!$selectedFaculty || !$selectedFaculty->Status || $selectedFaculty->CampusRole === 'Student' || $selectedFaculty->CampusRole === null) {
                    throw ValidationException::withMessages(['new_faculty_id' => 'The selected faculty is no longer active. Refresh and select again.']);
                }
            }
            foreach ($plans as $plan) {
                if (!$plan['_changed']) continue;
                $otherRows = collect(); $day = Carbon::parse($plan['RosterDate']);
                foreach ([-1, 0, 1] as $offset) {
                    $date = $day->copy()->addDays($offset)->toDateString();
                    $otherRows = $otherRows->concat($existing->get($date, collect()))->concat($plannedByDate->get($date, collect())->filter(fn ($other) => $other['RosterAssignmentID'] != $plan['RosterAssignmentID']));
                }
                if (RoutineSlotGuard::conflicts($plan, $otherRows) || $this->legacyTeacherConflict($plan, $people[$plan['RosterPersonID']]->SourceTeacherID ?? null)) {
                    throw ValidationException::withMessages(['selected_json' => "Time slot is locked for routine #{$plan['RosterAssignmentID']} on {$plan['RosterDate']}. Check faculty, room and shared class schedules; nothing was updated."]);
                }
            }
            $changes = [];
            foreach ($plans as $plan) {
                $row = $currentById[$plan['RosterAssignmentID']];
                if (!$plan['_changed']) continue;
                $changes[] = ['id' => $row->RosterAssignmentID, 'date' => $row->RosterDate, 'old_faculty_id' => $row->RosterPersonID, 'new_faculty_id' => $plan['RosterPersonID'], 'old_start' => $row->StartTime, 'old_end' => $row->EndTime, 'new_start' => $plan['StartTime'], 'new_end' => $plan['EndTime'], 'old_series_id' => $row->RosterSeriesID];
                DB::table('tblRosterAssignment')->where('RosterAssignmentID', $row->RosterAssignmentID)->update([
                    'RosterPersonID' => $plan['RosterPersonID'], 'StartTime' => $plan['StartTime'], 'EndTime' => $plan['EndTime'],
                    'updated_at' => now(),
                ]);
            }
            return $changes;
        }, 3);
        $request->attributes->set('activity_after', ['updated_count' => count($changes), 'changes' => $changes]);
        return redirect()->route('roster.assignments.bulk.edit', $filters)->with('success', count($changes).' selected routine assignment(s) updated.');
    }

    private function requireView(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('routine.view'), 403);
    }

    private function filters(Request $request, bool $required): array
    {
        $data = $request->validate([
            'from_date' => [$required ? 'required' : 'nullable', 'required_with:to_date', 'date_format:Y-m-d'],
            'to_date' => [$required ? 'required' : 'nullable', 'required_with:from_date', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'day' => ['nullable', 'integer', 'between:0,6'],
            'department_id' => ['nullable', 'integer', 'exists:tblDepartment,DepartmentID'],
            'subject_id' => ['nullable', 'integer', 'exists:tblSubject,SubjectID'],
            'faculty_id' => ['nullable', 'integer', 'exists:tblRosterPerson,RosterPersonID'],
            'filter_start_time' => ['nullable', 'date_format:H:i'],
            'filter_end_time' => ['nullable', 'date_format:H:i'],
        ]);
        return [
            'from_date' => $data['from_date'] ?? now()->toDateString(),
            'to_date' => $data['to_date'] ?? now()->copy()->endOfMonth()->toDateString(),
            'day' => $data['day'] ?? null, 'department_id' => $data['department_id'] ?? null,
            'subject_id' => $data['subject_id'] ?? null, 'faculty_id' => $data['faculty_id'] ?? null,
            'filter_start_time' => $data['filter_start_time'] ?? null, 'filter_end_time' => $data['filter_end_time'] ?? null,
        ];
    }

    private function applyFilters($query, array $filters): void
    {
        $query->whereBetween('ra.RosterDate', [$filters['from_date'], $filters['to_date']])->where('ra.AssignmentType', 'Class Duty')->whereIn('ra.Status', ['Active', 'Hold']);
        foreach (['department_id' => 'DepartmentID', 'subject_id' => 'SubjectID', 'faculty_id' => 'RosterPersonID'] as $filter => $column) {
            if ($filters[$filter] !== null && $filters[$filter] !== '') $query->where('ra.'.$column, $filters[$filter]);
        }
        foreach (['filter_start_time' => 'StartTime', 'filter_end_time' => 'EndTime'] as $filter => $column) {
            if ($filters[$filter] !== null && $filters[$filter] !== '') $query->whereRaw('SUBSTR(ra.'.$column.', 1, 5) = ?', [$filters[$filter]]);
        }
        if ($filters['day'] !== null && $filters['day'] !== '') {
            if (DB::getDriverName() === 'sqlite') $query->whereRaw("strftime('%w', ra.RosterDate) = ?", [(string) $filters['day']]);
            else $query->whereRaw('DAYOFWEEK(ra.RosterDate) = ?', [(int) $filters['day'] + 1]);
        }
    }

    private function matchesFilters(object $row, array $f): bool
    {
        if ($row->AssignmentType !== 'Class Duty' || !in_array($row->Status, ['Active', 'Hold'], true) || $row->RosterDate < $f['from_date'] || $row->RosterDate > $f['to_date']) return false;
        if ($f['day'] !== null && $f['day'] !== '' && Carbon::parse($row->RosterDate)->dayOfWeek !== (int) $f['day']) return false;
        foreach (['department_id' => 'DepartmentID', 'subject_id' => 'SubjectID', 'faculty_id' => 'RosterPersonID'] as $filter => $column) {
            if ($f[$filter] !== null && $f[$filter] !== '' && (string) $f[$filter] !== (string) ($row->$column ?? '')) return false;
        }
        foreach (['filter_start_time' => 'StartTime', 'filter_end_time' => 'EndTime'] as $filter => $column) {
            if ($f[$filter] !== null && $f[$filter] !== '' && substr((string) ($row->$column ?? ''), 0, 5) !== $f[$filter]) return false;
        }
        return true;
    }

    private function legacyTeacherConflict(array $row, $sourceTeacherId): bool
    {
        if (!$sourceTeacherId || $row['Status'] !== 'Active') return false;
        $date = Carbon::parse($row['RosterDate']);
        return DB::table('tblRoutine')->where('TeacherID', $sourceTeacherId)->where('Status', 1)->where('DayName', $date->format('l'))
            ->where(function ($q) use ($row) { $q->where(fn ($s) => $s->where('SemesterStartDate', '<=', $row['RosterDate'])->where('SemesterEndDate', '>=', $row['RosterDate']))
                ->orWhere(fn ($s) => $s->whereNull('SemesterStartDate')->whereDate('RoutineDate', $row['RosterDate'])); })
            ->where('StartTime', '<', $row['EndTime'])->where('EndTime', '>', $row['StartTime'])->exists();
    }
}
