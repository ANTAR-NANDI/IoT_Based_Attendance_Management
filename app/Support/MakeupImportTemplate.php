<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use ZipArchive;

class MakeupImportTemplate
{
    public const HEADERS = ['Date', 'Faculty Code', 'Department ID', 'Batch ID', 'Subject ID', 'Section ID', 'Group ID', 'Start Time', 'End Time', 'Room ID', 'Remarks'];
    public const TEMPLATE_HEADERS = ['Date', 'Faculty', 'Faculty Code', 'Department', 'Department ID', 'Batch', 'Batch ID', 'Subject', 'Subject ID', 'Section', 'Section ID', 'Group', 'Group ID', 'Start Time', 'End Time', 'Room', 'Room ID', 'Remarks'];

    public function write(string $path): void
    {
        if (!class_exists(ZipArchive::class)) throw new \RuntimeException('The PHP ZIP extension is required for Excel templates.');
        $sheets = [
            ['Makeup Classes', [self::TEMPLATE_HEADERS]],
            ['Faculty', $this->rows(['Faculty Code', 'Name'], DB::table('tblRosterPerson')->where('Status', 1)->where('CampusRole', 'Faculty')->whereNotNull('EmployeeCode')->orderBy('PersonName')->get(['EmployeeCode', 'PersonName']))],
            ['Departments', $this->rows(['Department ID', 'Department'], DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']))],
            ['Batches', $this->rows(['Batch ID', 'Batch', 'Department ID'], DB::table('tblBatch')->where('Status', 1)->orderBy('BatchName')->get(['BatchID', 'BatchName', 'DepartmentID']))],
            ['Sections', $this->rows(['Section ID', 'Section', 'Department ID', 'Batch ID'], DB::table('tblAcademicSection')->where('Status', 1)->orderBy('AcademicSectionName')->get(['AcademicSectionID', 'AcademicSectionName', 'DepartmentID', 'BatchID']))],
            ['Groups', $this->rows(['Group ID', 'Group', 'Department ID', 'Batch ID'], DB::table('tblSubjectGroup')->where('Status', 1)->orderBy('SubjectGroupName')->get(['SubjectGroupID', 'SubjectGroupName', 'DepartmentID', 'BatchID']))],
            ['Subjects', $this->rows(['Subject ID', 'Code', 'Subject', 'Department ID', 'Teaching section'], DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')->orderBy('s.Code')->get(['s.SubjectID', 's.Code', 's.SubjectName', 's.DepartmentID', 'ss.SubjectSectionName']))],
            ['Rooms', $this->rows(['Room ID', 'Room'], DB::table('tblRosterLocation as l')->join('tblDevice as d', 'd.DeviceID', '=', 'l.DeviceID')->where('l.Status', 1)->where('d.Status', 1)->orderBy('l.LocationName')->get(['l.RosterLocationID', 'l.LocationName']))],
        ];
        // Each choice carries its stable ID/code, so names shared by departments,
        // batches or teachers remain unambiguous during import.
        foreach ([1 => [0, 1], 2 => [0, 1], 3 => [0, 1, 2], 4 => [0, 1, 2, 3], 5 => [0, 1, 2, 3], 6 => [0, 1, 2, 4, 3], 7 => [0, 1]] as $index => $columns) {
            $sheets[$index][1][0][] = 'Dropdown choice';
            foreach ($sheets[$index][1] as $rowIndex => &$row) {
                if ($rowIndex === 0) continue;
                $details = array_filter(array_map(fn ($column) => trim((string) ($row[$column] ?? '')), array_slice($columns, 1)), fn ($value) => $value !== '');
                $row[] = (string) $row[$columns[0]].' | '.implode(' — ', $details);
            }
            unset($row);
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');
        try {
            $types = ''; $workbook = ''; $relationships = '';
            foreach ($sheets as $index => [$name, $rows]) {
                $number = $index + 1;
                $types .= '<Override PartName="/xl/worksheets/sheet'.$number.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $workbook .= '<sheet name="'.$this->escape($name).'" sheetId="'.$number.'" r:id="rId'.$number.'"/>';
                $relationships .= '<Relationship Id="rId'.$number.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$number.'.xml"/>';
                $zip->addFromString('xl/worksheets/sheet'.$number.'.xml', $this->sheet($rows, $index === 0 ? $sheets : null));
            }
            $definedNames = '';
            foreach ([1 => ['FacultyChoices', 'C'], 2 => ['DepartmentChoices', 'C'], 3 => ['BatchChoices', 'D'], 4 => ['SectionChoices', 'E'], 5 => ['GroupChoices', 'E'], 6 => ['SubjectChoices', 'F'], 7 => ['RoomChoices', 'C']] as $index => [$name, $column]) {
                $end = max(2, count($sheets[$index][1]));
                $formula = "'".$sheets[$index][0]."'!\$".$column.'$2:$'.$column.'$'.$end;
                $definedNames .= '<definedName name="'.$name.'">'.$this->escape($formula).'</definedName>';
            }
            $relationships .= '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$workbook.'</sheets><definedNames>'.$definedNames.'</definedNames><calcPr calcMode="auto" fullCalcOnLoad="1"/></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$relationships.'</Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        } finally {
            $zip->close();
        }
    }

    private function rows(array $headers, $records): array
    {
        return array_merge([$headers], $records->map(fn ($row) => array_values((array) $row))->all());
    }

    private function sheet(array $rows, ?array $inputSheets = null): string
    {
        $xml = '';
        foreach ($rows as $index => $values) {
            $rowNumber = $index + 1; $cells = '';
            foreach ($values as $column => $value) {
                $letter = chr(65 + $column);
                $cells .= '<c r="'.$letter.$rowNumber.'" t="inlineStr" s="1"><is><t xml:space="preserve">'.$this->escape((string) ($value ?? '')).'</t></is></c>';
            }
            $xml .= '<row r="'.$rowNumber.'">'.$cells.'</row>';
        }
        $validations = '';
        if ($inputSheets !== null) {
            $lookups = ['C' => ['B', 1, 'C'], 'E' => ['D', 2, 'C'], 'G' => ['F', 3, 'D'], 'I' => ['H', 6, 'F'], 'K' => ['J', 4, 'E'], 'M' => ['L', 5, 'E'], 'Q' => ['P', 7, 'C']];
            for ($rowNumber = 2; $rowNumber <= 1001; $rowNumber++) {
                $cells = '';
                foreach ($lookups as $column => [$inputColumn, $index, $lookupColumn]) {
                    $sheet = $inputSheets[$index][0];
                    $end = max(2, count($inputSheets[$index][1]));
                    $formula = 'IFERROR(INDEX(\''.$sheet.'\'!$A$2:$A$'.$end.',MATCH('.$inputColumn.$rowNumber.',\''.$sheet.'\'!$'.$lookupColumn.'$2:$'.$lookupColumn.'$'.$end.',0)),"")';
                    $cells .= '<c r="'.$column.$rowNumber.'" s="1" t="str"><f>'.$this->escape($formula).'</f><v></v></c>';
                }
                $xml .= '<row r="'.$rowNumber.'">'.$cells.'</row>';
            }
            foreach (['B' => 'FacultyChoices', 'D' => 'DepartmentChoices', 'F' => 'BatchChoices', 'H' => 'SubjectChoices', 'J' => 'SectionChoices', 'L' => 'GroupChoices', 'P' => 'RoomChoices'] as $column => $name) {
                $validations .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" errorTitle="Choose a value" error="Select a value from the dropdown." sqref="'.$column.'2:'.$column.'1001"><formula1>'.$name.'</formula1></dataValidation>';
            }
            $validations = '<dataValidations count="7">'.$validations.'</dataValidations>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="18" width="22" customWidth="1" style="1"/></cols><sheetData>'.$xml.'</sheetData>'.$validations.'</worksheet>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
