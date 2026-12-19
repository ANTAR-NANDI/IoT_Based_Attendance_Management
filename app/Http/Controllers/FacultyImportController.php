<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use App\Support\DailyPunches;

class FacultyImportController extends Controller
{
    public function create()
    {
        return view('roster.people.import');
    }

    public function template()
    {
        $departments = DB::table('tblDepartment')->where('Status', 1)->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
        $designations = DB::table('tblDesignation')->where('Status', 1)->orderBy('DesignationName')->get(['DesignationID', 'DesignationName']);
        $path = tempnam(storage_path('app'), 'faculty-import-');

        if ($path === false) throw new \RuntimeException('The Excel template could not be prepared.');

        try {
            $this->createWorkbook($path, $departments->all(), $designations->all());
            return response()->download($path, 'faculty-import-template.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            if (file_exists($path)) unlink($path);
            throw $exception;
        }
    }

    public function store(Request $request)
    {
        $request->validate(['faculty_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120']]);

        try {
            $rows = $this->readRows($request->file('faculty_file')->getPathname(), $request->file('faculty_file')->getClientOriginalExtension());
        $counts = DB::transaction(function () use ($rows, $request) {
            DB::table('tblDepartment')->orderBy('DepartmentID')->lockForUpdate()->get();
            $faculties = $this->resolveRows($rows);
            if (collect($faculties)->contains(fn ($faculty) => $faculty['_person_id'] !== null) && !$request->user()->hasPermission('employee.edit')) {
                throw new \RuntimeException('Updating existing faculties requires the Edit Employee permission. No records were imported.');
            }
            $added = 0; $updated = 0;
            foreach ($faculties as $faculty) {
                $line = $faculty['_row_number'];
                $email = $faculty['AccountEmail'];
                $personId = $faculty['_person_id'];
                $accountId = $faculty['_account_id'];
                $previousZktId = $personId !== null ? DB::table('tblRosterPerson')->where('RosterPersonID', $personId)->value('ZKUserID') : null;
                unset($faculty['AccountEmail'], $faculty['_row_number'], $faculty['_person_id'], $faculty['_account_id']);
                try {
                if ($personId !== null) {
                    // Preserve the existing person's attendance category and ID.
                    unset($faculty['CampusRole']);
                    DB::table('tblRosterPerson')->where('RosterPersonID', $personId)->update($faculty + ['updated_at' => now()]);
                    $updated++;
                } else {
                    $personId = DB::table('tblRosterPerson')->insertGetId($faculty + ['created_at' => now(), 'updated_at' => now()]);
                    $added++;
                }
                if ($previousZktId === null || DailyPunches::biometricKey($previousZktId) !== DailyPunches::biometricKey($faculty['ZKUserID'] ?? null)) \App\Support\ZktHistoryRequest::enqueue((int) $personId, $faculty['ZKUserID'] ?? null);
                if ($accountId !== null) {
                    $accountValues = ['name' => $faculty['PersonName'], 'updated_at' => now()];
                    if ($email !== '') $accountValues['email'] = $email;
                    DB::table('users')->where('id', $accountId)->update($accountValues);
                } elseif ($email !== '') DB::table('users')->insert([
                    'name' => $faculty['PersonName'],
                    'email' => $email,
                    'password' => Hash::make('123456'),
                    'role' => 'employee',
                    'RosterPersonID' => $personId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                } catch (QueryException $exception) {
                    report($exception);
                    throw new \RuntimeException("Row {$line}: the database could not save this teacher or account. Check the ID and email; contact the administrator if the problem continues.", 0, $exception);
                }
            }
            return [$added, $updated];
        });
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['faculty_file' => $exception->getMessage()]);
        }

        return redirect()->route($request->user()->hasPermission('employee.view') ? 'roster.people.index' : 'roster.people.import.create')->with('success', $counts[0].' faculty member(s) added; '.$counts[1].' updated.');
    }

    private function resolveRows(array $rows): array
    {
        if (!$rows) throw new \RuntimeException('The uploaded file has no rows.');
        $headers = array_map(fn ($value) => strtolower(trim(str_replace('*', '', (string) $value))), $rows[0] ?? []);
        $required = ['faculty name', 'faculty code', 'department', 'designation'];
        $missingHeaders = array_diff($required, $headers);
        if ($missingHeaders) {
            throw new \RuntimeException('Missing required column(s): '.implode(', ', array_map('ucwords', $missingHeaders)).'. Use the downloaded template.');
        }

        $departments = DB::table('tblDepartment')->where('Status', 1)->get()->keyBy(fn ($row) => Str::lower(trim($row->DepartmentName)));
        $designations = DB::table('tblDesignation')->where('Status', 1)->get()->keyBy(fn ($row) => Str::lower(trim($row->DesignationName)));
        $people = DB::table('tblRosterPerson')->lockForUpdate()->get(['RosterPersonID', 'EmployeeCode', 'ZKUserID', 'CampusRole']);
        $accounts = DB::table('users')->lockForUpdate()->get(['id', 'RosterPersonID', 'email', 'role']);
        $peopleByCode = $people->filter(fn ($p) => filled($p->EmployeeCode))->groupBy(fn ($p) => Str::lower(trim($p->EmployeeCode)));
        $peopleByZkt = $people->filter(fn ($p) => filled($p->ZKUserID))->groupBy(fn ($p) => DailyPunches::biometricKey($p->ZKUserID) ?? Str::lower(trim($p->ZKUserID)));
        $accountsByPerson = $accounts->filter(fn ($a) => $a->RosterPersonID !== null)->groupBy('RosterPersonID');
        $accountsByEmail = $accounts->groupBy(fn ($a) => Str::lower(trim($a->email)));
        $codeSeen = []; $zktSeen = []; $emailSeen = [];
        $result = [];

        foreach (array_slice($rows, 1) as $index => $row) {
            $line = $index + 2;
            $data = array_combine($headers, array_slice(array_pad($row, count($headers), ''), 0, count($headers)));
            if (!array_filter($data, fn ($value) => trim((string) $value) !== '')) continue;

            $name = trim((string) ($data['faculty name'] ?? ''));
            $departmentName = trim((string) ($data['department'] ?? ''));
            $designationName = trim((string) ($data['designation'] ?? ''));
            $employeeCode = trim((string) ($data['faculty code'] ?? ''));
            $shortName = trim((string) ($data['short name'] ?? ''));
            $email = Str::lower(trim((string) ($data['email'] ?? '')));
            $zktUserId = trim((string) ($data['zkt user id'] ?? ''));
            $workMode = trim((string) ($data['schedule mode'] ?? '')) ?: 'Normal';
            $status = strtolower(trim((string) ($data['status'] ?? ''))) ?: 'active';

            $requiredValues = ['Faculty Name' => $name, 'Faculty Code (Teacher ID)' => $employeeCode, 'Department' => $departmentName, 'Designation' => $designationName];
            $missingValues = array_keys(array_filter($requiredValues, fn ($value) => $value === ''));
            if ($missingValues) {
                throw new \RuntimeException("Row {$line}: ".implode(', ', $missingValues).' '.(count($missingValues) === 1 ? 'is' : 'are').' required.');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new \RuntimeException("Row {$line}: Email '{$email}' is invalid.");
            foreach (['Faculty Name' => [$name, 150], 'Email' => [$email, 255], 'Faculty Code (Teacher ID)' => [$employeeCode, 50], 'Short Name' => [$shortName, 30], 'ZKT User ID' => [$zktUserId, 50]] as $label => [$value, $limit]) {
                if (mb_strlen($value) > $limit) throw new \RuntimeException("Row {$line}: {$label} must not exceed {$limit} characters.");
            }

            $department = $departments->get(Str::lower($departmentName));
            $designation = $designations->get(Str::lower($designationName));
            if (!$department) throw new \RuntimeException("Row {$line}: department '{$departmentName}' was not found or is inactive.");
            if (!$designation) throw new \RuntimeException("Row {$line}: designation '{$designationName}' was not found or is inactive.");
            if (!in_array($workMode, ['Normal', 'Roster', 'Both'], true)) throw new \RuntimeException("Row {$line}: Schedule Mode must be Normal, Roster or Both.");
            if (!in_array($status, ['active', 'inactive'], true)) throw new \RuntimeException("Row {$line}: Status must be Active or Inactive.");

            $key = Str::lower($employeeCode);
            if (isset($codeSeen[$key])) throw new \RuntimeException("Row {$line}: Faculty Code '{$employeeCode}' is duplicated in this file. No records were imported.");
            $codeSeen[$key] = true;
            $matches = $peopleByCode->get($key, collect());
            if ($matches->count() > 1) throw new \RuntimeException("Row {$line}: Faculty Code '{$employeeCode}' matches multiple people. Resolve the duplicates before importing.");
            $person = $matches->first();
            if ($person && $person->CampusRole === 'Student') throw new \RuntimeException("Row {$line}: Faculty Code '{$employeeCode}' belongs to a student and cannot be overwritten.");
            $personId = $person?->RosterPersonID;
            $linkedAccounts = $personId !== null ? $accountsByPerson->get($personId, collect()) : collect();
            if ($linkedAccounts->count() > 1 || ($linkedAccounts->count() === 1 && $linkedAccounts->first()->role !== 'employee')) throw new \RuntimeException("Row {$line}: this faculty has multiple or privileged login accounts; update the account separately.");
            $account = $linkedAccounts->first();
            if ($zktUserId !== '') {
                $numericKey = DailyPunches::biometricKey($zktUserId);
                if ($numericKey === null || $numericKey === '0' || strlen($numericKey) > 18) throw new \RuntimeException("Row {$line}: ZKT User ID must be numeric and between 1 and 18 digits.");
                if (isset($zktSeen[$numericKey]) || $peopleByZkt->get($numericKey, collect())->contains(fn ($owner) => (int) $owner->RosterPersonID !== (int) $personId)) throw new \RuntimeException("Row {$line}: ZKT User ID '{$zktUserId}' is already assigned to another person or duplicated in this file.");
                $zktSeen[$numericKey] = true;
            }
            if ($email !== '') {
                if (isset($emailSeen[$email]) || $accountsByEmail->get($email, collect())->contains(fn ($owner) => (int) $owner->id !== (int) ($account?->id ?? 0))) throw new \RuntimeException("Row {$line}: Email '{$email}' already has another account or is duplicated in this file.");
                $emailSeen[$email] = true;
            }

            $result[] = [
                '_row_number' => $line,
                '_person_id' => $personId,
                '_account_id' => $account?->id,
                'EmployeeCode' => $employeeCode ?: null,
                'PersonName' => $name,
                'ShortName' => $shortName ?: null,
                'DepartmentID' => $department->DepartmentID,
                'DepartmentName' => $department->DepartmentName,
                'DesignationID' => $designation->DesignationID,
                'RoleName' => $designation->DesignationName,
                'CampusRole' => 'Faculty',
                'RunsRoster' => $workMode !== 'Normal',
                'WorkMode' => $workMode,
                'ZKUserID' => $zktUserId !== '' ? $zktUserId : ($person?->ZKUserID ?: null),
                'Status' => $status === 'active',
                'AccountEmail' => $email,
            ];
        }

        if (!$result) throw new \RuntimeException('No faculty rows were found below the header row.');
        return $result;
    }

    private function createWorkbook(string $path, array $departments, array $designations): void
    {
        if (!class_exists(\ZipArchive::class)) throw new \RuntimeException('Excel template downloads need the PHP ZIP extension.');
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');

        try {
            $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', $this->workbookXml(count($departments) + 1, count($designations) + 1));
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet3.xml"/><Relationship Id="rId4" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', $this->stylesXml());
            $zip->addFromString('xl/worksheets/sheet1.xml', $this->importWorksheetXml(max(2, count($departments) + 1), max(2, count($designations) + 1)));
            $zip->addFromString('xl/worksheets/sheet2.xml', $this->lookupWorksheetXml(['Department ID', 'Department'], $departments, 'DepartmentID', 'DepartmentName'));
            $zip->addFromString('xl/worksheets/sheet3.xml', $this->lookupWorksheetXml(['Designation ID', 'Designation'], $designations, 'DesignationID', 'DesignationName'));
        } finally {
            $zip->close();
        }
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet3.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>';
    }

    private function workbookXml(int $departmentLastRow, int $designationLastRow): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Faculty Import" sheetId="1" r:id="rId1"/><sheet name="Departments" sheetId="2" r:id="rId2"/><sheet name="Designations" sheetId="3" r:id="rId3"/></sheets><definedNames><definedName name="DepartmentNames">Departments!$B$2:$B$'.$departmentLastRow.'</definedName><definedName name="DesignationNames">Designations!$B$2:$B$'.$designationLastRow.'</definedName></definedNames><calcPr calcId="191029" calcMode="auto" fullCalcOnLoad="1" forceFullCalc="1"/></workbook>';
    }

    private function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/><bgColor indexed="64"/></patternFill></fill><fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/><bgColor indexed="64"/></patternFill></fill></fills><borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/><xf numFmtId="0" fontId="0" fillId="3" borderId="0" xfId="0" applyFill="1"/><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyProtection="1"><protection locked="1"/></xf></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
    }

