<?php

namespace App\Http\Controllers;

use App\Support\RoutineSlotGuard;
use App\Support\RoutineConflictCollector;
use App\Support\RoutineConflictException;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class RoutineExcelUpdateController extends Controller
{
    private const HEADERS = ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Subject ID', 'Teacher Name', 'Teacher Short Name', 'Teacher Code', 'Room Number', 'Room ID', 'Level', 'Term', 'Section', 'Group', 'Date', 'Assignment ID', 'Snapshot'];
    private const LEGACY_HEADERS = ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Teacher Name', 'Teacher Short Name', 'Teacher Code', 'Room Number', 'Room ID', 'Level', 'Term', 'Section', 'Group', 'Date', 'Assignment ID', 'Snapshot'];
    private const SUMMARY_HEADERS = ['Day', 'In Time', 'Out Time', 'Subject Code', 'Subject Section', 'Subject ID', 'Teacher Name', 'Teacher Short Name', 'Teacher Code', 'Room Number', 'Room ID', 'Level', 'Term', 'Section', 'Group', 'Batch ID', 'Status', 'Proxy ID', 'Device ID', 'Overnight', 'First Date', 'Last Date', 'Occurrences', 'Missing Weeks', 'Duplicate Dates', 'Remarks', 'Department ID', 'Export From', 'Export To', 'Assignment IDs', 'Snapshot'];
    private const SNAPSHOT = ['RosterAssignmentID', 'RosterDate', 'RosterPersonID', 'ProxyPersonID', 'SubjectID', 'RosterLocationID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID', 'StartTime', 'EndTime', 'CrossesMidnight', 'Status', 'AssignmentType', 'RosterSeriesID', 'updated_at'];

    private function authorizeAccess(Request $request): void
    {
        abort_unless($request->user()?->hasPermission('routine.view') && $request->user()?->hasPermission('routine.edit') && $request->user()?->hasPermission('routine.upload'), 403);
    }

    public function index(Request $request)
    {
        $this->authorizeAccess($request);
        return view('roster.assignments.excel-update', [
            'departments' => DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']),
            'subjects' => DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')->orderBy('s.Code')->get(['s.SubjectID', 's.Code', 's.SubjectName', 'ss.SubjectSectionName']),
            'faculties' => DB::table('tblRosterPerson')->where(fn ($q) => $q->where('CampusRole', '<>', 'Student')->orWhereNull('CampusRole'))->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'EmployeeCode']),
        ]);
    }

    public function exportPage(Request $request)
    {
        abort_unless($request->user()?->hasPermission('routine.view'), 403);
        return view('roster.assignments.excel-export', [
            'departments' => DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']),
            'subjects' => DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')->orderBy('s.Code')->get(['s.SubjectID', 's.Code', 's.SubjectName', 'ss.SubjectSectionName']),
            'faculties' => DB::table('tblRosterPerson')->where(fn ($q) => $q->where('CampusRole', '<>', 'Student')->orWhereNull('CampusRole'))->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'EmployeeCode']),
        ]);
    }

    public function download(Request $request)
    {
        abort_unless($request->user()?->hasPermission('routine.view'), 403);
        $f = $this->filters($request);
        $format = $request->validate(['export_format' => ['nullable', 'in:dated,weekly']])['export_format'] ?? 'dated';
        $rows = DB::table('tblRosterAssignment as r')
            ->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 'r.RosterPersonID')
            ->leftJoin('tblSubject as s', 's.SubjectID', '=', 'r.SubjectID')
            ->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')
            ->leftJoin('tblRosterLocation as l', 'l.RosterLocationID', '=', 'r.RosterLocationID')
            ->leftJoin('tblAcademicSection as a', 'a.AcademicSectionID', '=', 'r.AcademicSectionID')
            ->leftJoin('tblSubjectGroup as g', 'g.SubjectGroupID', '=', 'r.SubjectGroupID')
            ->where('r.AssignmentType', 'Class Duty')->whereIn('r.Status', ['Active', 'Hold'])->whereNull('r.MakeupOfRosterAssignmentID');
        $this->applyFilters($rows, $f, 'r.');
        $rows = $rows->orderBy('r.RosterDate')->orderBy('r.StartTime')->orderBy('r.RosterAssignmentID')
            ->limit(5001)->get(['r.*', 'p.PersonName', 'p.ShortName', 'p.EmployeeCode', 's.Code', 'ss.SubjectSectionName', 'l.LocationName', 'a.AcademicSectionName', 'g.SubjectGroupName']);
        if ($rows->count() > 5000) throw ValidationException::withMessages(['from_date' => 'More than 5,000 routines match. Choose a shorter date range.']);
        if ($rows->isEmpty()) throw ValidationException::withMessages(['from_date' => 'No class routines were found for the selected department and dates.']);
        $data = $format === 'weekly' ? $this->weeklySummary($rows, $f) : [self::HEADERS];
        if ($format === 'dated') foreach ($rows as $r) {
            [$level, $term] = $this->levelAndTerm($r->Remarks);
            $values = [Carbon::parse($r->RosterDate)->format('l'), substr($r->StartTime, 0, 5), substr($r->EndTime, 0, 5), $r->Code, $r->SubjectSectionName, $r->SubjectID, $r->PersonName, $r->ShortName, $r->EmployeeCode, $r->LocationName, $r->RosterLocationID, $level, $term, $r->AcademicSectionName, $r->SubjectGroupName, $r->RosterDate, $r->RosterAssignmentID];
            $values[] = $this->snapshot($r, $values); $data[] = $values;
        }
        return response()->streamDownload(function () use ($data) {
            $file = tempnam(storage_path('app'), 'routine-excel-');
            if ($file === false) throw new \RuntimeException('Could not create the workbook.');
            try { $this->writeWorkbook($file, $data); readfile($file); } finally { if (is_file($file)) unlink($file); }
        }, ($format === 'weekly' ? 'routine-weekly-summary-' : 'routine-update-').$f['from_date'].'-to-'.$f['to_date'].'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
    }

    private function levelAndTerm(?string $remarks): array
    {
        $parts = collect(explode(' | ', $remarks ?? ''));
        $level = $parts->first(fn ($v) => str_starts_with($v, 'Level '));
        $term = $parts->first(fn ($v) => str_starts_with($v, 'Term '));
        return [$level ? substr($level, 6) : '', $term ? substr($term, 5) : ''];
    }

    private function weeklySummary($rows, array $filters): array
    {
        $groups = $rows->groupBy(function ($r) {
            return json_encode([Carbon::parse($r->RosterDate)->dayOfWeek, $r->StartTime, $r->EndTime,
                $r->SubjectID, $r->RosterPersonID, $r->RosterLocationID, $r->DepartmentID, $r->BatchID,
                $r->AcademicSectionID, $r->SubjectGroupID, $r->ProxyPersonID, $r->DeviceID ?? null,
                $r->CrossesMidnight, $r->Status, $r->Remarks], JSON_THROW_ON_ERROR);
        });
        $data = [self::SUMMARY_HEADERS];
        foreach ($groups as $group) {
            $r = $group->first(); [$level, $term] = $this->levelAndTerm($r->Remarks);
            $dates = $group->pluck('RosterDate')->unique()->sort()->values();
            $first = $dates->first(); $last = $dates->last();
            $weeks = (int) floor(Carbon::parse($first)->diffInDays(Carbon::parse($last)) / 7) + 1;
            $displayTime = fn ($time) => substr((string) $time, 5, 3) === ':00' ? substr((string) $time, 0, 5) : (string) $time;
            $values = [Carbon::parse($r->RosterDate)->format('l'), $displayTime($r->StartTime), $displayTime($r->EndTime),
                $r->Code, $r->SubjectSectionName, $r->SubjectID, $r->PersonName, $r->ShortName, $r->EmployeeCode,
                $r->LocationName, $r->RosterLocationID, $level, $term, $r->AcademicSectionName, $r->SubjectGroupName,
                $r->BatchID, $r->Status, $r->ProxyPersonID, $r->DeviceID ?? null, $r->CrossesMidnight ? 'Yes' : 'No',
                $first, $last, $group->count(), max(0, $weeks - $dates->count()), $group->count() - $dates->count(), $r->Remarks,
                $r->DepartmentID, $filters['from_date'], $filters['to_date'], $group->pluck('RosterAssignmentID')->sort()->implode(',')];
            if (strlen((string) $values[29]) > 32000) throw ValidationException::withMessages(['from_date' => 'A weekly group contains too many assignment IDs. Choose a shorter date range.']);
            $values[] = $this->weeklySnapshot($group, $values); $data[] = $values;
        }
        return $data;
    }

    public function isWeeklyWorkbook(array $rows): bool
    {
        return ($rows[0] ?? []) === self::SUMMARY_HEADERS;
    }

    private function weeklySnapshot($rows, array $values): string
    {
        $protected = [];
        foreach ($values as $index => $value) if ($index !== 1 && $index !== 2 && $index !== 30) $protected['cell'.$index] = (string) ($value ?? '');
        $assignments = $rows->sortBy('RosterAssignmentID')->map(function ($row) {
            $data = [];
            foreach (array_merge(self::SNAPSHOT, ['DeviceID', 'Remarks']) as $key) $data[$key] = (string) ($row->$key ?? '');
            return $data;
        })->values()->all();
        return hash_hmac('sha256', json_encode([$protected, $assignments], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function updateFromWeeklyWorkbook(Request $request, array $rows, array $import): mixed
    {
        $this->authorizeAccess($request);
        if (!empty($import['SessionID']) || !empty($import['SemesterID'])) throw ValidationException::withMessages(['routine_file' => 'সাপ্তাহিক update-এ Session ও Semester ফাঁকা রাখুন; পুরোনো তথ্য অপরিবর্তিত থাকবে।']);
        if (count($rows) < 2 || count($rows) > 5001) throw ValidationException::withMessages(['routine_file' => 'Excel-এ ১ থেকে ৫,০০০টি routine row থাকতে হবে।']);
        $selectedFrom = Carbon::parse($import['StartDate'])->toDateString();
        $selectedTo = Carbon::parse($import['EndDate'])->toDateString();
        $groups = []; $allIds = [];
        $headerKey = array_key_first($rows);
        foreach ($rows as $index => $values) {
            if ($index === $headerKey) continue;
            if (!array_filter($values, fn ($value) => trim((string) $value) !== '')) continue;
            $line = $headerKey === 1 ? $index : $index + 1;
            if (count($values) !== count(self::SUMMARY_HEADERS)) throw ValidationException::withMessages(['routine_file' => "Row {$line}: প্রয়োজনীয় column নেই। নতুন করে সাপ্তাহিক Excel download করুন।"]);
            $excelDepartment = trim((string) $values[26]);
            $excelFrom = $this->dateValue($values[27]); $excelTo = $this->dateValue($values[28]);
            if ($excelDepartment !== (string) $import['DepartmentID']) throw ValidationException::withMessages(['routine_file' => "Row {$line}: Excel-এর Department ID {$excelDepartment}, কিন্তু Import page-এ নির্বাচিত Department ID {$import['DepartmentID']}। একই department নির্বাচন করুন; কিছু update হয়নি।"]);
            if ($excelFrom !== $selectedFrom || $excelTo !== $selectedTo) {
                $fromDisplay = $excelFrom ?? mb_substr(trim((string) $values[27]), 0, 50);
                $toDisplay = $excelTo ?? mb_substr(trim((string) $values[28]), 0, 50);
                throw ValidationException::withMessages(['routine_file' => "Row {$line}: Excel-এর date range {$fromDisplay} থেকে {$toDisplay}; Import page-এ নির্বাচন করা হয়েছে {$selectedFrom} থেকে {$selectedTo}। একই date range নির্বাচন করুন; কিছু update হয়নি।"]);
            }
            if (!empty($import['BatchID']) && (string) $values[15] !== (string) $import['BatchID']) throw ValidationException::withMessages(['routine_file' => "Row {$line}: নির্বাচিত Batch Excel-এর Batch-এর সঙ্গে মিলছে না।"]);
            $start = $this->timeValue($values[1]); $end = $this->timeValue($values[2]);
            if (!$start || !$end || $start >= $end) throw ValidationException::withMessages(['routine_file' => "Row {$line}: একই দিনের সঠিক In Time ও Out Time দিন। কিছু update হয়নি।"]);
            if (strcasecmp((string) $values[19], 'Yes') === 0) throw ValidationException::withMessages(['routine_file' => "Row {$line}: রাত পার হওয়া রুটিন এই update-এ সমর্থিত নয়।"]);
            $ids = explode(',', (string) $values[29]);
            if (!$ids || count($ids) > 5000) throw ValidationException::withMessages(['routine_file' => "Row {$line}: Assignment ID তালিকা সঠিক নয়।"]);
            foreach ($ids as $id) {
                if (!ctype_digit($id) || (int) $id < 1 || (string) (int) $id !== $id || isset($allIds[$id])) throw ValidationException::withMessages(['routine_file' => "Row {$line}: Assignment ID সঠিক নয় বা একাধিকবার আছে। কিছু update হয়নি।"]);
                $allIds[$id] = true;
            }
            $groups[] = ['line' => $line, 'values' => $values, 'ids' => $ids, 'start' => $start, 'end' => $end];
        }
        if (!$groups || count($allIds) > 5000) throw ValidationException::withMessages(['routine_file' => 'Excel-এ সর্বোচ্চ ৫,০০০টি dated routine থাকতে পারে।']);
        $current = DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', array_map('intval', array_keys($allIds)))->get()->keyBy('RosterAssignmentID');
        if ($current->count() !== count($allIds)) throw ValidationException::withMessages(['routine_file' => 'Excel-এর এক বা একাধিক Assignment ID আর পাওয়া যাচ্ছে না। নতুন করে export করুন; কিছু update হয়নি।']);
        $dated = [self::HEADERS]; $sourceRows = [];
        foreach ($groups as $group) {
            $source = collect($group['ids'])->map(fn ($id) => $current[(int) $id]);
            foreach ($source as $row) {
                if ((string) $row->DepartmentID !== (string) $import['DepartmentID']
                    || $row->RosterDate < $selectedFrom || $row->RosterDate > $selectedTo
                    || $row->AssignmentType !== 'Class Duty' || !in_array($row->Status, ['Active', 'Hold'], true)
                    || $row->MakeupOfRosterAssignmentID !== null
                    || (!empty($import['BatchID']) && (string) $row->BatchID !== (string) $import['BatchID'])) {
                    throw ValidationException::withMessages(['routine_file' => "Row {$group['line']}: Assignment ID {$row->RosterAssignmentID} নির্বাচিত department, date range বা routine-এর সীমার মধ্যে নেই। কিছু update হয়নি।"]);
                }
                $values = array_merge([Carbon::parse($row->RosterDate)->format('l'), $group['start'], $group['end']], array_slice($group['values'], 3, 12), [$row->RosterDate, $row->RosterAssignmentID]);
                $values[] = $this->snapshot($row, $values);
                $sourceRows[count($dated) + 1] = ['line' => $group['line'], 'id' => $row->RosterAssignmentID];
                $dated[] = $values;
            }
        }
        $path = tempnam(storage_path('app'), 'routine-weekly-');
        if ($path === false) throw ValidationException::withMessages(['routine_file' => 'সাময়িক workbook তৈরি করা যায়নি। কিছু update হয়নি।']);
        try {
            $this->writeWorkbook($path, $dated);
            $file = new \Illuminate\Http\UploadedFile($path, 'routine.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $updateRequest = Request::create('/', 'POST', [], [], ['routine_file' => $file]);
            $updateRequest->setUserResolver(fn () => $request->user());
            if ($request->hasSession()) $updateRequest->setLaravelSession($request->session());
            try {
                $response = $this->upload($updateRequest);
            } catch (RoutineConflictException $e) {
                $message = preg_replace_callback('/\bRow (\d+):/', function ($match) use ($sourceRows) {
                    $source = $sourceRows[(int) $match[1]] ?? null;
                    return $source ? 'Excel Row '.$source['line'].' (Assignment ID '.$source['id'].'):' : $match[0];
                }, $e->getMessage());
                $details = $e->conflicts;
                foreach ($details as &$detail) foreach (['candidate', 'other'] as $side) {
                    $line = $detail[$side]['_line'] ?? null;
                    if ($line && isset($sourceRows[$line])) $detail[$side]['_line'] = $sourceRows[$line]['line'];
                }
                unset($detail);
                throw RoutineConflictException::make($message, $details, $e->totalConflicts);
            } catch (ValidationException $e) {
                $messages = $e->errors(); $remapped = false;
                foreach ($messages as &$errors) foreach ($errors as &$message) {
                    $message = preg_replace_callback('/\bRow (\d+):/', function ($match) use ($sourceRows, &$remapped) {
                        $source = $sourceRows[(int) $match[1]] ?? null;
                        if (!$source) return $match[0];
                        $remapped = true;
                        return 'Excel Row '.$source['line'].' (Assignment ID '.$source['id'].'):';
                    }, $message);
                }
                unset($errors, $message);
                if ($remapped) throw ValidationException::withMessages($messages);
                throw $e;
            }
            foreach (['activity_before', 'activity_after'] as $key) if ($updateRequest->attributes->has($key)) $request->attributes->set($key, $updateRequest->attributes->get($key));
            $response->setTargetUrl(route('roster.assignments.index', ['from_date' => $selectedFrom, 'to_date' => $selectedTo]));
            return $response;
        } finally {
            if (is_file($path)) unlink($path);
        }
    }

    public function upload(Request $request)
    {
        $this->authorizeAccess($request);
        $replacing = $request->boolean('replace_existing');
        $replaceFilters = null;
        if ($replacing) {
            abort_unless($request->user()?->hasPermission('routine.delete'), 403);
            $replaceFilters = $this->filters($request);
            $request->validate(['routine_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120']]);
            $format = strtolower($request->file('routine_file')->getClientOriginalExtension());
            if ($format !== 'xlsx') return $this->replaceFromWeeklyWorkbook($request);
            try { $preview = app(RoutineImportController::class)->readRows($request->file('routine_file')->getRealPath(), 'xlsx', true); }
            catch (\Throwable $e) { throw ValidationException::withMessages(['routine_file' => 'Could not read the workbook. Nothing was deleted.']); }
            if (($preview[1] ?? []) !== self::HEADERS && ($preview[1] ?? []) !== self::LEGACY_HEADERS) return $this->replaceFromWeeklyWorkbook($request);
        }
        $request->validate(['routine_file' => ['required', 'file', 'mimes:xlsx', 'max:5120']]);
        try { $sheet = app(RoutineImportController::class)->readRows($request->file('routine_file')->getRealPath(), 'xlsx', true); }
        catch (\Throwable $e) { throw ValidationException::withMessages(['routine_file' => 'Could not read the workbook. Download a new file and try again.']); }
        $legacy = ($sheet[1] ?? []) === self::LEGACY_HEADERS;
        if (!$legacy && ($sheet[1] ?? []) !== self::HEADERS) throw ValidationException::withMessages(['routine_file' => 'Workbook headings do not match. Use a file downloaded from Routine Excel Upload.']);
        unset($sheet[1]);
        if (!$sheet || count($sheet) > 5000) throw ValidationException::withMessages(['routine_file' => 'The file must contain between 1 and 5,000 rows.']);
        $input = [];
        foreach ($sheet as $number => $cells) {
            if (!array_filter($cells, fn ($v) => trim((string) $v) !== '')) continue;
            $id = trim((string) ($cells[$legacy ? 15 : 16] ?? ''));
            if (!ctype_digit($id) || (int) $id < 1 || strlen(ltrim($id, '0')) > strlen((string) PHP_INT_MAX) || (string) (int) $id !== ltrim($id, '0')) throw ValidationException::withMessages(['routine_file' => "Row {$number}: assignment ID is invalid. Nothing was updated."]);
            $id = (string) (int) $id;
            if (isset($input[$id])) throw ValidationException::withMessages(['routine_file' => "Row {$number}: assignment ID {$id} is repeated. Nothing was updated."]);
            $date = $this->dateValue($cells[$legacy ? 14 : 15] ?? '');
            $start = $this->timeValue($cells[1] ?? ''); $end = $this->timeValue($cells[2] ?? '');
            if (!$date || !$start || !$end || $start >= $end) throw ValidationException::withMessages(['routine_file' => "Row {$number}: enter a valid date and same-day start and end time. Nothing was updated."]);
            if (strcasecmp(trim((string) ($cells[0] ?? '')), Carbon::parse($date)->format('l')) !== 0) throw ValidationException::withMessages(['routine_file' => "Row {$number}: Day must match Date. Nothing was updated."]);
            $input[$id] = ['line' => $number, 'date' => $date, 'start' => $start, 'end' => $end, 'snapshot' => (string) ($cells[$legacy ? 16 : 17] ?? ''), 'cells' => $cells];
        }
        if (!$input) throw ValidationException::withMessages(['routine_file' => 'No routine rows were found.']);
        $ids = array_map('intval', array_keys($input));
        $initial = DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->get();
        if ($initial->count() !== count($ids)) $this->missingRoutines($input, $initial);
        $initialScope = collect();
        if ($replacing) {
            $scope = DB::table('tblRosterAssignment')->where('AssignmentType', 'Class Duty')->whereIn('Status', ['Active', 'Hold'])->whereNull('MakeupOfRosterAssignmentID');
            $this->applyFilters($scope, $replaceFilters);
            $initialScope = $scope->get();
            if ($initialScope->count() > 5000) throw ValidationException::withMessages(['routine_file' => 'More than 5,000 existing routines match. Narrow the filters; nothing was deleted.']);
            $scopeIds = $initialScope->pluck('RosterAssignmentID')->map(fn ($id) => (int) $id)->all();
            foreach ($input as $id => $item) {
                if (!in_array((int) $id, $scopeIds, true)) throw ValidationException::withMessages(['routine_file' => "Row {$item['line']}: assignment #{$id} is outside the selected replacement filters. Nothing was deleted."]);
                if ($item['date'] < $replaceFilters['from_date'] || $item['date'] > $replaceFilters['to_date']) throw ValidationException::withMessages(['routine_file' => "Row {$item['line']}: the new date is outside the selected date range. Nothing was deleted."]);
            }
        }
        $changes = DB::transaction(function () use ($ids, $initial, $input, $legacy, $replacing, $replaceFilters, $initialScope) {
            $teacherIds = $initial->pluck('RosterPersonID')->merge($initialScope->pluck('RosterPersonID'))->filter()->unique()->sort()->values()->all();
            $roomIds = $initial->pluck('RosterLocationID')->merge($initialScope->pluck('RosterLocationID'))->filter()->unique()->sort()->values()->all();
            DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teacherIds)->orderBy('RosterPersonID')->lockForUpdate()->get();
            if ($roomIds) DB::table('tblRosterLocation')->whereIn('RosterLocationID', $roomIds)->orderBy('RosterLocationID')->lockForUpdate()->get();
            $current = DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->orderBy('RosterAssignmentID')->lockForUpdate()->get();
            if ($current->count() !== count($ids)) $this->missingRoutines($input, $current);
            $deleteIds = [];
            if ($replacing) {
                $scope = DB::table('tblRosterAssignment')->where('AssignmentType', 'Class Duty')->whereIn('Status', ['Active', 'Hold'])->whereNull('MakeupOfRosterAssignmentID');
                $this->applyFilters($scope, $replaceFilters);
                $lockedScope = $scope->orderBy('RosterAssignmentID')->lockForUpdate()->get();
                if ($lockedScope->pluck('RosterAssignmentID')->sort()->values()->all() !== $initialScope->pluck('RosterAssignmentID')->sort()->values()->all()) throw ValidationException::withMessages(['routine_file' => 'The replacement scope changed. Try again; nothing was deleted.']);
                $byId = $initialScope->keyBy('RosterAssignmentID');
                foreach ($lockedScope as $row) foreach (self::SNAPSHOT as $field) if ((string) ($byId[$row->RosterAssignmentID]->$field ?? '') !== (string) ($row->$field ?? '')) throw ValidationException::withMessages(['routine_file' => 'A routine in the replacement scope changed. Try again; nothing was deleted.']);
                $deleteIds = array_values(array_diff($lockedScope->pluck('RosterAssignmentID')->map(fn ($id) => (int) $id)->all(), $ids));
                if ($deleteIds) $this->preventReferencedDeletion($deleteIds);
            }
            $plans = []; $changed = [];
            foreach ($current as $r) {
                $item = $input[$r->RosterAssignmentID];
                if (!hash_equals($this->snapshot($r, $item['cells'], $legacy), $item['snapshot'])) throw ValidationException::withMessages(['routine_file' => "Row {$item['line']}: the routine changed since download or a protected column was edited. Download a fresh workbook; nothing was updated."]);
                if ($r->CrossesMidnight) throw ValidationException::withMessages(['routine_file' => "Row {$item['line']}: overnight classes are not supported by this update. Nothing was updated."]);
                $plan = (array) $r; $plan['RosterDate'] = $item['date']; $plan['StartTime'] = $item['start']; $plan['EndTime'] = $item['end'];
                $plan['_line'] = $item['line'];
                $plan['_changed'] = $r->RosterDate !== $item['date'] || substr($r->StartTime, 0, 5) !== $item['start'] || substr($r->EndTime, 0, 5) !== $item['end'];
                $plans[] = $plan;
                if ($plan['_changed']) $changed[] = $plan;
            }
            if (!$changed && !$deleteIds) return ['changes' => [], 'deleted' => []];
            $dates = collect($plans)->pluck('RosterDate')->sort()->values();
            $existing = DB::table('tblRosterAssignment')->where('Status', 'Active')->whereBetween('RosterDate', [Carbon::parse($dates->first())->subDay()->toDateString(), Carbon::parse($dates->last())->addDay()->toDateString()])->where(function ($q) use ($teacherIds, $roomIds) { $q->whereIn('RosterPersonID', $teacherIds); if ($roomIds) $q->orWhereIn('RosterLocationID', $roomIds); })->whereNotIn('RosterAssignmentID', array_merge($ids, $deleteIds))->lockForUpdate()->get()->groupBy('RosterDate');
            $planned = collect($plans)->groupBy('RosterDate');
            $people = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teacherIds)->get(['RosterPersonID', 'SourceTeacherID'])->keyBy('RosterPersonID');
            $conflicts = new RoutineConflictCollector();
            foreach ($replacing ? $plans : $changed as $plan) {
                $others = collect(); $day = Carbon::parse($plan['RosterDate']);
                foreach ([-1, 0, 1] as $offset) { $date = $day->copy()->addDays($offset)->toDateString(); $others = $others->concat($existing->get($date, collect()))->concat($planned->get($date, collect())->filter(fn ($o) => $o['RosterAssignmentID'] != $plan['RosterAssignmentID'])); }
                foreach (RoutineSlotGuard::conflictDetails($plan, $others) as $entry) {
                    $other = $entry['other'];
                    $detail = ' Conflicting routine #'.($other['RosterAssignmentID'] ?? '?').' on '.$other['RosterDate'].' ('.$other['StartTime'].'–'.$other['EndTime'].').';
                    $conflicts->add($plan, $other, $entry['reasons'], "Row {$input[$plan['RosterAssignmentID']]['line']}: routine #{$plan['RosterAssignmentID']} conflicts on {$plan['RosterDate']}.{$detail} Nothing was updated.");
                }
                foreach ($this->legacyConflictRows($plan, $people[$plan['RosterPersonID']]->SourceTeacherID ?? null) as $legacyRow) {
                    $other = ['_legacy'=>true, 'RosterDate'=>$plan['RosterDate'], 'RosterPersonID'=>$plan['RosterPersonID'], 'StartTime'=>$legacyRow->StartTime, 'EndTime'=>$legacyRow->EndTime];
                    $conflicts->add($plan, $other, ['Same faculty', 'Legacy routine'], "Row {$input[$plan['RosterAssignmentID']]['line']}: routine #{$plan['RosterAssignmentID']} conflicts with the teacher's existing legacy routine on {$plan['RosterDate']}. Nothing was updated.");
                }
            }
            $conflicts->throwIfAny();
            if ($deleteIds) DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $deleteIds)->delete();
            $audit = [];
            foreach ($changed as $p) {
                $old = $current->firstWhere('RosterAssignmentID', $p['RosterAssignmentID']);
                $audit[] = ['id' => $p['RosterAssignmentID'], 'old_date' => $old->RosterDate, 'old_start' => $old->StartTime, 'old_end' => $old->EndTime, 'new_date' => $p['RosterDate'], 'new_start' => $p['StartTime'], 'new_end' => $p['EndTime']];
                DB::table('tblRosterAssignment')->where('RosterAssignmentID', $p['RosterAssignmentID'])->update(['RosterDate' => $p['RosterDate'], 'StartTime' => $p['StartTime'], 'EndTime' => $p['EndTime'], 'updated_at' => now()]);
            }
            return ['changes' => $audit, 'deleted' => $deleteIds];
        }, 3);
        $request->attributes->set('activity_before', ['deleted_assignment_ids' => $changes['deleted'], 'filters' => $replaceFilters]);
        $request->attributes->set('activity_after', ['updated_count' => count($changes['changes']), 'deleted_count' => count($changes['deleted']), 'changes' => $changes['changes']]);
        return redirect()->route('roster.assignments.excel.index')->with('success', count($changes['changes']).' routine assignment(s) updated; '.count($changes['deleted']).' omitted routine(s) deleted.');
    }

    public function filters(Request $request): array
    {
        return $request->validate([
            'department_id' => ['required', 'integer', 'exists:tblDepartment,DepartmentID'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'subject_id' => ['nullable', 'integer', 'exists:tblSubject,SubjectID'],
            'faculty_id' => ['nullable', 'integer', 'exists:tblRosterPerson,RosterPersonID'],
            'day' => ['nullable', 'integer', 'between:0,6'],
        ]);
    }

    public function applyFilters($query, array $f, string $prefix = ''): void
    {
        $query->where($prefix.'DepartmentID', $f['department_id'])->whereBetween($prefix.'RosterDate', [$f['from_date'], $f['to_date']]);
        if (filled($f['subject_id'] ?? null)) $query->where($prefix.'SubjectID', $f['subject_id']);
        if (filled($f['faculty_id'] ?? null)) $query->where($prefix.'RosterPersonID', $f['faculty_id']);
        if (isset($f['day']) && $f['day'] !== '') {
            if (DB::getDriverName() === 'sqlite') $query->whereRaw("CAST(strftime('%w', {$prefix}RosterDate) AS INTEGER) = ?", [(int) $f['day']]);
            else $query->whereRaw("DAYOFWEEK({$prefix}RosterDate) = ?", [(int) $f['day'] + 1]);
        }
    }

    private function replaceFromWeeklyWorkbook(Request $request)
    {
        abort_unless($request->user()?->hasPermission('routine.delete'), 403);
        $f = $this->filters($request);
        $request->validate(['routine_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120']]);
        $importer = app(RoutineImportController::class);
        try {
            $rows = $importer->readRows($request->file('routine_file')->getRealPath(), $request->file('routine_file')->getClientOriginalExtension());
            if ($this->isWeeklyWorkbook($rows)) throw new \RuntimeException('সাপ্তাহিক export দিয়ে delete/replace করা যায় না। সময় update করতে Import Routine page ব্যবহার করুন।');
            $headers = array_map(fn ($value) => strtolower(trim((string) $value)), $rows[0] ?? []);
            if (in_array('assignment id', $headers, true)) throw new \RuntimeException('Replacement requires the weekly Import Routine template, not the dated Routine Excel Update workbook.');
            $routines = $importer->resolveRows($rows, (int) $f['department_id'], null, $f['from_date'], $f['to_date']);
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['routine_file' => $e->getMessage().' Nothing was deleted or imported.']);
        }
        if (!$routines) throw ValidationException::withMessages(['routine_file' => 'The workbook contains no routines. Nothing was deleted.']);
        foreach ($routines as $row) {
            $start = Carbon::parse($f['from_date']);
            $firstOccurrence = $start->copy()->addDays(((int) $row['weekday'] - $start->dayOfWeek + 7) % 7);
            if ($firstOccurrence->toDateString() > $f['to_date']) throw ValidationException::withMessages(['routine_file' => "Row {$row['line']}: this day does not occur in the selected date range. Nothing was deleted or imported."]);
            if ((filled($f['subject_id'] ?? null) && (int) $row['subject']->SubjectID !== (int) $f['subject_id'])
                || (filled($f['faculty_id'] ?? null) && (int) $row['teacher']->RosterPersonID !== (int) $f['faculty_id'])
                || (isset($f['day']) && $f['day'] !== '' && (int) $row['weekday'] !== (int) $f['day'])) {
                throw ValidationException::withMessages(['routine_file' => "Row {$row['line']} does not match the selected subject, faculty or day filter. Nothing was deleted or imported."]);
            }
        }
        $initialQuery = DB::table('tblRosterAssignment')->where('AssignmentType', 'Class Duty')->whereIn('Status', ['Active', 'Hold'])->whereNull('MakeupOfRosterAssignmentID');
        $this->applyFilters($initialQuery, $f);
        $initial = $initialQuery->get();
        if ($initial->count() > 5000) throw ValidationException::withMessages(['routine_file' => 'More than 5,000 existing routines match. Use a narrower date range. Nothing was deleted.']);
        $request->merge(['DepartmentID' => $f['department_id'], 'StartDate' => $f['from_date'], 'EndDate' => $f['to_date'], 'BatchID' => null, 'SessionID' => null, 'SemesterID' => null]);
        $result = DB::transaction(function () use ($request, $f, $initial, $routines, $importer) {
            $teacherIds = $initial->pluck('RosterPersonID')->merge(collect($routines)->map(fn ($r) => $r['teacher']->RosterPersonID))->filter()->unique()->sort()->values()->all();
            $roomIds = $initial->pluck('RosterLocationID')->merge(collect($routines)->map(fn ($r) => $r['room']->RosterLocationID))->filter()->unique()->sort()->values()->all();
            DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teacherIds)->orderBy('RosterPersonID')->lockForUpdate()->get();
            if ($roomIds) DB::table('tblRosterLocation')->whereIn('RosterLocationID', $roomIds)->orderBy('RosterLocationID')->lockForUpdate()->get();
            $scope = DB::table('tblRosterAssignment')->where('AssignmentType', 'Class Duty')->whereIn('Status', ['Active', 'Hold'])->whereNull('MakeupOfRosterAssignmentID');
            $this->applyFilters($scope, $f);
            $current = $scope->orderBy('RosterAssignmentID')->lockForUpdate()->get();
            if ($current->pluck('RosterAssignmentID')->sort()->values()->all() !== $initial->pluck('RosterAssignmentID')->sort()->values()->all()) throw ValidationException::withMessages(['routine_file' => 'The selected routines changed while replacing them. Try again; nothing was deleted.']);
            foreach ($current as $row) {
                $old = $initial->firstWhere('RosterAssignmentID', $row->RosterAssignmentID);
                foreach (self::SNAPSHOT as $field) if ((string) ($old->$field ?? '') !== (string) ($row->$field ?? '')) throw ValidationException::withMessages(['routine_file' => 'A selected routine changed while replacing it. Try again; nothing was deleted.']);
            }
            $ids = $current->pluck('RosterAssignmentID')->all();
            if ($ids) {
                $this->preventReferencedDeletion($ids);
                DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->delete();
            }
            $importer->store($request, true);
            $newScope = DB::table('tblRosterAssignment')->where('AssignmentType', 'Class Duty')->whereIn('Status', ['Active', 'Hold'])->whereNull('MakeupOfRosterAssignmentID');
            $this->applyFilters($newScope, $f);
            return ['deleted' => count($ids), 'created' => $newScope->count(), 'old_ids' => $ids];
        }, 3);
        $request->attributes->set('activity_before', ['replaced_assignment_ids' => $result['old_ids'], 'filters' => $f]);
        $request->attributes->set('activity_after', ['deleted_count' => $result['deleted'], 'created_count' => $result['created'], 'filters' => $f]);
        return redirect()->route('roster.assignments.excel.index')->with('success', "Replacement completed: {$result['deleted']} previous routine(s) deleted and {$result['created']} routine(s) imported.");
    }

    public function preventReferencedDeletion(array $ids): void
    {
        // Even SET NULL or CASCADE references must not silently damage related data.
        if (DB::table('tblRosterAssignment')->whereIn('MakeupOfRosterAssignmentID', $ids)->exists()) throw ValidationException::withMessages(['routine_file' => 'Existing routines are linked to makeup classes. Nothing was deleted or imported; review the linked classes first.']);
        $schema = DB::getSchemaBuilder();
        foreach ($schema->getTables() as $table) {
            $name = $table['name'];
            foreach ($schema->getForeignKeys($name) as $foreign) {
                if (strcasecmp($foreign['foreign_table'] ?? '', 'tblRosterAssignment') !== 0) continue;
                if (count($foreign['columns'] ?? []) !== 1 || count($foreign['foreign_columns'] ?? []) !== 1 || strcasecmp($foreign['foreign_columns'][0], 'RosterAssignmentID') !== 0) {
                    throw ValidationException::withMessages(['routine_file' => 'A related record uses an unsupported foreign key. Nothing was deleted; contact an administrator.']);
                }
                if (DB::table($name)->whereIn($foreign['columns'][0], $ids)->exists()) throw ValidationException::withMessages(['routine_file' => "Existing routines are referenced by {$name}. Nothing was deleted or imported; review the related records first."]);
            }
        }
    }

    private function snapshot(object $r, array $cells, bool $legacy = false): string
    {
        $data = []; foreach (self::SNAPSHOT as $key) $data[$key] = (string) ($r->$key ?? '');
        foreach (range(3, $legacy ? 13 : 14) as $column) $data['cell'.$column] = (string) ($cells[$column] ?? '');
        return hash_hmac('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    private function missingRoutines(array $input, $found): never
    {
        $foundIds = $found->pluck('RosterAssignmentID')->mapWithKeys(fn ($id) => [(string) $id => true])->all();
        $missing = [];
        foreach ($input as $id => $item) if (!isset($foundIds[(string) $id])) $missing[] = 'Row '.$item['line'].' (Assignment ID '.$id.')';
        $examples = implode(', ', array_slice($missing, 0, 10));
        $more = count($missing) > 10 ? ' and '.(count($missing) - 10).' more' : '';
        throw ValidationException::withMessages(['routine_file' => 'These routines were not found in the current database: '.$examples.$more.'. Nothing was updated. Confirm you are using the database where the workbook was downloaded, then download a fresh workbook.']);
    }

    private function timeValue($value): ?string
    {
        $value = trim((string) $value);
        if (is_numeric($value) && (float) $value >= 0 && (float) $value < 1) return gmdate('H:i', (int) round((float) $value * 86400));
        if (!preg_match('/^(?:[01]?\d|2[0-3]):[0-5]\d(?::00)?$/', $value)) return null;
        return sprintf('%02d:%02d', ...array_slice(array_map('intval', explode(':', $value)), 0, 2));
    }

    private function dateValue($value): ?string
    {
        $value = trim((string) $value);
        if (is_numeric($value) && (float) $value > 1 && (float) $value < 100000) return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        try { $date = Carbon::createFromFormat('!Y-m-d', $value); return $date && $date->format('Y-m-d') === $value ? $value : null; } catch (\Throwable $e) { return null; }
    }

    private function legacyConflictRows(array $row, $sourceTeacherId)
    {
        if (!$sourceTeacherId || $row['Status'] !== 'Active') return collect();
        return DB::table('tblRoutine')->where('TeacherID', $sourceTeacherId)->where('Status', 1)->where('DayName', Carbon::parse($row['RosterDate'])->format('l'))->where(function ($q) use ($row) { $q->where(fn ($s) => $s->where('SemesterStartDate', '<=', $row['RosterDate'])->where('SemesterEndDate', '>=', $row['RosterDate']))->orWhere(fn ($s) => $s->whereNull('SemesterStartDate')->whereDate('RoutineDate', $row['RosterDate'])); })->where('StartTime', '<', $row['EndTime'])->where('EndTime', '>', $row['StartTime'])->get(['StartTime', 'EndTime']);
    }

    private function writeWorkbook(string $path, array $rows): void
    {
        $zip = new ZipArchive(); if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('Cannot create Excel file.');
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Routine Update" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF17365D"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $xml = ''; foreach ($rows as $i => $row) { $n = $i + 1; $xml .= '<row r="'.$n.'">'; foreach ($row as $j => $value) { $text = htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) ($value ?? '')) ?? '', ENT_XML1 | ENT_QUOTES, 'UTF-8'); $xml .= '<c r="'.$this->columnName($j + 1).$n.'" t="inlineStr" s="'.($i === 0 ? 1 : 0).'"><is><t xml:space="preserve">'.$text.'</t></is></c>'; } $xml .= '</row>'; }
        $lastColumn = $this->columnName(count($rows[0]));
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="'.count($rows[0]).'" width="22" customWidth="1"/></cols><sheetData>'.$xml.'</sheetData><autoFilter ref="A1:'.$lastColumn.count($rows).'"/></worksheet>');
        $zip->close();
    }

    private function columnName(int $number): string
    {
        $name = '';
        while ($number > 0) { $number--; $name = chr(65 + ($number % 26)).$name; $number = intdiv($number, 26); }
        return $name;
    }
}
