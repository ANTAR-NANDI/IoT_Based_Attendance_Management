<?php

namespace App\Http\Controllers;

use App\Support\RoutineSlotGuard;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RosterAssignmentController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'from_date' => ['nullable', 'required_with:to_date', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'required_with:from_date', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'department_id' => ['nullable', 'integer', 'exists:tblDepartment,DepartmentID'],
            'faculty_id' => ['nullable', 'integer', 'exists:tblRosterPerson,RosterPersonID'],
            'subject_id' => ['nullable', 'integer', 'exists:tblSubject,SubjectID'],
            'day' => ['nullable', 'integer', 'between:0,6'],
            'level' => ['nullable', 'string', 'max:100', 'required_with:term'],
            'term' => ['nullable', 'string', 'max:100'],
        ]);
        $month = $request->filled('month') ? $request->input('month') : now()->format('Y-m');
        $fromDate = $request->filled('from_date') ? $request->input('from_date') : Carbon::parse($month.'-01')->startOfMonth()->toDateString();
        $toDate = $request->filled('to_date') ? $request->input('to_date') : Carbon::parse($month.'-01')->endOfMonth()->toDateString();
        $academicOptions = DB::table('tblRosterAssignment')->whereNotNull('DepartmentID')->whereNotNull('Remarks')
            ->select('DepartmentID', 'Remarks')->distinct()->get()->map(function ($row) {
                $parts = collect(explode(' | ', $row->Remarks));
                $level = $parts->first(fn ($part) => str_starts_with($part, 'Level '));
                $term = $parts->first(fn ($part) => str_starts_with($part, 'Term '));
                return ['department' => (string) $row->DepartmentID, 'level' => $level ? substr($level, 6) : null, 'term' => $term ? substr($term, 5) : null];
            })->filter(fn ($item) => filled($item['level']))->unique(fn ($item) => json_encode($item))->values();
        $departments = DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
        $faculties = DB::table('tblRosterPerson')->where(function ($query) {
            $query->where('CampusRole', '!=', 'Student')->orWhereNull('CampusRole');
        })->orderBy('PersonName')->orderBy('RosterPersonID')->get(['RosterPersonID', 'PersonName', 'EmployeeCode', 'Status']);
        $subjects = DB::table('tblSubject as subject')
            ->leftJoin('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')
            ->leftJoin('tblDepartment as department', 'subject.DepartmentID', '=', 'department.DepartmentID')
            ->orderBy('subject.Code')->orderBy('section.SubjectSectionName')->orderBy('subject.SubjectID')
            ->get(['subject.SubjectID', 'subject.Code', 'subject.SubjectName', 'section.SubjectSectionName', 'department.DepartmentName']);
        $query = $this->baseQuery()
            ->whereBetween('ra.RosterDate', [$fromDate, $toDate]);
        if ($request->filled('department_id')) $query->where('ra.DepartmentID', $request->department_id);
        if ($request->filled('faculty_id')) $query->where('ra.RosterPersonID', $request->faculty_id);
        if ($request->filled('subject_id')) $query->where('ra.SubjectID', $request->subject_id);
        if ($request->filled('day')) {
            if (DB::getDriverName() === 'sqlite') $query->whereRaw("CAST(strftime('%w', ra.RosterDate) AS INTEGER) = ?", [(int) $request->day]);
            else $query->whereRaw('DAYOFWEEK(ra.RosterDate) = ?', [(int) $request->day + 1]);
        }
        if ($request->filled('level')) {
            if (!$request->filled('department_id')) throw \Illuminate\Validation\ValidationException::withMessages(['department_id' => 'Select a department before selecting a level.']);
            $query->whereRaw("LOCATE(?, CONCAT(' | ', COALESCE(ra.Remarks, ''), ' | ')) > 0", [' | Level '.$request->level.' | ']);
        }
        if ($request->filled('term')) $query->whereRaw("LOCATE(?, CONCAT(' | ', COALESCE(ra.Remarks, ''), ' | ')) > 0", [' | Term '.$request->term.' | ']);
        $assignments = $query
            ->orderByDesc('ra.RosterDate')->orderByDesc('ra.StartTime')->orderByDesc('ra.RosterAssignmentID')
            ->paginate(50)
            ->withQueryString();
        return view('roster.assignments.index', compact('assignments', 'fromDate', 'toDate', 'departments', 'academicOptions', 'faculties', 'subjects'));
    }

    public function create()
    {
        return view('roster.assignments.form', $this->formData());
    }

    public function createMultiple()
    {
        return view('roster.assignments.multiple', $this->formData());
    }

    public function storeMultiple(Request $request)
    {
        $rows = $this->multipleClassData($request);
        $dates = $this->datesFor($request);
        $recurrence = $this->recurrenceData($request);

        DB::transaction(function () use ($rows, $dates, $recurrence) {
            $this->lockScheduleResources(array_column($rows, 'RosterPersonID'), array_column($rows, 'RosterLocationID'));
            foreach ($dates as $date) {
                $scheduled = [];
                foreach ($rows as $row) {
                    $candidate = $row + ['RosterDate' => $date];
                    if ($this->conflicts($candidate) || $this->roomConflicts($candidate, null, null, $scheduled)) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['RoutineRows' => "Time slot is locked on {$date}. The teacher or room is already booked; only two teachers may share an identical class."]);
                    }
                    $scheduled[] = $candidate;
                }
            }
            foreach ($rows as $row) {
                $seriesId = (string) Str::uuid();
                foreach ($dates as $date) {
                    DB::table('tblRosterAssignment')->insert($row + $recurrence + [
                        'RosterSeriesID' => $seriesId,
                        'RosterDate' => $date,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        return redirect()->route($request->user()->hasPermission('routine.view') ? 'roster.assignments.index' : 'roster.assignments.create-multiple', $request->user()->hasPermission('routine.view') ? ['month' => Carbon::parse($dates[0])->format('Y-m')] : [])
            ->with('success', count($rows).' class routine(s) added for '.count($dates).' date(s).');
    }

    public function store(Request $request)
    {
        $request->validate([
            'AddSecondFaculty' => ['nullable', 'boolean'],
            'SecondFacultyID' => [Rule::requiredIf($request->boolean('AddSecondFaculty')), 'nullable', 'integer', 'different:RosterPersonID', 'different:ProxyPersonID', Rule::exists('tblRosterPerson', 'RosterPersonID')->where(fn ($q) => $q->where('Status', 1)->where('CampusRole', '!=', 'Student'))],
        ]);
        $secondFaculty = $request->boolean('AddSecondFaculty') ? $request->input('SecondFacultyID') : null;
        if ($secondFaculty) {
            if ($request->input('AssignmentType') !== 'Class Duty') {
                throw \Illuminate\Validation\ValidationException::withMessages(['SecondFacultyID' => 'A second faculty can only be added to a regular class.']);
            }
        }
        $data = $this->assignmentData($request);
        $dates = $this->datesFor($request);
        $recurrence = $this->recurrenceData($request);
        $seriesId = (string) Str::uuid();
        $secondSeriesId = $secondFaculty ? (string) Str::uuid() : null;
        DB::transaction(function () use ($data, $dates, $recurrence, $seriesId, $secondFaculty, $secondSeriesId) {
            $this->lockScheduleResources([$data['RosterPersonID'], $secondFaculty], [$data['RosterLocationID'] ?? null]);
            foreach ($dates as $date) {
                $candidate = array_merge($data, ['RosterDate' => $date]);
                if ($this->conflicts($candidate)) throw \Illuminate\Validation\ValidationException::withMessages(['RosterPersonID' => "Time slot is locked on {$date}. This person already has an overlapping duty."]);
                if ($this->roomConflicts($candidate)) throw \Illuminate\Validation\ValidationException::withMessages(['RosterLocationID' => "Time slot is locked on {$date}. The teacher or room is already booked."]);
                if ($secondFaculty) {
                    $secondCandidate = array_merge($candidate, ['RosterPersonID' => $secondFaculty]);
                    if ($this->conflicts($secondCandidate) || $this->roomConflicts($secondCandidate, null, null, [$candidate])) throw \Illuminate\Validation\ValidationException::withMessages(['SecondFacultyID' => "Time slot is locked on {$date}. Faculty 2 or the room is already booked."]);
                }
            }
            foreach ($dates as $date) {
                DB::table('tblRosterAssignment')->insert(array_merge($data, $recurrence, [
                    'RosterSeriesID' => $seriesId,
                    'RosterDate' => $date,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
                if ($secondFaculty) {
                    DB::table('tblRosterAssignment')->insert(array_merge($data, $recurrence, [
                        'RosterPersonID' => $secondFaculty,
                        'RosterSeriesID' => $secondSeriesId,
                        'RosterDate' => $date,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                }
            }
        });
        $request->attributes->set('activity_record_id', 'series:'.$seriesId);
        return redirect()->route($request->user()->hasPermission('routine.view') ? 'roster.assignments.index' : 'roster.assignments.create', $request->user()->hasPermission('routine.view') ? ['month' => Carbon::parse($dates[0])->format('Y-m')] : [])->with('success', count($dates).' roster duty/duties added.');
    }

    public function edit(int $id)
    {
        $assignment = DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->firstOrFail();
        return view('roster.assignments.form', $this->formData($assignment));
    }

    public function update(Request $request, int $id)
    {
        $assignment = DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->firstOrFail();
        $data = $this->assignmentData($request);
        $dates = $this->datesFor($request);
        $recurrence = $this->recurrenceData($request);
        $isSeriesEdit = !empty($assignment->RosterSeriesID) || count($dates) > 1 || $recurrence['RepeatMode'] !== 'Once';

        DB::transaction(function () use ($id, $assignment, $data, $dates, $recurrence, $isSeriesEdit) {
            $this->lockScheduleResources([$assignment->RosterPersonID, $data['RosterPersonID']], [$assignment->RosterLocationID, $data['RosterLocationID'] ?? null]);
            $current = DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->lockForUpdate()->firstOrFail();
            foreach (['RosterPersonID', 'RosterLocationID', 'RosterSeriesID'] as $key) {
                if ((string) ($current->$key ?? '') !== (string) ($assignment->$key ?? '')) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['RosterPersonID' => 'This routine changed while it was being edited. Refresh and try again.']);
                }
            }
            if ($assignment->RosterSeriesID) {
                $seriesRows = DB::table('tblRosterAssignment')->where('RosterSeriesID', $assignment->RosterSeriesID)
                    ->lockForUpdate()->get(['RosterPersonID', 'StartTime', 'EndTime']);
                $mixed = $seriesRows->contains(fn ($row) => (string) $row->RosterPersonID !== (string) $current->RosterPersonID
                    || Carbon::parse($row->StartTime)->format('H:i:s') !== Carbon::parse($current->StartTime)->format('H:i:s')
                    || Carbon::parse($row->EndTime)->format('H:i:s') !== Carbon::parse($current->EndTime)->format('H:i:s'));
                if ($mixed) throw \Illuminate\Validation\ValidationException::withMessages(['RosterDate' => 'This routine series contains different faculty or times. Use Bulk Routine Update to change selected dates safely.']);
            }
            foreach ($dates as $date) {
                $candidate = array_merge($data, ['RosterDate' => $date]);
                if ($this->conflicts($candidate, $assignment->RosterSeriesID ? null : $id, $assignment->RosterSeriesID)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['RosterPersonID' => "Time slot is locked on {$date}. This person already has an overlapping duty."]);
                }
                if ($this->roomConflicts($candidate, $assignment->RosterSeriesID ? null : $id, $assignment->RosterSeriesID)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['RosterLocationID' => "Time slot is locked on {$date}. The teacher or room is already booked."]);
                }
            }
            if ($isSeriesEdit) {
                $seriesId = $assignment->RosterSeriesID ?: (string) Str::uuid();
                if ($assignment->RosterSeriesID) {
                    DB::table('tblRosterAssignment')->where('RosterSeriesID', $assignment->RosterSeriesID)->delete();
                } else {
                    DB::table('tblRosterAssignment')->where('RosterAssignmentID', $assignment->RosterAssignmentID)->delete();
                }
                foreach ($dates as $date) {
                    DB::table('tblRosterAssignment')->insert(array_merge($data, $recurrence, [
                        'RosterSeriesID' => $seriesId,
                        'RosterDate' => $date,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]));
                }
            } else {
                DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->update(array_merge($data, ['updated_at' => now()]));
            }
        });
        if ($isSeriesEdit) return redirect()->route('roster.assignments.index', ['month' => Carbon::parse($dates[0])->format('Y-m')])->with('success', 'Entire roster routine updated.');
        return redirect()->route('roster.assignments.index', ['month' => Carbon::parse($data['RosterDate'])->format('Y-m')])->with('success', 'Roster duty updated.');
    }

    public function destroy(int $id)
    {
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->delete();
        return back()->with('success', 'Roster duty removed.');
    }

    private function formData($assignment = null): array
    {
        $selectedAcademicSetup = $assignment?->BatchID
            ? DB::table('tblBatchAcademicSetup')->where('DepartmentID', $assignment->DepartmentID)->where('BatchID', $assignment->BatchID)->first()
            : null;

        return [
            'assignment' => $assignment,
            'missedClasses' => $this->missedClasses($assignment?->MakeupOfRosterAssignmentID),
            'people' => DB::table('tblRosterPerson')->where('Status', 1)->where('CampusRole', '!=', 'Student')->orderBy('PersonName')->get(),
            'shifts' => DB::table('tblRosterShift')->where('Status', 1)->orderBy('StartTime')->get(),
            'locations' => DB::table('tblRosterLocation as l')
                ->leftJoin('tblDevice as d', 'l.DeviceID', '=', 'd.DeviceID')
                ->where('l.Status', 1)
                ->select('l.*', 'd.DeviceName', 'd.Status as DeviceStatus')
                ->orderBy('l.LocationName')
                ->get(),
            'departments' => DB::table('tblDepartment')->orderBy('DepartmentName')->get(),
            'batches' => DB::table('tblBatch')->where('Status', 1)->orderBy('BatchName')->get(),
            'academicSetups' => DB::table('tblBatchAcademicSetup')->get(),
            'sessions' => DB::table('tblSession')->where('Status', 1)->orderByDesc('SessionName')->get(),
            'semesters' => DB::table('tblSemester')->where('Status', 1)->orderBy('SortOrder')->orderBy('SemesterName')->get(),
            'selectedAcademicSetup' => $selectedAcademicSetup,
            'subjects' => DB::table('tblSubject as subject')
                ->leftJoin('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')
                ->leftJoin('tblDepartment as subject_department', 'subject.DepartmentID', '=', 'subject_department.DepartmentID')
                ->select('subject.*', 'section.SubjectSectionName', 'subject_department.DepartmentName as SubjectDepartmentName')
                ->orderBy('subject.SubjectName')->orderBy('section.SubjectSectionName')->get(),
            'subjectGroups' => DB::table('tblSubjectGroup')->where('Status', 1)->orderBy('SubjectGroupName')->get(),
        ];
    }

    private function assignmentData(Request $request): array
    {
        $input = $request->validate([
            'RosterDate' => ['required', 'date'],
            'EndDate' => ['nullable', 'date', 'after_or_equal:RosterDate'],
            'RepeatMode' => ['nullable', Rule::in(['Once', 'Daily', 'Weekly'])],
            'Weekdays' => ['nullable', 'array'],
            'Weekdays.*' => ['integer', 'between:0,6'],
            'RosterPersonID' => ['required', 'exists:tblRosterPerson,RosterPersonID'],
            'ProxyPersonID' => ['nullable', 'exists:tblRosterPerson,RosterPersonID', 'different:RosterPersonID'],
            'RosterShiftID' => ['nullable', 'exists:tblRosterShift,RosterShiftID'],
            'CustomStartTime' => ['nullable', 'date_format:H:i'],
            'CustomEndTime' => ['nullable', 'date_format:H:i'],
            'RosterLocationID' => ['nullable', 'exists:tblRosterLocation,RosterLocationID'],
            'AssignmentType' => ['required', Rule::in(['General Duty', 'Class Duty', 'Makeup Class', 'Rescheduled Class', 'Exam Duty', 'Other'])],
            'MakeupOfRosterAssignmentID' => ['nullable', 'exists:tblRosterAssignment,RosterAssignmentID'],
            'DepartmentID' => ['nullable', 'exists:tblDepartment,DepartmentID'],
            'BatchID' => ['nullable', 'exists:tblBatch,BatchID'],
            'SessionID' => ['nullable', 'exists:tblSession,SessionID'],
            'SemesterID' => ['nullable', 'exists:tblSemester,SemesterID'],
            'SubjectID' => ['nullable', 'exists:tblSubject,SubjectID'],
            'LabGroupMode' => ['nullable', Rule::in(['WholeBatch', 'Group'])],
            'SubjectGroupID' => ['nullable', 'exists:tblSubjectGroup,SubjectGroupID'],
            'Status' => ['required', Rule::in(['Active', 'Cancelled', 'Hold'])],
            'Remarks' => ['nullable', 'max:255'],
        ]);
        if ($input['AssignmentType'] === 'Makeup Class') {
            if (empty($input['MakeupOfRosterAssignmentID'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['MakeupOfRosterAssignmentID' => 'Select the missed class that this makeup class replaces.']);
            }
            if ($request->input('RepeatMode', 'Once') !== 'Once') {
                throw \Illuminate\Validation\ValidationException::withMessages(['RepeatMode' => 'A makeup class can be scheduled once for one missed class.']);
            }
            $missedClass = $this->missedClasses()->firstWhere('RosterAssignmentID', (int) $input['MakeupOfRosterAssignmentID']);
            if (!$missedClass) {
                throw \Illuminate\Validation\ValidationException::withMessages(['MakeupOfRosterAssignmentID' => 'Select a class that was missed by its assigned teacher and has not already received a makeup schedule.']);
            }
            // The original missed class owns the teacher and academic details.
            // Only the new date, time and room may be changed for the makeup.
            $input['RosterPersonID'] = $missedClass['RosterPersonID'];
            $input['DepartmentID'] = $missedClass['DepartmentID'];
            $input['BatchID'] = $missedClass['BatchID'];
            $input['SubjectID'] = $missedClass['SubjectID'];
            $academicSetup = DB::table('tblBatchAcademicSetup')->where('DepartmentID', $input['DepartmentID'])->where('BatchID', $input['BatchID'])->first();
            $input['SessionID'] = $academicSetup?->SessionID;
            $input['SemesterID'] = $academicSetup?->SemesterID;
        } else {
            $input['MakeupOfRosterAssignmentID'] = null;
        }
        if ($this->isAcademicClassType($input['AssignmentType'])) {
            foreach (['DepartmentID' => 'department', 'SessionID' => 'session', 'SemesterID' => 'semester', 'BatchID' => 'batch', 'SubjectID' => 'subject', 'RosterLocationID' => 'room'] as $field => $label) {
                if (empty($input[$field])) throw \Illuminate\Validation\ValidationException::withMessages([$field => "Select the class {$label}."]);
            }
            if (empty($input['CustomStartTime']) || empty($input['CustomEndTime'])) throw \Illuminate\Validation\ValidationException::withMessages(['CustomStartTime' => 'Enter the exact class start and end time.']);
            if (($input['LabGroupMode'] ?? 'WholeBatch') === 'Group') {
                $groupMatches = !empty($input['SubjectGroupID']) && DB::table('tblSubjectGroup')->where('SubjectGroupID', $input['SubjectGroupID'])->where('Status', 1)->where('DepartmentID', $input['DepartmentID'])->where('BatchID', $input['BatchID'])->exists();
                if (!$groupMatches) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['SubjectGroupID' => 'Select an active group for this department and batch.']);
                }
            } else {
                $input['SubjectGroupID'] = null;
            }
            $batchDepartment = DB::table('tblBatch')->where('BatchID', $input['BatchID'])->value('DepartmentID');
            if ((int) $batchDepartment !== (int) $input['DepartmentID']) throw \Illuminate\Validation\ValidationException::withMessages(['BatchID' => 'The batch must belong to the selected department.']);
            DB::table('tblBatchAcademicSetup')->updateOrInsert(
                ['DepartmentID' => $input['DepartmentID'], 'BatchID' => $input['BatchID'], 'SessionID' => $input['SessionID'], 'SemesterID' => $input['SemesterID']],
                ['updated_at' => now(), 'created_at' => now()]
            );
        } elseif ($input['AssignmentType'] === 'Exam Duty') {
            if (empty($input['CustomStartTime']) || empty($input['CustomEndTime'])) throw \Illuminate\Validation\ValidationException::withMessages(['CustomStartTime' => 'Enter the exact exam start and end time.']);
            if (empty($input['RosterLocationID'])) throw \Illuminate\Validation\ValidationException::withMessages(['RosterLocationID' => 'Select the exam room.']);
        } elseif (empty($input['RosterShiftID'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['RosterShiftID' => 'Select a shift template for a general, exam, or other duty.']);
        }
        if (!$this->isAcademicClassType($input['AssignmentType'])) $input['SubjectGroupID'] = null;

        // The attendance terminal belongs to the selected room.  Never trust
        // a device ID posted by the browser for a routine.
        $input['DeviceID'] = null;
        if (!empty($input['RosterLocationID'])) {
            $deviceId = DB::table('tblRosterLocation')->where('RosterLocationID', $input['RosterLocationID'])->value('DeviceID');
            $deviceIsActive = $deviceId && DB::table('tblDevice')->where('DeviceID', $deviceId)->where('Status', 1)->exists();
            if (!$deviceIsActive && $this->requiresAttendanceDevice($input['AssignmentType'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['RosterLocationID' => 'This room has no active ZKT device. Add or activate its device in Room Setup first.']);
            }
            $input['DeviceID'] = $deviceIsActive ? $deviceId : null;
        }
        unset($input['EndDate'], $input['RepeatMode'], $input['Weekdays'], $input['LabGroupMode']);
        $shift = !empty($input['RosterShiftID']) ? DB::table('tblRosterShift')->where('RosterShiftID', $input['RosterShiftID'])->firstOrFail() : null;
        $usesExactTime = in_array($input['AssignmentType'], ['Class Duty', 'Makeup Class', 'Rescheduled Class', 'Exam Duty'], true);
        $customStart = $usesExactTime ? ($input['CustomStartTime'] ?? null) : null;
        $customEnd = $usesExactTime ? ($input['CustomEndTime'] ?? null) : null;
        if ($customStart !== null && $customStart >= $customEnd) {
            throw \Illuminate\Validation\ValidationException::withMessages(['CustomEndTime' => 'End time must be after start time.']);
        }
        unset($input['CustomStartTime'], $input['CustomEndTime']);
        unset($input['SessionID'], $input['SemesterID']);
        $grace = DB::table('tblRosterSetting')->where('id', 1)->firstOrFail();
        return $input + [
            'StartTime' => $customStart ?: $shift->StartTime, 'EndTime' => $customEnd ?: $shift->EndTime,
            'CrossesMidnight' => $customStart ? false : $shift->CrossesMidnight,
            'EntryEarlyMinutes' => $grace->EntryEarlyMinutes, 'EntryLateMinutes' => $grace->EntryLateMinutes,
            'ExitEarlyMinutes' => $grace->ExitEarlyMinutes, 'ExitLateMinutes' => $grace->ExitLateMinutes,
        ];
    }

    /** Missed class duties that may receive one replacement makeup class. */
    private function missedClasses(?int $includeSourceId = null)
    {
        $fromDate = now()->subMonths(6)->toDateString();
        $toDate = now()->toDateString();
        $linkedSourceIds = DB::table('tblRosterAssignment')
            ->whereNotNull('MakeupOfRosterAssignmentID')
            ->pluck('MakeupOfRosterAssignmentID')
            ->map(fn ($id) => (int) $id);
        $rows = app(RosterReportController::class)->attendanceRows($fromDate, $toDate, function ($query) {
            $query->where('ra.AssignmentType', 'Class Duty')
                ->whereNotNull('ra.SubjectID')
                ->whereNotNull('ra.BatchID');
        });

        return $rows
            ->filter(fn ($row) => in_array($row['Status'], ['Absent', 'Late - Absent'], true))
            ->filter(fn ($row) => !$linkedSourceIds->contains((int) $row['RosterAssignmentID']) || (int) $row['RosterAssignmentID'] === $includeSourceId)
            ->sortByDesc(fn ($row) => $row['RosterDate'].' '.$row['StartRaw'])
            ->map(function ($row) {
                $row['RosterDateLabel'] = Carbon::parse($row['RosterDate'])->format('d M Y');
                return $row;
            })
            ->values();
    }

    private function multipleClassData(Request $request): array
    {
        $input = $request->validate([
            'RosterDate' => ['required', 'date'],
            'EndDate' => ['nullable', 'date', 'after_or_equal:RosterDate'],
            'RepeatMode' => ['nullable', Rule::in(['Once', 'Daily', 'Weekly'])],
            'Weekdays' => ['nullable', 'array'],
            'Weekdays.*' => ['integer', 'between:0,6'],
            'Status' => ['required', Rule::in(['Active', 'Cancelled', 'Hold'])],
            'StartTime' => ['required', 'date_format:H:i'],
            'EndTime' => ['required', 'date_format:H:i'],
            'RoutineRows' => ['required', 'array', 'min:1'],
            'RoutineRows.*.DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'RoutineRows.*.BatchID' => ['required', 'exists:tblBatch,BatchID'],
            'RoutineRows.*.SubjectID' => ['required', 'exists:tblSubject,SubjectID'],
            'RoutineRows.*.RosterPersonID' => ['required', 'exists:tblRosterPerson,RosterPersonID'],
            'RoutineRows.*.ProxyPersonID' => ['nullable', 'exists:tblRosterPerson,RosterPersonID'],
            'RoutineRows.*.RosterLocationID' => ['required', 'exists:tblRosterLocation,RosterLocationID'],
            'RoutineRows.*.Remarks' => ['nullable', 'max:255'],
        ]);

        if ($input['StartTime'] >= $input['EndTime']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['EndTime' => 'End time must be after start time.']);
        }

        $rows = [];
        foreach ($input['RoutineRows'] as $index => $row) {
            if (!empty($row['ProxyPersonID']) && $row['ProxyPersonID'] == $row['RosterPersonID']) {
                throw \Illuminate\Validation\ValidationException::withMessages(["RoutineRows.{$index}.ProxyPersonID" => 'The proxy teacher must be different from the teacher.']);
            }
            $departmentId = (int) $row['DepartmentID'];
            if ((int) DB::table('tblBatch')->where('BatchID', $row['BatchID'])->value('DepartmentID') !== $departmentId) {
                throw \Illuminate\Validation\ValidationException::withMessages(["RoutineRows.{$index}.BatchID" => 'The batch must belong to the selected department.']);
            }
            $deviceId = DB::table('tblRosterLocation')->where('RosterLocationID', $row['RosterLocationID'])->value('DeviceID');
            if (!$deviceId || !DB::table('tblDevice')->where('DeviceID', $deviceId)->where('Status', 1)->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(["RoutineRows.{$index}.RosterLocationID" => 'This room has no active ZKT device. Add or activate its device in Room Setup first.']);
            }
            $rows[] = [
                ...$row,
                'DeviceID' => $deviceId,
                'RosterShiftID' => null,
                'AssignmentType' => 'Class Duty',
                'Status' => $input['Status'],
                'StartTime' => $input['StartTime'],
                'EndTime' => $input['EndTime'],
                'CrossesMidnight' => false,
                ...$this->attendanceWindow(),
            ];
        }
        return $rows;
    }

    private function attendanceWindow(): array
    {
        $grace = DB::table('tblRosterSetting')->where('id', 1)->firstOrFail();
        return ['EntryEarlyMinutes' => $grace->EntryEarlyMinutes, 'EntryLateMinutes' => $grace->EntryLateMinutes,
            'ExitEarlyMinutes' => $grace->ExitEarlyMinutes, 'ExitLateMinutes' => $grace->ExitLateMinutes];
    }

    private function lockScheduleResources(array $people, array $rooms): void
    {
        $people = collect($people)->filter()->unique()->sort()->values()->all();
        $rooms = collect($rooms)->filter()->unique()->sort()->values()->all();
        if ($people) DB::table('tblRosterPerson')->whereIn('RosterPersonID', $people)->orderBy('RosterPersonID')->lockForUpdate()->get();
        if ($rooms) DB::table('tblRosterLocation')->whereIn('RosterLocationID', $rooms)->orderBy('RosterLocationID')->lockForUpdate()->get();
    }

    private function datesFor(Request $request): array
    {
        $mode = $request->input('RepeatMode', 'Once');
        $start = Carbon::parse($request->RosterDate)->startOfDay();
        $end = $request->filled('EndDate') ? Carbon::parse($request->EndDate)->startOfDay() : $start->copy();
        if ($mode === 'Once') return [$start->toDateString()];
        if ($mode === 'Weekly' && empty($request->Weekdays)) abort(422, 'Select at least one weekday for a weekly roster.');
        $days = collect($request->input('Weekdays', []))->map(fn ($day) => (int) $day)->all();
        $dates = [];
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            if ($mode === 'Daily' || ($mode === 'Weekly' && in_array($date->dayOfWeek, $days, true))) $dates[] = $date->toDateString();
        }
        return $dates;
    }

    private function recurrenceData(Request $request): array
    {
        $start = Carbon::parse($request->RosterDate)->toDateString();
        $end = $request->filled('EndDate') ? Carbon::parse($request->EndDate)->toDateString() : $start;
        $weekdays = $request->input('RepeatMode', 'Once') === 'Weekly'
            ? collect($request->input('Weekdays', []))->map(fn ($day) => (int) $day)->values()->all()
            : [];

        return [
            'SeriesStartDate' => $start,
            'SeriesEndDate' => $end,
            'RepeatMode' => $request->input('RepeatMode', 'Once'),
            'Weekdays' => $weekdays ? json_encode($weekdays) : null,
        ];
    }

    protected function conflicts(array $data, ?int $ignoreId = null, ?string $ignoreSeriesId = null): bool
    {
        if ($data['Status'] !== 'Active') return false;
        [$candidateStart, $candidateEnd] = $this->times($data);
        $assignmentDate = $data['RosterDate'];
        $existing = DB::table('tblRosterAssignment')->where('RosterPersonID', $data['RosterPersonID'])->where('Status', 'Active')
            // A roster date is a calendar day: 12:00 AM through 11:59 PM.
            // A Sunday duty must not cause a conflict for a Monday duty.
            ->whereDate('RosterDate', $assignmentDate)
            ->when($ignoreId, fn ($q) => $q->where('RosterAssignmentID', '!=', $ignoreId))
            ->when($ignoreSeriesId, fn ($q) => $q->where(function ($seriesQuery) use ($ignoreSeriesId) {
                $seriesQuery->whereNull('RosterSeriesID')->orWhere('RosterSeriesID', '!=', $ignoreSeriesId);
            }))->get();
        foreach ($existing as $row) {
            [$start, $end] = $this->times((array) $row);
            if ($candidateStart->lt($end) && $candidateEnd->gt($start)) return true;
        }

        // A teacher cannot be booked for a generic roster duty while an
        // existing class routine is running. Class routines remain in their
        // own module, but participate in roster conflict validation.
        $person = DB::table('tblRosterPerson')->where('RosterPersonID', $data['RosterPersonID'])->first();
        if ($person?->SourceTeacherID) {
            // tblRoutine stores a weekly template. Match the selected weekday
            // and the candidate's calendar date only.
            $classDate = Carbon::parse($assignmentDate);
            $classes = DB::table('tblRoutine')
                ->where('TeacherID', $person->SourceTeacherID)
                ->where('Status', 1)
                ->where('DayName', $classDate->format('l'))
                ->where(function ($query) use ($assignmentDate) {
                    $query->where(function ($semester) use ($assignmentDate) {
                        $semester->where('SemesterStartDate', '<=', $assignmentDate)
                            ->where('SemesterEndDate', '>=', $assignmentDate);
                    })->orWhere(function ($legacy) use ($assignmentDate) {
                        $legacy->whereNull('SemesterStartDate')
                            ->whereDate('RoutineDate', $assignmentDate);
                    });
                })
                ->get();

            foreach ($classes as $class) {
                $classStart = Carbon::parse($assignmentDate.' '.$class->StartTime);
                $classEnd = Carbon::parse($assignmentDate.' '.$class->EndTime);
                if ($candidateStart->lt($classEnd) && $candidateEnd->gt($classStart)) return true;
            }
        }
        return false;
    }

    protected function roomConflicts(array $data, ?int $ignoreId = null, ?string $ignoreSeriesId = null, array $scheduled = []): bool
    {
        if ($data['Status'] !== 'Active' || empty($data['RosterLocationID'])) return false;

        $existing = DB::table('tblRosterAssignment')
            ->where(function ($q) use ($data) { $q->where('RosterLocationID', $data['RosterLocationID'])->orWhere('RosterPersonID', $data['RosterPersonID']); })
            ->where('Status', 'Active')
            ->whereBetween('RosterDate', [Carbon::parse($data['RosterDate'])->subDay()->toDateString(), Carbon::parse($data['RosterDate'])->addDay()->toDateString()])
            ->when($ignoreId, fn ($q) => $q->where('RosterAssignmentID', '!=', $ignoreId))
            ->when($ignoreSeriesId, fn ($q) => $q->where(function ($seriesQuery) use ($ignoreSeriesId) {
                $seriesQuery->whereNull('RosterSeriesID')->orWhere('RosterSeriesID', '!=', $ignoreSeriesId);
            }))
            ->get();

        return RoutineSlotGuard::conflicts($data, $existing->concat($scheduled));
    }

    private function isAcademicClassType(string $assignmentType): bool
    {
        return in_array($assignmentType, ['Class Duty', 'Makeup Class', 'Rescheduled Class'], true);
    }

    private function requiresAttendanceDevice(string $assignmentType): bool
    {
        return $this->isAcademicClassType($assignmentType) || $assignmentType === 'Exam Duty';
    }

    private function times(array $row): array
    {
        $start = Carbon::parse($row['RosterDate'].' '.$row['StartTime']);
        $end = Carbon::parse($row['RosterDate'].' '.$row['EndTime']);
        // Only an explicitly overnight duty continues onto the next calendar
        // day. A same-day class with an incorrect time value must not block
        // the teacher's following day.
        if ($row['CrossesMidnight']) $end->addDay();
        return [$start, $end];
    }

    private function baseQuery()
    {
        return DB::table('tblRosterAssignment as ra')
            ->join('tblRosterPerson as p', 'ra.RosterPersonID', '=', 'p.RosterPersonID')
            ->leftJoin('tblRosterPerson as proxy', 'ra.ProxyPersonID', '=', 'proxy.RosterPersonID')
            ->leftJoin('tblRosterShift as s', 'ra.RosterShiftID', '=', 's.RosterShiftID')
            ->leftJoin('tblRosterLocation as l', 'ra.RosterLocationID', '=', 'l.RosterLocationID')
            ->leftJoin('tblDevice as d', 'ra.DeviceID', '=', 'd.DeviceID')
            ->leftJoin('tblDepartment as dept', 'ra.DepartmentID', '=', 'dept.DepartmentID')
            ->leftJoin('tblBatch as batch', 'ra.BatchID', '=', 'batch.BatchID')
            ->leftJoin('tblSubject as subject', 'ra.SubjectID', '=', 'subject.SubjectID')
            ->leftJoin('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')
            ->select('ra.*', 'p.PersonName', 'p.RoleName', 'proxy.PersonName as ProxyPersonName', 's.ShiftName', 'l.LocationName', 'd.DeviceName', 'dept.DepartmentName as AcademicDepartmentName', 'batch.BatchName', 'batch.Session as AcademicSession', 'batch.Semester as AcademicSemester', 'subject.Code as SubjectCode', 'subject.SubjectName', 'subject.SubjectSectionID', 'section.SubjectSectionName as SubjectSection');
    }
}
