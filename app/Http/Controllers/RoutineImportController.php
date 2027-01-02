<?php

namespace App\Http\Controllers;

use App\Support\DailyPunches;
use App\Support\RoutineSlotGuard;
use App\Support\RoutineConflictCollector;
use App\Support\RoutineConflictException;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class RoutineImportController extends Controller
{
    private function rememberConflicts(Request $request, RoutineConflictException $exception): void
    {
        $user = $request->user();
        if (!$request->hasSession() || !$user || !method_exists($user, 'getAuthIdentifier')) return;
        try {
            $token = Str::random(48);
            if (Cache::store('file')->put('routine-import-conflicts:'.$token, ['user_id' => (string) $user->getAuthIdentifier(), 'items' => $exception->conflicts, 'total' => $exception->totalConflicts], now()->addMinutes(30))) {
                $request->session()->flash('routine_conflict_token', $token);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function conflicts(Request $request, string $token)
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token), 404);
        $report = Cache::store('file')->get('routine-import-conflicts:'.$token);
        abort_unless($report && (string) $request->user()->getAuthIdentifier() === $report['user_id'], 404);
        $records = collect($report['items'])->flatMap(fn ($item) => [$item['candidate'], $item['other']]);
        $teachers = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $records->pluck('RosterPersonID')->filter()->unique()->all())->pluck('PersonName', 'RosterPersonID');
        $subjects = DB::table('tblSubject')->whereIn('SubjectID', $records->pluck('SubjectID')->filter()->unique()->all())->pluck('Code', 'SubjectID');
        $rooms = DB::table('tblRosterLocation')->whereIn('RosterLocationID', $records->pluck('RosterLocationID')->filter()->unique()->all())->pluck('LocationName', 'RosterLocationID');
        $departments = DB::table('tblDepartment')->whereIn('DepartmentID', $records->pluck('DepartmentID')->filter()->unique()->all())->pluck('DepartmentName', 'DepartmentID');
        return view('roster.assignments.import-conflicts', compact('report', 'teachers', 'subjects', 'rooms', 'departments'));
    }
    public function create()
    {
        return view('roster.assignments.import', [
            'departments' => DB::table('tblDepartment')->orderBy('DepartmentName')->get(),
            'batches' => DB::table('tblBatch')->where('Status', 1)->orderBy('Session')->orderBy('BatchName')->get(),
            'sessions' => DB::table('tblSession')->where('Status', 1)->orderByDesc('SessionName')->get(),
            'semesters' => DB::table('tblSemester')->where('Status', 1)->orderBy('SortOrder')->orderBy('SemesterName')->get(),
        ]);
    }

    public function template()
    {
        $groups = DB::table('tblSubjectGroup as g')
            ->leftJoin('tblDepartment as d', 'g.DepartmentID', '=', 'd.DepartmentID')
            ->leftJoin('tblBatch as b', 'g.BatchID', '=', 'b.BatchID')
            ->where('g.Status', 1)->orderBy('g.SubjectGroupName')
            ->get(['g.SubjectGroupID', 'g.SubjectGroupName', 'd.DepartmentName', 'b.BatchName']);
        $sections = DB::table('tblAcademicSection as s')
            ->leftJoin('tblDepartment as d', 's.DepartmentID', '=', 'd.DepartmentID')
            ->leftJoin('tblBatch as b', 's.BatchID', '=', 'b.BatchID')
            ->where('s.Status', 1)->orderBy('s.AcademicSectionName')
            ->get(['s.AcademicSectionID', 's.AcademicSectionName', 'd.DepartmentName', 'b.BatchName']);
        $template = public_path('templates/routine-import-template.xlsx');
        $teachers = DB::table('tblRosterPerson')
            ->where('Status', 1)
            ->whereNotNull('EmployeeCode')
            ->where('EmployeeCode', '<>', '')
            ->orderBy('PersonName')
            ->orderBy('EmployeeCode')
            ->get(['PersonName', 'ShortName', 'EmployeeCode']);
        $subjects = DB::table('tblSubject as subject')
            ->leftJoin('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')
            ->leftJoin('tblDepartment as department', 'subject.DepartmentID', '=', 'department.DepartmentID')
            ->orderBy('subject.Code')
            ->orderBy('section.SubjectSectionName')
            ->get(['subject.SubjectID', 'subject.Code', 'subject.SubjectName', 'section.SubjectSectionName', 'department.DepartmentName']);
        $subjectSections = DB::table('tblSubjectSection')->where('Status', 1)
            ->orderBy('SubjectSectionName')->get(['SubjectSectionID', 'SubjectSectionName']);
        $rooms = DB::table('tblRosterLocation')
            ->where('Status', 1)
            ->orderBy('LocationName')
            ->get(['RosterLocationID', 'LocationName']);

        return response()->streamDownload(function () use ($template, $teachers, $subjects, $rooms, $groups, $sections, $subjectSections) {
            $temporaryTemplate = tempnam(storage_path('app'), 'routine-template-');

            try {
                if ($temporaryTemplate === false || !copy($template, $temporaryTemplate)) {
                    throw new \RuntimeException('The Excel template could not be prepared.');
                }

                $this->refreshLookupWorksheets($temporaryTemplate, $teachers->all(), $subjects->all(), $rooms->all(), $groups->all(), $sections->all(), $subjectSections->all());
                readfile($temporaryTemplate);
            } finally {
                if ($temporaryTemplate && file_exists($temporaryTemplate)) {
                    unlink($temporaryTemplate);
                }
            }
        }, 'routine-import-template.xlsx', [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }

    /** Refreshes the live dropdown lookup sheets before the Excel template is downloaded. */
    private function refreshLookupWorksheets(string $path, array $teachers, array $subjects, array $rooms, array $groups, array $sections, array $subjectSections): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Excel template downloads need the PHP ZIP extension.');
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('The Excel template could not be opened.');
        }

        try {
            if ($zip->getFromName('xl/worksheets/sheet1.xml') === false) {
                throw new \RuntimeException('The Excel template is missing a required worksheet.');
            }
            $workbook = $zip->getFromName('xl/workbook.xml');
            $relationships = $zip->getFromName('xl/_rels/workbook.xml.rels');
            $types = $zip->getFromName('[Content_Types].xml');
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            if ($workbook === false || $relationships === false || $types === false || $sheet === false) {
                throw new \RuntimeException('The Excel template is missing workbook metadata.');
            }
            $workbook = str_replace('</x:sheets>', '<x:sheet name="Groups" sheetId="6" r:id="rIdRoutineGroups" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/><x:sheet name="Sections" sheetId="7" r:id="rIdRoutineSections" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/></x:sheets>', $workbook, $workbookChanges);
            if (!str_contains($workbook, '<x:calcPr')) {
                $workbook = str_replace('</x:workbook>', '<x:calcPr calcMode="auto" fullCalcOnLoad="1" forceFullCalc="1"/></x:workbook>', $workbook);
            }
            $relationships = str_replace('</Relationships>', '<Relationship Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/sheet6.xml" Id="rIdRoutineGroups"/><Relationship Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="/xl/worksheets/sheet7.xml" Id="rIdRoutineSections"/></Relationships>', $relationships, $relationshipChanges);
            $types = str_replace('</Types>', '<Override PartName="/xl/worksheets/sheet6.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet7.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>', $types, $typeChanges);
            // A section name can belong to several departments or batches.
            // Keep every reference record, but show each name once in the dropdown.
            $sectionNames = collect($sections)->map(fn ($section) => trim((string) $section->AcademicSectionName))
                ->filter(fn ($name) => $name !== '')
                ->unique(fn ($name) => mb_strtolower($name, 'UTF-8'))->values()->all();
            $lastSectionRow = max(2, count($sectionNames) + 1);
            $sheet = str_replace('Lists!$E$2:$E$10', 'Sections!$E$2:$E$'.$lastSectionRow, $sheet, $sectionValidationChanges);
            $lastSubjectSectionRow = max(2, count($subjectSections) + 1);
            $sheet = str_replace('Subjects!$B$2:$B$1000', 'Subjects!$F$2:$F$'.$lastSubjectSectionRow, $sheet, $subjectSectionValidationChanges);
            $lastGroupRow = max(2, count($groups) + 1);
            $lastSubjectRow = max(2, count($subjects) + 1);
            $changedRows = 0;
            $sheet = preg_replace_callback('/<x:row r="(\d+)"[^>]*>.*?<\/x:row>/s', function ($match) use ($lastSubjectRow, &$changedRows) {
                $number = (int) $match[1];
                if ($number === 1) {
                    $changedRows++;
                    return str_replace('</x:row>', '<x:c r="P1" s="6" t="inlineStr"><x:is><x:t>Subject ID</x:t></x:is></x:c></x:row>', $match[0]);
                }
                if ($number > 501) return $match[0];
                $key = 'UPPER(SUBSTITUTE(D'.$number.'," ",""))&"|"&UPPER(TRIM(E'.$number.'))';
                $range = 'Subjects!$D$2:$D$'.$lastSubjectRow;
                $formula = 'IFERROR(IF(SUMPRODUCT(--('.$range.'='.$key.'))=1,INDEX(Subjects!$E$2:$E$'.$lastSubjectRow.',MATCH(1,INDEX(('.$range.'='.$key.')*1,0),0)),""),"")';
                $changedRows++;
                return str_replace('</x:row>', '<x:c r="P'.$number.'" s="11" t="str"><x:f>'.htmlspecialchars($formula, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</x:f><x:v /></x:c></x:row>', $match[0]);
            }, $sheet);
            if ($sheet === null || $changedRows !== 501) throw new \RuntimeException('The Excel template subject ID column could not be prepared.');
            $sheet = str_replace('</x:cols>', '<x:col min="16" max="16" width="16" customWidth="1"/></x:cols>', $sheet);
            $sheet = str_replace('A1:O501', 'A1:P501', $sheet);
            // The workbook's original reference ranges end at row 1000.
            // Expand them when the live lists grow beyond that limit.
            foreach (['Teachers' => count($teachers), 'Subjects' => count($subjects), 'Rooms' => count($rooms)] as $name => $count) {
                $lastRow = max(1000, $count + 1);
                if ($lastRow > 1000) {
                    $sheet = str_replace($name.'!$A$2:$A$1000', $name.'!$A$2:$A$'.$lastRow, $sheet);
                    $sheet = str_replace($name.'!$B$2:$B$1000', $name.'!$B$2:$B$'.$lastRow, $sheet);
                    $sheet = str_replace($name.'!$A$2:$C$1000', $name.'!$A$2:$C$'.$lastRow, $sheet);
                }
            }
            // Names alone are not necessarily unique. Do not silently fill in
            // the first matching teacher's code when two people share a name.
            $lastTeacherRow = max(1000, count($teachers) + 1);
            $sheet = preg_replace_callback('/IF\(F(\d+)&lt;&gt;"",VLOOKUP\(F\1,Teachers!\$A\$2:\$C\$\d+,([23]),FALSE\),""\)/',
                fn ($match) => 'IF(AND(F'.$match[1].'&lt;&gt;"",COUNTIF(Teachers!$A$2:$A$'.$lastTeacherRow.',F'.$match[1].')=1),VLOOKUP(F'.$match[1].',Teachers!$A$2:$C$'.$lastTeacherRow.','.$match[2].',FALSE),"")', $sheet);
            if ($sheet === null) throw new \RuntimeException('The Excel template teacher formulas could not be prepared.');
            $validation = '<x:dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="N2:N501"><x:formula1>Groups!$A$2:$A$'.$lastGroupRow.'</x:formula1></x:dataValidation>';
            $sheet = str_replace('</x:dataValidations>', $validation.'</x:dataValidations>', $sheet, $validationChanges);
            $sheet = str_replace('<x:dataValidations count="9">', '<x:dataValidations count="10">', $sheet, $countChanges);
            if (!$workbookChanges || !$relationshipChanges || !$typeChanges || !$validationChanges || !$countChanges || !$sectionValidationChanges || !$subjectSectionValidationChanges) {
                throw new \RuntimeException('The Excel template structure is not supported.');
            }
            $sheet = $this->moveSubjectIdAfterSection($sheet);
            $zip->addFromString('xl/workbook.xml', $workbook);
            $zip->addFromString('xl/_rels/workbook.xml.rels', $relationships);
            $zip->addFromString('[Content_Types].xml', $types);
            $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
            $zip->addFromString('xl/worksheets/sheet6.xml', $this->lookupWorksheetXml(
                ['Group', 'Group ID', 'Department', 'Batch'],
                array_map(fn ($group) => [$group->SubjectGroupName, (string) $group->SubjectGroupID, $group->DepartmentName ?? '', $group->BatchName ?? ''], $groups),
                [28, 18, 35, 22]
            ));
            $sectionRows = array_map(fn ($section) => [$section->AcademicSectionName, (string) $section->AcademicSectionID, $section->DepartmentName ?? '', $section->BatchName ?? ''], $sections);
            foreach ($sectionNames as $index => $name) $sectionRows[$index][] = $name;
            $zip->addFromString('xl/worksheets/sheet7.xml', $this->lookupWorksheetXml(
                ['Section', 'Section ID', 'Department', 'Batch', 'Dropdown sections'],
                $sectionRows,
                [28, 18, 35, 22, 28]
            ));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->lookupWorksheetXml(
                ['Teacher Name', 'Short Name', 'Teacher Code'],
                array_map(fn ($teacher) => [$teacher->PersonName, $teacher->ShortName, $teacher->EmployeeCode], $teachers),
                [35, 18, 18]
            ));
            $subjectRows = array_map(fn ($subject) => [(string) $subject->Code, $subject->SubjectSectionName, $subject->DepartmentName,
                    mb_strtoupper(preg_replace('/\s+/u', '', (string) $subject->Code), 'UTF-8').'|'.mb_strtoupper(trim((string) $subject->SubjectSectionName), 'UTF-8'),
                    (string) $subject->SubjectID], $subjects);
            foreach ($subjectSections as $index => $subjectSection) {
                if (!isset($subjectRows[$index])) $subjectRows[$index] = array_fill(0, 5, '');
                $subjectRows[$index][] = $subjectSection->SubjectSectionName;
                $subjectRows[$index][] = (string) $subjectSection->SubjectSectionID;
            }
            $zip->addFromString('xl/worksheets/sheet3.xml', $this->lookupWorksheetXml(
                ['Subject Code', 'Subject Section', 'Subject Department', 'Code and Section Key', 'Subject ID', 'Available Subject Sections', 'Subject Section ID'],
                $subjectRows,
                [22, 24, 35, 35, 16, 26, 20]
            ));
            $zip->addFromString('xl/worksheets/sheet4.xml', $this->lookupWorksheetXml(
                ['Room ID', 'Room Number'],
                array_map(fn ($room) => [(string) $room->RosterLocationID, $room->LocationName], $rooms),
                [14, 24]
            ));
        } finally {
            $zip->close();
        }
    }

    /** Keep Subject Code, Subject Section and the calculated ID together. */
    private function moveSubjectIdAfterSection(string $xml): string
    {
        $document = new \DOMDocument();
        if (!$document->loadXML($xml, LIBXML_NONET)) throw new \RuntimeException('The Excel template worksheet is invalid.');
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('x', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $map = static function (string $column): string {
            if ($column === 'P') return 'F';
            if ($column >= 'F' && $column <= 'O') return chr(ord($column) + 1);
            return $column;
        };
        foreach ($xpath->query('//x:sheetData/x:row') as $row) {
            $cells = iterator_to_array($xpath->query('./x:c', $row));
            foreach ($cells as $cell) {
                $cell->setAttribute('r', preg_replace_callback('/^([A-Z])(\d+)$/', fn ($m) => $map($m[1]).$m[2], $cell->getAttribute('r')));
                foreach ($xpath->query('./x:f', $cell) as $formula) {
                    $updated = preg_replace_callback('/(?<![A-Za-z0-9_$!.])([F-P])(\d+)\b/', fn ($m) => $map($m[1]).$m[2], $formula->textContent);
                    while ($formula->firstChild) $formula->removeChild($formula->firstChild);
                    $formula->appendChild($document->createTextNode($updated));
                }
            }
            usort($cells, fn ($a, $b) => ord($a->getAttribute('r')[0]) <=> ord($b->getAttribute('r')[0]));
            foreach ($cells as $cell) $row->appendChild($cell);
        }
        foreach ($xpath->query('//x:dataValidation[@sqref]') as $validation) {
            $validation->setAttribute('sqref', preg_replace_callback('/\b([A-P])(\d+)\b/', fn ($m) => $map($m[1]).$m[2], $validation->getAttribute('sqref')));
        }
        $columns = iterator_to_array($xpath->query('//x:cols/x:col'));
        foreach ($columns as $column) {
            $number = (int) $column->getAttribute('min');
            if ((int) $column->getAttribute('max') !== $number || $number < 1 || $number > 16) throw new \RuntimeException('The Excel template column layout is not supported.');
            $newNumber = ord($map(chr(64 + $number))) - 64;
            $column->setAttribute('min', (string) $newNumber);
            $column->setAttribute('max', (string) $newNumber);
        }
        usort($columns, fn ($a, $b) => (int) $a->getAttribute('min') <=> (int) $b->getAttribute('min'));
        $parent = $xpath->query('//x:cols')->item(0);
        foreach ($columns as $column) $parent->appendChild($column);
        return $document->saveXML();
    }

    private function lookupWorksheetXml(array $headers, array $rows, array $widths): string
    {
        $rowCount = max(2, count($rows) + 1);
        $data = [$this->lookupWorksheetRow(1, $headers, 6)];
        foreach ($rows ?: [array_fill(0, count($headers), '')] as $index => $row) {
            $data[] = $this->lookupWorksheetRow($index + 2, $row, 9);
        }
        $columns = '';
        foreach ($widths as $index => $width) {
            $column = $index + 1;
            $columns .= '<col min="'.$column.'" max="'.$column.'" width="'.$width.'" customWidth="1"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<dimension ref="A1:'.chr(64 + count($headers)).$rowCount.'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/><cols>'.$columns.'</cols><sheetData>'.implode('', $data).'</sheetData>'
            .'<pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';
    }

    private function lookupWorksheetRow(int $rowNumber, array $values, int $style): string
    {
        $cells = '';
        foreach ($values as $index => $rawValue) {
            $column = chr(65 + $index);
            $value = (string) ($rawValue ?? '');
            $cells .= '<c r="'.$column.$rowNumber.'" s="'.$style.'" t="inlineStr"><is><t'
                .(preg_match('/^\s|\s$/u', $value) ? ' xml:space="preserve"' : '')
                .'>'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
        }

        return '<row r="'.$rowNumber.'" spans="1:'.count($values).'">'.$cells.'</row>';
    }

    public function store(Request $request, bool $throwErrors = false)
    {
        $input = $request->validate([
            'DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'BatchID' => ['nullable', 'required_with:SessionID,SemesterID', 'exists:tblBatch,BatchID'],
            'SessionID' => ['nullable', 'required_with:SemesterID', 'exists:tblSession,SessionID'],
            'SemesterID' => ['nullable', 'required_with:SessionID', 'exists:tblSemester,SemesterID'],
            'StartDate' => ['required', 'date'],
            'EndDate' => ['required', 'date', 'after_or_equal:StartDate'],
            'routine_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120'],
        ]);
        $input += ['BatchID' => null, 'SessionID' => null, 'SemesterID' => null];
        foreach (['BatchID', 'SessionID', 'SemesterID'] as $field) if ($input[$field] === '') $input[$field] = null;
        $batch = !empty($input['BatchID']) ? DB::table('tblBatch')->where('BatchID', $input['BatchID'])->first() : null;
        if ($batch && (int) $batch->DepartmentID !== (int) $input['DepartmentID']) {
            if ($throwErrors) throw \Illuminate\Validation\ValidationException::withMessages(['BatchID' => 'Select a batch that belongs to the selected department.']);
            return back()->withInput()->withErrors(['BatchID' => 'Select a batch that belongs to the selected department.']);
        }

        try {
            $rows = $this->readRows($request->file('routine_file')->getPathname(), $request->file('routine_file')->getClientOriginalExtension());
        } catch (\RuntimeException $exception) {
            if ($throwErrors) throw \Illuminate\Validation\ValidationException::withMessages(['routine_file' => $exception->getMessage()]);
            return back()->withInput()->withErrors(['routine_file' => $exception->getMessage()]);
        }
        if (app(RoutineExcelUpdateController::class)->isWeeklyWorkbook($rows)) {
            $numberedRows = $this->readRows($request->file('routine_file')->getPathname(), $request->file('routine_file')->getClientOriginalExtension(), true);
            try {
                return app(RoutineExcelUpdateController::class)->updateFromWeeklyWorkbook($request, $numberedRows, $input);
            } catch (RoutineConflictException $exception) {
                $this->rememberConflicts($request, $exception);
                throw $exception;
            }
        }
        try {
            $routines = $this->resolveRows($rows, (int) $input['DepartmentID'], $batch ? (int) $batch->BatchID : null, $input['StartDate'], $input['EndDate']);
        } catch (\RuntimeException $exception) {
            if ($throwErrors) throw \Illuminate\Validation\ValidationException::withMessages(['routine_file' => $exception->getMessage()]);
            return back()->withInput()->withErrors(['routine_file' => $exception->getMessage()]);
        }

        $settings = DB::table('tblRosterSetting')->where('id', 1)->firstOrFail();
        try {
        $counts = DB::transaction(function () use ($routines, $input, $settings) {
            // Lock teachers in a stable order so concurrent imports for
            // different batches cannot both insert the same teacher's class.
            $teacherIds = collect($routines)->map(fn ($routine) => $routine['teacher']->RosterPersonID)->unique()->sort()->values()->all();
            DB::table('tblRosterPerson')->whereIn('RosterPersonID', $teacherIds)->orderBy('RosterPersonID')->lockForUpdate()->get();
            $roomIds = collect($routines)->map(fn ($routine) => $routine['room']->RosterLocationID)->unique()->sort()->values()->all();
            DB::table('tblRosterLocation')->whereIn('RosterLocationID', $roomIds)->orderBy('RosterLocationID')->lockForUpdate()->get();
            $seen = [];
            $seenTeacherSlots = [];
            $matches = [];
            $seenAssignments = [];
            $planned = [];
            $conflicts = new RoutineConflictCollector();
            foreach ($routines as $routine) {
                foreach ($this->occurrences($input['StartDate'], $input['EndDate'], $routine['weekday']) as $date) {
                    $candidate = [
                        'RosterDate' => $date, 'RosterPersonID' => $routine['teacher']->RosterPersonID,
                        'RosterLocationID' => $routine['room']->RosterLocationID, 'SubjectID' => $routine['subject']->SubjectID,
                        'DepartmentID' => $input['DepartmentID'], 'BatchID' => $input['BatchID'],
                        'AcademicSectionID' => $routine['section']?->AcademicSectionID, 'SubjectGroupID' => $routine['group']?->SubjectGroupID,
                        'StartTime' => $routine['start'], 'EndTime' => $routine['end'], 'CrossesMidnight' => false,
                        'AssignmentType' => 'Class Duty', 'Status' => 'Active', '_line' => $routine['line'],
                    ];
                    $fingerprint = json_encode([$date, $routine['teacher']->RosterPersonID, $routine['subject']->SubjectID, $routine['room']->RosterLocationID, $input['DepartmentID'], $input['BatchID'], $routine['section']?->AcademicSectionID, $routine['group']?->SubjectGroupID, $routine['start'], $routine['end']]);
                    if (isset($seen[$fingerprint])) {
                        $conflicts->add($candidate, $seen[$fingerprint], ['Duplicate class in workbook'], "Row {$routine['line']}: this teacher, subject, room and time are repeated for the same class on {$date}. No routines were imported.");
                        continue;
                    }
                    $seen[$fingerprint] = $candidate;
                    $teacherSlot = json_encode([$date, $routine['teacher']->RosterPersonID, $routine['subject']->SubjectID, $routine['start'], $routine['end']]);
                    if (isset($seenTeacherSlots[$teacherSlot])) {
                        $conflicts->add($candidate, $seenTeacherSlots[$teacherSlot], ['Same faculty', 'Repeated subject and time'], "Row {$routine['line']}: this teacher and subject are repeated at the same time on {$date}. No routines were imported.");
                        continue;
                    }
                    $seenTeacherSlots[$teacherSlot] = $candidate;
                    $candidates = DB::table('tblRosterAssignment')->where('RosterDate', $date)
                        ->where('RosterPersonID', $routine['teacher']->RosterPersonID)->where('SubjectID', $routine['subject']->SubjectID)
                        ->where('DepartmentID', $input['DepartmentID'])->where('BatchID', $input['BatchID'])
                        ->where('AcademicSectionID', $routine['section']?->AcademicSectionID)->where('SubjectGroupID', $routine['group']?->SubjectGroupID)
                        ->where('AssignmentType', 'Class Duty')->where('Status', '<>', 'Cancelled')->lockForUpdate()->get();
                    $sameRoom = $candidates->where('RosterLocationID', $routine['room']->RosterLocationID);
                    $exact = $sameRoom->filter(fn ($row) => Carbon::parse($row->StartTime)->format('H:i:s') === $routine['start'].':00' && Carbon::parse($row->EndTime)->format('H:i:s') === $routine['end'].':00');
                    // Time is part of a class's identity. A different time may
                    // be another class, so never move an existing row by guess.
                    $possible = $exact;
                    if ($possible->count() > 1) {
                        foreach ($possible as $other) $conflicts->add($candidate, (array) $other, ['Multiple matching existing classes'], "Row {$routine['line']}: multiple existing classes could match on {$date}. Resolve the ambiguity before importing. No routines were imported.");
                        continue;
                    }
                    $matchedId = $possible->first()?->RosterAssignmentID;
                    if ($matchedId && $possible->first()->CrossesMidnight) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['routine_file' => "Row {$routine['line']}: this existing overnight duty cannot be changed by the daytime routine import. No routines were imported."]);
                    }
                    if ($matchedId && isset($seenAssignments[$matchedId])) {
                        $conflicts->add($candidate, $seenAssignments[$matchedId], ['Multiple rows target the same assignment'], "Row {$routine['line']}: multiple rows would update the same class on {$date}. No routines were imported.");
                        continue;
                    }
                    // Preserve the existing duplicate protection across audiences and departments.
                    $audienceConflicts = DB::table('tblRosterAssignment')->where('RosterDate', $date)->where('RosterPersonID', $routine['teacher']->RosterPersonID)
                        ->where('SubjectID', $routine['subject']->SubjectID)->whereTime('StartTime', $routine['start'].':00')->whereTime('EndTime', $routine['end'].':00')
                        ->when($matchedId, fn ($q) => $q->where('RosterAssignmentID', '<>', $matchedId))
                        ->where('AssignmentType', 'Class Duty')->where('Status', '<>', 'Cancelled')->get();
                    if ($audienceConflicts->isNotEmpty()) {
                        foreach ($audienceConflicts as $other) $conflicts->add($candidate, (array) $other, ['Same faculty', 'Different department or student audience'], "Row {$routine['line']}: Time slot is locked on {$date}; a class at this time already exists with different department, batch, section or group. No routines were imported.");
                        continue;
                    }
                    if ($matchedId) $seenAssignments[$matchedId] = $candidate;
                    $matches[$fingerprint] = $matchedId;
                    $candidate['Status'] = $possible->first()?->Status ?? 'Active';
                    $candidate['RosterAssignmentID'] = $matchedId;
                    $planned[] = $candidate;
                }
            }
            // Compare the final planned state with unchanged bookings. Excluding
            // exact existing rows avoids treating an unchanged row as a conflict.
            $existingByDate = DB::table('tblRosterAssignment')->where('Status', 'Active')
                ->whereBetween('RosterDate', [Carbon::parse($input['StartDate'])->subDay()->toDateString(), Carbon::parse($input['EndDate'])->addDay()->toDateString()])
                ->where(function ($q) use ($teacherIds, $roomIds) { $q->whereIn('RosterPersonID', $teacherIds)->orWhereIn('RosterLocationID', $roomIds); })
                ->when($seenAssignments, fn ($q) => $q->whereNotIn('RosterAssignmentID', array_keys($seenAssignments)))
                ->lockForUpdate()->get()->groupBy('RosterDate');
            $plannedByDate = collect($planned)->groupBy('RosterDate');
            foreach ($planned as $index => $candidate) {
                $day = Carbon::parse($candidate['RosterDate']);
                $otherRows = collect();
                foreach ([-1, 0, 1] as $offset) {
                    $key = $day->copy()->addDays($offset)->toDateString();
                    $otherRows = $otherRows->concat($existingByDate->get($key, collect()))
                        ->concat($plannedByDate->get($key, collect())->filter(fn ($other) => $other !== $candidate));
                }
                foreach (RoutineSlotGuard::conflictDetails($candidate, $otherRows) as $detail) $conflicts->add($candidate, $detail['other'], $detail['reasons'], "Row {$candidate['_line']}: Time slot is locked on {$candidate['RosterDate']}. The teacher or room is already booked; only two teachers may share an identical class. No routines were imported.");
            }
            $conflicts->throwIfAny();
            if (!empty($input['BatchID']) && !empty($input['SessionID']) && !empty($input['SemesterID'])) DB::table('tblBatchAcademicSetup')->updateOrInsert(
                ['DepartmentID' => $input['DepartmentID'], 'BatchID' => $input['BatchID'], 'SessionID' => $input['SessionID'], 'SemesterID' => $input['SemesterID']],
                ['updated_at' => now(), 'created_at' => now()]
            );
            $batch = [];
            $added = 0;
            $unchanged = 0;
            foreach ($routines as $routine) {
                $seriesId = (string) Str::uuid();
                foreach ($this->occurrences($input['StartDate'], $input['EndDate'], $routine['weekday']) as $date) {
                    $fingerprint = json_encode([$date, $routine['teacher']->RosterPersonID, $routine['subject']->SubjectID, $routine['room']->RosterLocationID, $input['DepartmentID'], $input['BatchID'], $routine['section']?->AcademicSectionID, $routine['group']?->SubjectGroupID, $routine['start'], $routine['end']]);
                    $matchedId = $matches[$fingerprint];
                    if ($matchedId) {
                        $unchanged++;
                        continue;
                    }
                    $batch[] = [
                        'RosterSeriesID' => $seriesId, 'RosterDate' => $date, 'SeriesStartDate' => $input['StartDate'], 'SeriesEndDate' => $input['EndDate'],
                        'RepeatMode' => 'Weekly', 'Weekdays' => json_encode([$routine['weekday']]), 'RosterPersonID' => $routine['teacher']->RosterPersonID,
                        'ProxyPersonID' => null, 'RosterShiftID' => null, 'RosterLocationID' => $routine['room']->RosterLocationID, 'DeviceID' => $routine['room']->DeviceID,
                        'AssignmentType' => 'Class Duty', 'DepartmentID' => $input['DepartmentID'], 'BatchID' => $input['BatchID'], 'SubjectID' => $routine['subject']->SubjectID,
                        'SubjectGroupID' => $routine['group']?->SubjectGroupID, 'AcademicSectionID' => $routine['section']?->AcademicSectionID,
                        'StartTime' => $routine['start'], 'EndTime' => $routine['end'], 'CrossesMidnight' => false,
                        'EntryEarlyMinutes' => $settings->EntryEarlyMinutes, 'EntryLateMinutes' => $settings->EntryLateMinutes,
                        'ExitEarlyMinutes' => $settings->ExitEarlyMinutes, 'ExitLateMinutes' => $settings->ExitLateMinutes,
                        'Status' => 'Active', 'Remarks' => $routine['remarks'], 'created_at' => now(), 'updated_at' => now(),
                    ];
                    $added++;

                    if (count($batch) === 500) {
                        DB::table('tblRosterAssignment')->insert($batch);
                        $batch = [];
                    }
                }
            }

            if ($batch) {
                DB::table('tblRosterAssignment')->insert($batch);
            }
            return ['added' => $added, 'unchanged' => $unchanged];
        });
        } catch (RoutineConflictException $exception) {
            if (!$throwErrors) $this->rememberConflicts($request, $exception);
            throw $exception;
        } catch (QueryException $exception) {
            if ($throwErrors) throw $exception;
            report($exception);
            return back()->withInput()->withErrors(['routine_file' => 'The database could not save the routine. Check the selected department, batch, teacher, subject and room, or contact the administrator.']);
        }

        return redirect()->route($request->user()->hasPermission('routine.view') ? 'roster.assignments.index' : 'roster.assignments.import.create', $request->user()->hasPermission('routine.view') ? ['month' => Carbon::parse($input['StartDate'])->format('Y-m')] : [])
            ->with('success', $counts['added'].' class assignment(s) added; '.$counts['unchanged'].' exact existing assignment(s) left unchanged'.($batch ? ' for '.$batch->BatchName : '').'.');
    }

    public function resolveRows(array $rows, int $departmentId, ?int $batchId, string $startDate, string $endDate): array
    {
        $required = ['day', 'in time', 'out time', 'subject code', 'teacher code', 'room number'];
        if (!$rows) throw new \RuntimeException('The Excel file has no data rows.');
        $headerRow = null;
        foreach ($rows as $index => $row) {
            $headers = array_map(fn ($value) => $this->normalizeHeader($value), $row);
            if (!array_diff($required, $headers)) { $headerRow = $index; break; }
        }
        if ($headerRow === null) throw new \RuntimeException('Use columns: Day, In Time, Out Time, Subject Code, Teacher Code, and Room Number. Subject Section, Level, Term, Section, Group, and Remarks are optional.');
        $headers = array_map(fn ($value) => $this->normalizeHeader($value), $rows[$headerRow]);
        $rows = array_slice($rows, $headerRow + 1);

        // A biometric identity must identify exactly one person, including
        // inactive records and IDs that differ only by leading zeroes.
        $biometricOwners = [];
        foreach (DB::table('tblRosterPerson')->whereNotNull('ZKUserID')->get(['RosterPersonID', 'ZKUserID']) as $person) {
            $key = DailyPunches::biometricKey($person->ZKUserID);
            if ($key !== null) $biometricOwners[$key][] = (int) $person->RosterPersonID;
        }
        $result = [];
        foreach ($rows as $index => $row) {
            if (!array_filter($row, fn ($value) => $value !== null && $value !== '')) continue;
            $line = $index + $headerRow + 2;
            $data = array_combine($headers, array_slice(array_pad($row, count($headers), ''), 0, count($headers)));
            $weekday = $this->weekday($data['day'] ?? '');
            $start = $this->time($data['in time'] ?? ''); $end = $this->time($data['out time'] ?? '');
            if ($weekday === null || !$start || !$end || $start >= $end) throw new \RuntimeException("Row {$line}: provide a valid day and start/end time.");
            $subjectCode = trim((string) ($data['subject code'] ?? '')); $subjectSection = trim((string) ($data['subject section'] ?? '')); $groupName = trim((string) ($data['group'] ?? '')); $teacherCode = trim((string) ($data['teacher code'] ?? '')); $roomNumber = trim((string) ($data['room number'] ?? '')); $roomId = trim((string) ($data['room id'] ?? ''));
            $subjectId = trim((string) ($data['subject id'] ?? ''));
            $subjectSelection = trim((string) ($data['subject selection'] ?? ''));
            if ($subjectSelection !== '' && $subjectId === '') throw new \RuntimeException("Row {$line}: Subject ID was not calculated. Open the file in Excel, recalculate, and save it before uploading.");
            if ($subjectId !== '' && (!ctype_digit($subjectId) || (int) $subjectId < 1)) throw new \RuntimeException("Row {$line}: Subject ID is invalid.");
            $normalizedSubjectCode = strtoupper(preg_replace('/\s+/', '', ltrim($subjectCode, '*')));

            $subjectQuery = DB::table('tblSubject as subject')
                ->leftJoin('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')
                ->select('subject.*', 'section.SubjectSectionName');
            if ($subjectId !== '') {
                $subjectQuery->where('subject.SubjectID', (int) $subjectId);
            } elseif (ctype_digit($normalizedSubjectCode)) {
                // Excel commonly converts 04211209 to 4211209.  Compare both
                // values numerically, without changing the stored subject code.
                $normalizedSubjectCode = ltrim($normalizedSubjectCode, '0') ?: '0';
                $subjectQuery->whereRaw(
                    "TRIM(LEADING '0' FROM REPLACE(UPPER(TRIM(subject.Code)), ' ', '')) = ?",
                    [$normalizedSubjectCode]
                );
            } else {
                $subjectQuery->whereRaw("REPLACE(UPPER(TRIM(subject.Code)), ' ', '') = ?", [$normalizedSubjectCode]);
            }
            $subjects = $subjectQuery->get();
            if ($subjects->isEmpty()) {
                if ($subjectId !== '') throw new \RuntimeException("Row {$line}: Subject ID '{$subjectId}' was not found in this database. Download a new template and select the subject again.");
                throw new \RuntimeException("Row {$line}: subject code '{$subjectCode}' was not found in any department. Add the subject or select it from a newly downloaded template.");
            }
            // A blank section imposes no section filter; an ambiguous code must
            // still be disambiguated by a section or an explicit subject ID.
            $matches = $subjectId !== '' || $subjectSection === '' ? $subjects : $subjects->filter(fn ($candidate) => strcasecmp(trim((string) $candidate->SubjectSectionName), $subjectSection) === 0);
            if ($subjectId === '' && $subjectSection === '' && $matches->count() > 1) throw new \RuntimeException("Row {$line}: subject code '{$subjectCode}' matches multiple subjects. Provide the appropriate Subject Section or Subject ID.");
            if ($matches->isEmpty()) throw new \RuntimeException("Row {$line}: subject code '{$subjectCode}' has no section named '{$subjectSection}'.");
            if ($matches->count() > 1) throw new \RuntimeException("Row {$line}: subject code '{$subjectCode}' and section '{$subjectSection}' match multiple subjects. Resolve the duplicate subject records before importing.");
            $subject = $matches->first();
            $teacherCodes = array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/u', $teacherCode)), fn ($code) => $code !== ''));
            if (!$teacherCodes) throw new \RuntimeException("Row {$line}: at least one Teacher Code is required.");
            if (count(array_unique(array_map('mb_strtolower', $teacherCodes))) !== count($teacherCodes)) throw new \RuntimeException("Row {$line}: a Teacher Code is repeated in this row.");
            $teacherNames = array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) ($data['teacher name'] ?? ''))), fn ($name) => $name !== ''));
            if (count($teacherNames) > 1 && count($teacherNames) !== count($teacherCodes)) throw new \RuntimeException("Row {$line}: enter one Teacher Code for each teacher name, separated by a new line or comma.");
            $roomQuery = DB::table('tblRosterLocation as l')
                ->leftJoin('tblDevice as d', function ($join) {
                    $join->on('l.DeviceID', '=', 'd.DeviceID')->where('d.Status', 1);
                })
                ->where('l.Status', 1)
                ->select('l.RosterLocationID', 'd.DeviceID');
            if ($roomId !== '') $roomQuery->where('l.RosterLocationID', $roomId);
            else $roomQuery->whereRaw("REPLACE(REPLACE(REPLACE(UPPER(l.LocationName), 'ROOM', ''), '-', ''), ' ', '') = ?", [strtoupper(str_replace([' ', '-'], '', $roomNumber))]);
            $room = $roomQuery->first();
            $sectionName = trim((string) ($data['section'] ?? ''));
            $section = null;
            if ($sectionName !== '') {
                if ($batchId === null) throw new \RuntimeException("Row {$line}: select a Batch before specifying a student Section.");
                $section = DB::table('tblAcademicSection')->where('Status', 1)->where('DepartmentID', $departmentId)->where('BatchID', $batchId)->whereRaw('LOWER(AcademicSectionName) = ?', [strtolower($sectionName)])->first();
                if (!$section) throw new \RuntimeException("Row {$line}: section '{$sectionName}' was not found or is inactive for the selected department and batch.");
            }
            $group = null;
            if ($groupName !== '') {
                if ($batchId === null) throw new \RuntimeException("Row {$line}: select a Batch before specifying a student Group.");
                $group = DB::table('tblSubjectGroup')->where('Status', 1)->where('DepartmentID', $departmentId)->where('BatchID', $batchId)->whereRaw('LOWER(SubjectGroupName) = ?', [strtolower($groupName)])->first();
                if (!$group) throw new \RuntimeException("Row {$line}: group '{$groupName}' was not found or is inactive.");
            }
            if (!$room) throw new \RuntimeException("Row {$line}: room '{$roomNumber}' was not found or is inactive.");
            if (!$room->DeviceID) throw new \RuntimeException("Row {$line}: room '{$roomNumber}' has no active attendance device.");
            $remarks = array_filter([
                trim((string) ($data['remarks'] ?? '')),
                filled($data['level'] ?? null) ? 'Level '.trim((string) $data['level']) : null,
                filled($data['term'] ?? null) ? 'Term '.trim((string) $data['term']) : null,
            ]);
            foreach ($teacherCodes as $teacherIndex => $code) {
                $teachers = DB::table('tblRosterPerson')->where('Status', 1)->where('EmployeeCode', $code)->get();
                if ($teachers->isEmpty()) throw new \RuntimeException("Row {$line}: teacher code '{$code}' was not found or is inactive.");
                if ($teachers->count() > 1) throw new \RuntimeException("Row {$line}: teacher code '{$code}' matches multiple active employees.");
                $teacher = $teachers->first();
                if (count($teacherNames) > 1 && mb_strtolower(preg_replace('/\s+/u', ' ', $teacherNames[$teacherIndex])) !== mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $teacher->PersonName)))) throw new \RuntimeException("Row {$line}: teacher name '{$teacherNames[$teacherIndex]}' does not match teacher code '{$code}'. Check their order and spelling.");
                $biometricId = DailyPunches::biometricKey($teacher->ZKUserID);
                if ($biometricId === null || $biometricId === '0' || strlen($biometricId) > 18) throw new \RuntimeException("Row {$line}: teacher code '{$code}' must have a valid numeric ZKT user ID before importing a routine.");
                if (count($biometricOwners[$biometricId] ?? []) !== 1) throw new \RuntimeException("Row {$line}: the teacher's ZKT user ID is assigned to multiple people. Resolve the duplicate before importing a routine.");
                $result[] = ['line' => $line, 'weekday' => $weekday, 'start' => $start, 'end' => $end, 'subject' => $subject, 'section' => $section, 'group' => $group, 'teacher' => $teacher, 'room' => $room, 'remarks' => $remarks ? implode(' | ', $remarks) : null];
            }
        }
        return $result;
    }

    private function normalizeHeader(mixed $value): string
    {
        return strtolower(trim(preg_replace('/\s*\*\s*$/u', '', trim((string) $value))));
    }

    private function occurrences(string $startDate, string $endDate, int $weekday): array
    {
        $start = Carbon::parse($startDate)->startOfDay(); $end = Carbon::parse($endDate)->endOfDay();
        $dates = []; for ($date = $start; $date->lte($end); $date->addDay()) if ($date->dayOfWeek === $weekday) $dates[] = $date->toDateString();
        return $dates;
    }

    private function weekday(string $value): ?int
    {
        return ['sun' => 0, 'sunday' => 0, 'mon' => 1, 'monday' => 1, 'tue' => 2, 'tuesday' => 2, 'wed' => 3, 'wednesday' => 3, 'thu' => 4, 'thursday' => 4, 'fri' => 5, 'friday' => 5, 'sat' => 6, 'saturday' => 6][strtolower(trim($value))] ?? null;
    }

    private function time(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '') return null;
        if (is_numeric($value) && (float) $value >= 0 && (float) $value < 1) return Carbon::createFromTimestamp((int) round((float) $value * 86400), 'UTC')->format('H:i');
        try { return Carbon::parse(trim((string) $value))->format('H:i'); } catch (\Throwable) { return null; }
    }

    public function readRows(string $path, string $extension, bool $preserveRowNumbers = false): array
    {
        if (strtolower($extension) === 'csv') return array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES));
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Excel imports need the PHP ZIP extension. Upload a CSV file instead.');
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('The uploaded Excel file could not be read.');

        $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $shared = [];
        if ($xml = $zip->getFromName('xl/sharedStrings.xml')) {
            $sharedXml = simplexml_load_string($xml);
            if ($sharedXml !== false) {
                foreach ($sharedXml->children($namespace)->si ?? [] as $item) {
                    $shared[] = $this->xlsxText($item, $namespace);
                }
            }
        }

        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if (!$sheetXml) throw new \RuntimeException('The Excel file must contain data on its first worksheet.');
        $sheet = simplexml_load_string($sheetXml);
        if ($sheet === false) throw new \RuntimeException('The first worksheet in the uploaded Excel file is invalid.');

        $sheetData = $sheet->children($namespace)->sheetData;
        $rows = [];
        foreach ($sheetData->row ?? [] as $sheetRow) {
            $row = [];
            foreach ($sheetRow->c ?? [] as $cell) {
                $attributes = $cell->attributes();
                $column = preg_replace('/\d+/', '', (string) $attributes['r']);
                $index = 0;
                foreach (str_split($column) as $letter) $index = $index * 26 + (ord($letter) - 64);

                $cellData = $cell->children($namespace);
                $type = (string) $attributes['t'];
                $rawValue = (string) $cellData->v;
                $row[$index - 1] = match ($type) {
                    's' => $shared[(int) $rawValue] ?? '',
                    'inlineStr' => isset($cellData->is) ? $this->xlsxText($cellData->is, $namespace) : '',
                    default => $rawValue,
                };
            }
            $values = $row ? array_values(array_replace(array_fill(0, max(array_keys($row)) + 1, ''), $row)) : [];
            $rowNumber = (int) $sheetRow->attributes()['r'];
            if ($preserveRowNumbers && $rowNumber > 0) $rows[$rowNumber] = $values;
            else $rows[] = $values;
        }
        return $rows;
    }

    private function xlsxText(\SimpleXMLElement $node, string $namespace): string
    {
        $node->registerXPathNamespace('xlsx', $namespace);
        return implode('', array_map('strval', $node->xpath('.//xlsx:t') ?: []));
    }
}
