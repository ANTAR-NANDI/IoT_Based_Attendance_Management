<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubjectImportController extends Controller
{
    public function create()
    {
        return view('subjects.import');
    }

    public function template()
    {
        $departments = DB::table('tblDepartment')->where('Status', 1)->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentCode', 'DepartmentName']);
        $sections = DB::table('tblSubjectSection')->where('Status', 1)->orderBy('SubjectSectionName')->get(['SubjectSectionName']);
        $path = tempnam(storage_path('app'), 'subject-import-');
        if ($path === false) throw new \RuntimeException('The Excel template could not be prepared.');
        try {
            $this->createWorkbook($path, $departments->all(), $sections->all());
            return response()->streamDownload(function () use ($path) {
                try { readfile($path); } finally { if (file_exists($path)) unlink($path); }
            }, 'subject-import-template.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ]);
        } catch (\Throwable $exception) {
            if (file_exists($path)) unlink($path);
            throw $exception;
        }
    }

    public function store(Request $request)
    {
        $request->validate(['subject_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120']]);
        try {
            $rows = $this->readRows($request->file('subject_file')->getPathname(), $request->file('subject_file')->getClientOriginalExtension());
            [$subjects, $skippedRows] = $this->resolveRows($rows);
        } catch (\RuntimeException $exception) {
            return back()->withInput()->withErrors(['subject_file' => $exception->getMessage()]);
        }

        $imported = 0;
        $updated = 0;
        try {
        DB::transaction(function () use ($subjects, &$skippedRows, &$imported, &$updated) {
            // Serialize subject imports across departments because the duplicate
            // identity is the subject code and section, regardless of department.
            DB::table('tblDepartment')->orderBy('DepartmentID')->lockForUpdate()->get();
            foreach ($subjects as $subject) {
                $line = $subject['_line'];
                unset($subject['_line']);
                $existing = DB::table('tblSubject as subject')
                    ->leftJoin('tblSubjectSection as section', 'section.SubjectSectionID', '=', 'subject.SubjectSectionID')
                    ->whereRaw('LOWER(TRIM(subject.Code)) = ?', [Str::lower($subject['Code'])]);
                if ($subject['Section'] === '') $existing->whereNull('subject.SubjectSectionID');
                else $existing->whereRaw('LOWER(TRIM(section.SubjectSectionName)) = ?', [Str::lower($subject['Section'])]);
                $matches = $existing->select('subject.SubjectID', 'subject.DepartmentID')->limit(2)->get();
                if ($matches->count() > 1) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['subject_file' => "Row {$line}: this Subject Code and Section match multiple existing subjects. Resolve the duplicates before importing. No records were saved."]);
                }
                if ($matches->count() === 1) {
                    $match = $matches->first();
                    if ((int) $match->DepartmentID !== (int) $subject['DepartmentID']
                        && \Illuminate\Support\Facades\Schema::hasTable('student_subject_enrollments')
                        && DB::table('student_subject_enrollments')->where('subject_id', $match->SubjectID)->exists()) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['subject_file' => "Row {$line}: the department of a subject used by student enrollments cannot be changed. No records were saved."]);
                    }
                    DB::table('tblSubject')->where('SubjectID', $match->SubjectID)->update([
                        'SubjectName' => $subject['SubjectName'],
                        'SubjectType' => $subject['SubjectType'],
                        'DepartmentID' => $subject['DepartmentID'],
                        'updated_at' => now(),
                    ]);
                    $updated++;
                    continue;
                }
                $subject['SubjectSectionID'] = null;
                if ($subject['Section'] !== '') {
                    DB::table('tblSubjectSection')->insertOrIgnore(['SubjectSectionName' => $subject['Section'], 'Status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    $subject['SubjectSectionID'] = DB::table('tblSubjectSection')->where('SubjectSectionName', $subject['Section'])->value('SubjectSectionID');
                }
                DB::table('tblSubject')->insert($subject + ['updated_at' => now(), 'created_at' => now()]);
                $imported++;
            }
        });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'uq_subject_identity_code_section')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['subject_file' => 'A subject with the same code and section was saved while importing. No records from this upload were saved. Please try again.']);
            }
            throw $exception;
        }

        sort($skippedRows);
        $message = $imported.' subject(s) added; '.$updated.' updated; '.count($skippedRows).' duplicate row(s) in the file skipped.';
        if ($skippedRows) $message .= ' Skipped row(s): '.implode(', ', array_slice($skippedRows, 0, 30)).(count($skippedRows) > 30 ? ', …' : '').'.';
        return redirect()->route('subjects.index')->with('success', $message);
    }

    private function resolveRows(array $rows): array
    {
        if (!$rows) throw new \RuntimeException('The uploaded file has no rows.');
        $headers = array_map(fn ($value) => Str::lower(trim(str_replace('*', '', (string) $value))), $rows[0]);
        $required = ['subject code', 'subject name', 'department'];
        if (array_diff($required, $headers)) throw new \RuntimeException('Use the downloaded template. Required columns are Subject Code, Subject Name, and Department.');
        $departments = DB::table('tblDepartment')->where('Status', 1)->get()->groupBy(fn ($department) => Str::lower(trim($department->DepartmentName)));
        $seen = [];
        $result = [];
        $skippedRows = [];
        foreach (array_slice($rows, 1) as $offset => $row) {
            $line = $offset + 2;
            $data = array_combine($headers, array_slice(array_pad($row, count($headers), ''), 0, count($headers)));
            if (!array_filter($data, fn ($value) => trim((string) $value) !== '')) continue;
            $code = trim((string) $data['subject code']);
            $name = trim((string) $data['subject name']);
            $departmentName = trim((string) ($data['department'] ?? ''));
            $subjectType = trim((string) ($data['subject type'] ?? '')) ?: 'Theory';
            // Accept legacy column headings while standardizing new imports on "Subject Section".
            $sectionName = trim((string) ($data['subject section'] ?? $data['subject session'] ?? $data['teaching section'] ?? ''));
            if (!$code || !$name || !$departmentName) throw new \RuntimeException("Row {$line}: Subject Code, Subject Name, and Department are required.");
            $matchingDepartments = $departments->get(Str::lower($departmentName));
            if (!$matchingDepartments) throw new \RuntimeException("Row {$line}: department '{$departmentName}' was not found or is inactive.");
            if ($matchingDepartments->count() !== 1) throw new \RuntimeException("Row {$line}: department '{$departmentName}' matches multiple active departments. Rename them to unique names before importing.");
            $department = $matchingDepartments->first();
            if (!in_array($subjectType, ['Theory', 'Lab', 'Viva'], true)) throw new \RuntimeException("Row {$line}: Subject Type must be Theory, Lab, or Viva.");
            if (mb_strlen($code) > 20 || mb_strlen($name) > 150 || mb_strlen($sectionName) > 50) throw new \RuntimeException("Row {$line}: one or more values are too long.");
            $key = Str::lower($code).'|'.Str::lower($sectionName);
            if (isset($seen[$key])) { $skippedRows[] = $line; continue; }
            $seen[$key] = true;
            $result[] = ['DepartmentID' => $department->DepartmentID, 'Code' => $code, 'SubjectName' => $name, 'SubjectType' => $subjectType, 'Section' => $sectionName, '_line' => $line];
        }
        if (!$result) throw new \RuntimeException('No subject rows were found below the header row.');
        return [$result, $skippedRows];
    }

    private function createWorkbook(string $path, array $departments, array $sections): void
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Excel template downloads need the PHP ZIP extension.');
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');
        try {
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet4.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Subject Import" sheetId="1" r:id="rId1"/><sheet name="Departments" sheetId="2" r:id="rId2"/><sheet name="Subject Types" sheetId="3" r:id="rId3"/><sheet name="Subject Sections" sheetId="4" r:id="rId4"/></sheets><definedNames><definedName name="DepartmentNames">Departments!$A$2:$A$'.max(2, count($departments) + 1).'</definedName><definedName name="SubjectTypes">\'Subject Types\'!$A$2:$A$4</definedName><definedName name="SubjectSections">\'Subject Sections\'!$A$2:$A$'.max(2, count($sections) + 1).'</definedName></definedNames><calcPr calcMode="auto" fullCalcOnLoad="1" forceFullCalc="1"/></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/><Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet4.xml"/><Relationship Id="rId5" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->importWorksheetXml(max(2, count($departments) + 1)));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->departmentWorksheetXml($departments));
            $zip->addFromString('xl/worksheets/sheet3.xml', $this->lookupWorksheetXml('Subject Type', ['Theory', 'Lab', 'Viva']));
            $zip->addFromString('xl/worksheets/sheet4.xml', $this->lookupWorksheetXml('Subject Section', array_map(fn ($item) => $item->SubjectSectionName, $sections)));
        } finally {
            $zip->close();
        }
    }

    private function importWorksheetXml(int $departmentLastRow): string
    {
        $headers = ['Subject Code *', 'Subject Name *', 'Department *', 'Subject Type', 'Subject Section', 'Department ID', 'Department Code'];
        $rows = [$this->xlsxRow(1, $headers, 1)];
        for ($row = 2; $row <= 501; $row++) {
            $idFormula = 'IFERROR(INDEX(Departments!$B$2:$B$'.$departmentLastRow.',MATCH(C'.$row.',Departments!$A$2:$A$'.$departmentLastRow.',0)),"")';
            $codeFormula = 'IFERROR(INDEX(Departments!$C$2:$C$'.$departmentLastRow.',MATCH(C'.$row.',Departments!$A$2:$A$'.$departmentLastRow.',0)),"")';
            $rows[] = '<row r="'.$row.'"><c r="F'.$row.'" t="str"><f>'.$idFormula.'</f><v/></c><c r="G'.$row.'" t="str"><f>'.$codeFormula.'</f><v/></c></row>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:G501"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="18" customWidth="1"/><col min="2" max="2" width="38" customWidth="1"/><col min="3" max="3" width="30" customWidth="1"/><col min="4" max="7" width="22" customWidth="1"/></cols><sheetData>'.implode('', $rows).'</sheetData><autoFilter ref="A1:G501"/><dataValidations count="3"><dataValidation type="list" allowBlank="1" sqref="C2:C501"><formula1>DepartmentNames</formula1></dataValidation><dataValidation type="list" allowBlank="1" sqref="D2:D501"><formula1>SubjectTypes</formula1></dataValidation><dataValidation type="list" allowBlank="1" sqref="E2:E501"><formula1>SubjectSections</formula1></dataValidation></dataValidations><pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';
    }

    private function departmentWorksheetXml(array $departments): string
    {
        $rows = [$this->xlsxRow(1, ['Department', 'Department ID', 'Department Code'], 1)];
        foreach ($departments as $index => $department) {
            $rows[] = $this->xlsxRow($index + 2, [$department->DepartmentName, (string) $department->DepartmentID, $department->DepartmentCode], 0);
        }
        $lastRow = max(2, count($departments) + 1);
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:C'.$lastRow.'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="40" customWidth="1"/><col min="2" max="3" width="22" customWidth="1"/></cols><sheetData>'.implode('', $rows).'</sheetData><autoFilter ref="A1:C'.$lastRow.'"/></worksheet>';
    }

    private function lookupWorksheetXml(string $header, array $values): string
    {
        $rows = [$this->xlsxRow(1, [$header], 1)];
        foreach ($values ?: [''] as $index => $value) $rows[] = $this->xlsxRow($index + 2, [$value], 0);
        $lastRow = max(2, count($values) + 1);
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:A'.$lastRow.'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="36" customWidth="1"/></cols><sheetData>'.implode('', $rows).'</sheetData><autoFilter ref="A1:A'.$lastRow.'"/></worksheet>';
    }

    private function xlsxRow(int $rowNumber, array $values, int $style): string
    {
        $cells = '';
        foreach ($values as $index => $value) {
            $column = chr(65 + $index);
            $cells .= '<c r="'.$column.$rowNumber.'" s="'.$style.'" t="inlineStr"><is><t>'.htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</t></is></c>';
        }
        return '<row r="'.$rowNumber.'">'.$cells.'</row>';
    }

    private function readRows(string $path, string $extension): array
    {
        if (strtolower($extension) !== 'xlsx') return array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES));
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Excel imports need the PHP ZIP extension. Upload a CSV file instead.');
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('The uploaded Excel file could not be read.');
        $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $shared = [];
        if ($xml = $zip->getFromName('xl/sharedStrings.xml')) {
            $sharedXml = simplexml_load_string($xml);
            foreach ($sharedXml?->children($namespace)->si ?? [] as $item) $shared[] = $this->xlsxText($item, $namespace);
        }
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if (!$sheetXml || !($sheet = simplexml_load_string($sheetXml))) throw new \RuntimeException('The first worksheet in the uploaded Excel file is invalid.');
        $rows = [];
        foreach ($sheet->children($namespace)->sheetData->row ?? [] as $sheetRow) {
            $row = [];
            foreach ($sheetRow->c ?? [] as $cell) {
                $attributes = $cell->attributes();
                $column = preg_replace('/\d+/', '', (string) $attributes['r']);
                $index = 0; foreach (str_split($column) as $letter) $index = $index * 26 + (ord($letter) - 64);
                $data = $cell->children($namespace); $type = (string) $attributes['t']; $value = (string) $data->v;
                $row[$index - 1] = $type === 's' ? ($shared[(int) $value] ?? '') : ($type === 'inlineStr' ? $this->xlsxText($data->is, $namespace) : $value);
            }
            $rows[] = $row ? array_values(array_replace(array_fill(0, max(array_keys($row)) + 1, ''), $row)) : [];
        }
        return $rows;
    }

    private function xlsxText(\SimpleXMLElement $node, string $namespace): string
    {
        $node->registerXPathNamespace('xlsx', $namespace);
        return implode('', array_map('strval', $node->xpath('.//xlsx:t') ?: []));
    }
}
