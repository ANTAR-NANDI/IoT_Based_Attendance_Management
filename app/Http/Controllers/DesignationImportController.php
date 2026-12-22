<?php

namespace App\Http\Controllers;

use App\Support\DesignationName;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class DesignationImportController extends Controller
{
    public function create()
    {
        return view('designations.import');
    }

    public function template()
    {
        if (!class_exists(ZipArchive::class)) abort(500, 'Excel template downloads need the PHP ZIP extension.');
        $existingDesignations = DB::table('tblDesignation')->orderBy('DesignationName')->get(['DesignationName']);
        $path = tempnam(storage_path('app'), 'designation-template-');
        if ($path === false) abort(500, 'The Excel template could not be prepared.');
        try {
            $zip = new ZipArchive();
            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/worksheets/sheet2.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Designations" sheetId="1" r:id="rId1"/><sheet name="Existing Designations" sheetId="2" r:id="rId3"/></sheets></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF1F4E78"/></patternFill></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
            $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="40" customWidth="1"/></cols><sheetData><row r="1"><c r="A1" t="inlineStr" s="1"><is><t>Designation Name</t></is></c></row></sheetData><autoFilter ref="A1:A501"/></worksheet>');
            $referenceRows = '<row r="1"><c r="A1" t="inlineStr" s="1"><is><t>Designation Name</t></is></c></row>';
            foreach ($existingDesignations as $index => $designation) {
                $number = $index + 2;
                $name = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $designation->DesignationName) ?? '';
                $referenceRows .= '<row r="'.$number.'"><c r="A'.$number.'" t="inlineStr"><is><t xml:space="preserve">'.htmlspecialchars($name, ENT_QUOTES | ENT_XML1, 'UTF-8').'</t></is></c></row>';
            }
            $zip->addFromString('xl/worksheets/sheet2.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="1" width="40" customWidth="1"/></cols><sheetData>'.$referenceRows.'</sheetData><autoFilter ref="A1:A'.max(1, count($existingDesignations) + 1).'"/></worksheet>');
            $zip->close();
            return response()->streamDownload(function () use ($path) {
                try { readfile($path); } finally { if (file_exists($path)) unlink($path); }
            }, 'designation-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
        } catch (\Throwable $exception) {
            if (file_exists($path)) unlink($path);
            throw $exception;
        }
    }

    public function store(Request $request, RoutineImportController $reader)
    {
        $request->validate(['designation_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'extensions:xlsx,csv', 'max:5120']]);
        try {
            $file = $request->file('designation_file');
            $extension = strtolower($file->getClientOriginalExtension());
            $rows = $reader->readRows($file->getPathname(), $extension, true);
            if ($extension === 'csv' && $rows) $rows = array_combine(range(1, count($rows)), $rows);
            $designations = $this->resolveRows($rows);
            DB::transaction(function () use ($designations) {
                foreach ($designations as $designation) {
                    $line = $designation['_line'];
                    unset($designation['_line']);
                    try {
                        DB::table('tblDesignation')->insert($designation + ['Status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                    } catch (QueryException $exception) {
                        report($exception);
                        throw new \RuntimeException("Row {$line}: the designation could not be saved. Check whether its name already exists; contact the administrator if the problem continues.", 0, $exception);
                    }
                }
            });
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['designation_file' => $exception->getMessage()]);
        }
        return redirect()->route('designations.index')->with('success', count($designations).' designation(s) imported successfully.');
    }

    private function resolveRows(array $rows): array
    {
        $headers = $rows[1] ?? [];
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($value) => mb_strtolower(trim((string) $value)), $headers);
        if (count(array_unique($headers)) !== count($headers) || !in_array('designation name', $headers, true)) throw new \RuntimeException('Use the template header: Designation Name.');
        $nameColumn = array_search('designation name', $headers, true);
        $seen = [];
        foreach (DB::table('tblDesignation')->pluck('DesignationName') as $name) $seen[DesignationName::key((string) $name)] = true;
        $result = [];
        foreach ($rows as $line => $row) {
            if ($line === 1 || !array_filter($row, fn ($value) => trim((string) ($value ?? '')) !== '')) continue;
            $name = DesignationName::clean((string) ($row[$nameColumn] ?? ''));
            if ($name === '') throw new \RuntimeException("Row {$line}: Designation Name is required.");
            if (mb_strlen($name) > 150) throw new \RuntimeException("Row {$line}: Designation Name must not exceed 150 characters.");
            $key = DesignationName::key($name);
            if (isset($seen[$key])) throw new \RuntimeException("Row {$line}: Designation Name '{$name}' already exists or is repeated in this file.");
            $seen[$key] = true;
            $result[] = ['DesignationName' => $name, '_line' => $line];
        }
        if (!$result) throw new \RuntimeException('No designation data rows were found.');
        return $result;
    }
}