    private function importWorksheetXml(int $departmentLastRow, int $designationLastRow): string
    {
        $headers = ['Faculty Name *', 'Faculty Code *', 'Short Name', 'Email', 'ZKT User ID', 'Department *', 'Department ID', 'Designation *', 'Designation ID', 'Schedule Mode', 'Status'];
        $rows = [$this->xlsxRow(1, $headers, 1)];
        for ($row = 2; $row <= 501; $row++) {
            $formulaDepartment = 'IFERROR(INDEX(Departments!$A$2:$A$'.$departmentLastRow.',MATCH(F'.$row.',Departments!$B$2:$B$'.$departmentLastRow.',0)),"")';
            $formulaDesignation = 'IFERROR(INDEX(Designations!$A$2:$A$'.$designationLastRow.',MATCH(H'.$row.',Designations!$B$2:$B$'.$designationLastRow.',0)),"")';
            $rows[] = '<row r="'.$row.'"><c r="G'.$row.'" s="2"><f>'.$formulaDepartment.'</f><v/></c><c r="I'.$row.'" s="2"><f>'.$formulaDesignation.'</f><v/></c></row>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:K501"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A2" sqref="A2"/></sheetView></sheetViews><cols><col min="1" max="1" width="28" customWidth="1"/><col min="2" max="3" width="18" customWidth="1"/><col min="4" max="4" width="30" customWidth="1"/><col min="5" max="5" width="18" customWidth="1"/><col min="6" max="6" width="30" customWidth="1"/><col min="7" max="7" width="15" customWidth="1"/><col min="8" max="8" width="30" customWidth="1"/><col min="9" max="9" width="15" customWidth="1"/><col min="10" max="11" width="18" customWidth="1"/></cols><sheetData>'.implode('', $rows).'</sheetData><autoFilter ref="A1:K501"/><dataValidations count="4"><dataValidation type="list" allowBlank="1" sqref="F2:F501"><formula1>DepartmentNames</formula1></dataValidation><dataValidation type="list" allowBlank="1" sqref="H2:H501"><formula1>DesignationNames</formula1></dataValidation><dataValidation type="list" allowBlank="1" sqref="J2:J501"><formula1>"Normal,Roster,Both"</formula1></dataValidation><dataValidation type="list" allowBlank="1" sqref="K2:K501"><formula1>"Active,Inactive"</formula1></dataValidation></dataValidations><pageMargins left="0.7" right="0.7" top="0.75" bottom="0.75" header="0.3" footer="0.3"/></worksheet>';
    }

    private function lookupWorksheetXml(array $headers, array $records, string $idField, string $nameField): string
    {
        $rows = [$this->xlsxRow(1, $headers, 1)];
        foreach ($records as $index => $record) $rows[] = $this->xlsxRow($index + 2, [(string) $record->{$idField}, (string) $record->{$nameField}], 0);
        $lastRow = max(1, count($records) + 1);
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><dimension ref="A1:B'.$lastRow.'"/><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="16" customWidth="1"/><col min="2" max="2" width="42" customWidth="1"/></cols><sheetData>'.implode('', $rows).'</sheetData><autoFilter ref="A1:B'.$lastRow.'"/></worksheet>';
    }

    private function xlsxRow(int $rowNumber, array $values, int $style): string
    {
        $cells = '';
        foreach ($values as $index => $value) {
            $column = chr(65 + $index);
            $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $cells .= '<c r="'.$column.$rowNumber.'" s="'.$style.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
        }
        return '<row r="'.$rowNumber.'">'.$cells.'</row>';
    }

    private function readRows(string $path, string $extension): array
    {
        if (strtolower($extension) === 'csv') return array_map('str_getcsv', file($path, FILE_IGNORE_NEW_LINES));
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
