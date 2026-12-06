<?php

namespace App\Support;

use ZipArchive;

class StudentImportTemplate
{
    public const HEADERS = ['Student ID', 'Student Name', 'ZKT User ID', 'Department', 'Batch', 'Section', 'Group', 'Email', 'Status'];

    public function write(string $path, array $options): void
    {
        if (!class_exists(ZipArchive::class)) throw new \RuntimeException('The PHP ZIP extension is required.');
        $definitions = [
            ['Departments', 'departments', 'DepartmentID', 'DepartmentName', []],
            ['Batches', 'batches', 'BatchID', 'BatchName', ['DepartmentID']],
            ['Sections', 'sections', 'AcademicSectionID', 'AcademicSectionName', ['DepartmentID', 'BatchID']],
            ['Groups', 'groups', 'SubjectGroupID', 'SubjectGroupName', ['DepartmentID', 'BatchID']],
        ];
        $sheets = [['Students', [self::HEADERS]]];
        foreach ($definitions as [$title, $key, $id, $name, $scope]) {
            $rows = [['ID', 'Name', ...$scope, 'Dropdown choice']];
            foreach ($options[$key] as $item) {
                $context = array_map(fn ($field) => $field.': '.($item->$field ?? ''), $scope);
                $rows[] = [(string) $item->$id, (string) $item->$name, ...array_map(fn ($field) => (string) ($item->$field ?? ''), $scope), $item->$id.' | '.$item->$name.($context ? ' ('.implode(', ', $context).')' : '')];
            }
            $sheets[] = [$title, $rows];
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new \RuntimeException('The Excel template could not be created.');
        try {
            $types = $workbook = $rels = $names = '';
            foreach ($sheets as $i => [$name, $rows]) {
                $number = $i + 1;
                $types .= '<Override PartName="/xl/worksheets/sheet'.$number.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
                $workbook .= '<sheet name="'.$this->escape($name).'" sheetId="'.$number.'" r:id="rId'.$number.'"/>';
                $rels .= '<Relationship Id="rId'.$number.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$number.'.xml"/>';
                if ($i > 0) { $column = chr(64 + count($rows[0])); $end = max(2, count($rows)); $names .= '<definedName name="Student'.$name.'">'.$name.'!$'.$column.'$2:$'.$column.'$'.$end.'</definedName>'; }
                $zip->addFromString('xl/worksheets/sheet'.$number.'.xml', $this->sheet($rows, $i === 0));
            }
            $rels .= '<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
            $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'.$types.'</Types>');
            $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
            $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'.$workbook.'</sheets><definedNames>'.$names.'</definedNames></workbook>');
            $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>');
            $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        } finally { $zip->close(); }
    }

    private function sheet(array $rows, bool $input): string
    {
        $xml = '';
        foreach ($rows as $index => $row) {
            $number = $index + 1; $cells = '';
            foreach ($row as $column => $value) $cells .= '<c r="'.chr(65 + $column).$number.'" t="inlineStr" s="1"><is><t xml:space="preserve">'.$this->escape((string) $value).'</t></is></c>';
            $xml .= '<row r="'.$number.'">'.$cells.'</row>';
        }
        $validation = '';
        if ($input) {
            foreach (['D' => 'StudentDepartments', 'E' => 'StudentBatches', 'F' => 'StudentSections', 'G' => 'StudentGroups'] as $column => $name) $validation .= '<dataValidation type="list" allowBlank="1" showErrorMessage="1" sqref="'.$column.'2:'.$column.'5001"><formula1>'.$name.'</formula1></dataValidation>';
            $validation .= '<dataValidation type="list" allowBlank="1" sqref="I2:I5001"><formula1>"Active,Inactive"</formula1></dataValidation>';
            $validation = '<dataValidations count="5">'.$validation.'</dataValidations>';
        }
        return '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="9" width="26" customWidth="1" style="1"/></cols><sheetData>'.$xml.'</sheetData>'.$validation.'</worksheet>';
    }
    private function escape(string $value): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value) ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
