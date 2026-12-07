<?php

namespace App\Http\Controllers;

use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class DepartmentImportController extends Controller
{
    public function create()
    {
        return view('departments.import');
    }

    public function template()
    {
        if (!class_exists(ZipArchive::class)) abort(500, 'Excel template downloads need the PHP ZIP extension.');
        $existingDepartments = DB::table('tblDepartment')->orderBy('DepartmentName')->orderBy('DepartmentCode')->get(['DepartmentName', 'DepartmentCode']);
        $path = tempnam(storage_path('app'), 'department-template-');
        if ($path === false) abort(500, 'The Excel template could not be prepared.');
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Departments" sheetId="1" r:id="rId1"/><sheet name="Existing Departments" sheetId="2" r:id="rId3"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="40" customWidth="1"/><col min="2" max="2" width="24" customWidth="1" style="0"/></cols><sheetData><row r="1"><c r="A1" t="inlineStr" s="1"><is><t>Department Name</t></is></c><c r="B1" t="inlineStr" s="1"><is><t>Department Code</t></is></c></row></sheetData><autoFilter ref="A1:B501"/></worksheet>');
            $referenceRows = '<row r="1"><c r="A1" t="inlineStr" s="1"><is><t>Department Name</t></is></c><c r="B1" t="inlineStr" s="1"><is><t>Department Code</t></is></c></row>';
            foreach ($existingDepartments as $index => $department) {
                $number = $index + 2;
                $cells = '';
                foreach (['A' => $department->DepartmentName, 'B' => $department->DepartmentCode] as $column => $value) {
                    $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value) ?? '';
                    $cells .= '<c r="'.$column.$number.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8').'</t></is></c>';
                }
                $referenceRows .= '<row r="'.$number.'">'.$cells.'</row>';
            }
            $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="40" customWidth="1"/><col min="2" max="2" width="24" customWidth="1" style="0"/></cols><sheetData>'.$referenceRows.'</sheetData><autoFilter ref="A1:B'.max(1, count($existingDepartments) + 1).'"/></worksheet>');
            $zip->close();
            return response()->streamDownload(function () use ($path) {
                try { readfile($path); } finally { if (file_exists($path)) unlink($path); }
            }, 'department-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
        } catch (\Throwable $exception) {
            if (file_exists($path)) unlink($path);
            throw $exception;
        }
    }

    public function store(Request $request, RoutineImportController $reader)
    {
        $request->validate(['department_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120']]);
        try {
            $file = $request->file('department_file');
            $extension = strtolower($file->getClientOriginalExtension());
            $rows = $reader->readRows($file->getPathname(), $extension, true);
            if ($extension === 'csv' && $rows) $rows = array_combine(range(1, count($rows)), $rows);
            $departments = $this->resolveRows($rows);
            DB::transaction(function () use ($departments) {
                foreach ($departments as $department) {
                    $line = $department['_line'];
                    unset($department['_line']);
                    try {
                        DB::table('tblDepartment')->insert($department + ['Status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    } catch (QueryException $exception) {
                        report($exception);
                        throw new \RuntimeException("Row {$line}: the department could not be saved. Check whether its code already exists; contact the administrator if the problem continues.", 0, $exception);
                    }
                }
            });
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['department_file' => $exception->getMessage()]);
        }
        return redirect()->route('departments.index')->with('success', count($departments).' department(s) imported successfully.');
    }

    private function resolveRows(array $rows): array
    {
        $headers = $rows[1] ?? [];
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($value) => mb_strtolower(trim((string) $value)), $headers);
        if (count(array_unique($headers)) !== count($headers) || array_diff(['department name', 'department code'], $headers)) throw new \RuntimeException('Use the template headers: Department Name and Department Code.');
        $nameColumn = array_search('department name', $headers, true);
        $codeColumn = array_search('department code', $headers, true);
        $seen = [];
        foreach (DB::table('tblDepartment')->pluck('DepartmentCode') as $code) $seen[mb_strtolower(trim((string) $code))] = true;
        $result = [];
        foreach ($rows as $line => $row) {
            if ($line === 1 || !array_filter($row, fn ($value) => trim((string) ($value ?? '')) !== '')) continue;
            $name = trim((string) ($row[$nameColumn] ?? ''));
            $code = trim((string) ($row[$codeColumn] ?? ''));
            if ($name === '' || $code === '') throw new \RuntimeException("Row {$line}: Department Name and Department Code are required.");
            if (mb_strlen($name) > 100 || mb_strlen($code) > 20) throw new \RuntimeException("Row {$line}: Department Name must not exceed 100 characters and Department Code must not exceed 20 characters.");
            $key = mb_strtolower($code);
            if (isset($seen[$key])) throw new \RuntimeException("Row {$line}: Department Code '{$code}' already exists or is repeated in this file.");
            $seen[$key] = true;
            $result[] = ['DepartmentName' => $name, 'DepartmentCode' => $code, '_line' => $line];
        }
        if (!$result) throw new \RuntimeException('No department data rows were found.');
        return $result;
    }
}
