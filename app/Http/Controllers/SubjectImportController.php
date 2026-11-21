<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SubjectImportController extends Controller
{
    public function create()
    {
        $departments = DB::table('tblDepartment')->where('Status', 1)->orderBy('DepartmentName')->get();
        return view('subjects.import', compact('departments'));
    }

    public function template()
    {
        return response()->download(
            public_path('templates/subject-import-template.xlsx'),
            'subject-import-template.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        );
    }

    public function store(Request $request)
    {
        $request->validate(['DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'], 'subject_file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120']]);
        try {
            $rows = $this->readRows($request->file('subject_file')->getPathname(), $request->file('subject_file')->getClientOriginalExtension());
            $subjects = $this->resolveRows($rows, (int) $request->DepartmentID);
        } catch (\RuntimeException $exception) {
            return back()->withInput()->withErrors(['subject_file' => $exception->getMessage()]);
        }

        DB::transaction(function () use ($subjects) {
            foreach ($subjects as $subject) {
                DB::table('tblSubjectSection')->insertOrIgnore(['SubjectSectionName' => $subject['Section'], 'Status' => 1, 'created_at' => now(), 'updated_at' => now()]);
                $subject['SubjectSectionID'] = DB::table('tblSubjectSection')->where('SubjectSectionName', $subject['Section'])->value('SubjectSectionID');
                DB::table('tblSubject')->updateOrInsert(
                    ['DepartmentID' => $subject['DepartmentID'], 'Code' => $subject['Code'], 'Section' => $subject['Section']],
                    $subject + ['updated_at' => now(), 'created_at' => now()]
                );
            }
        });

        return redirect()->route('subjects.index')->with('success', count($subjects).' subject(s) imported successfully. Existing matching subjects were updated.');
    }

    private function resolveRows(array $rows, int $departmentId): array
    {
        if (!$rows) throw new \RuntimeException('The uploaded file has no rows.');
        $headers = array_map(fn ($value) => Str::lower(trim(str_replace('*', '', (string) $value))), $rows[0]);
        $required = ['subject code', 'subject name'];
        if (array_diff($required, $headers)) throw new \RuntimeException('Use the downloaded template. Required columns are Subject Code and Subject Name.');
        $seen = [];
        $result = [];
        foreach (array_slice($rows, 1) as $offset => $row) {
            $line = $offset + 2;
            $data = array_combine($headers, array_slice(array_pad($row, count($headers), ''), 0, count($headers)));
            if (!array_filter($data, fn ($value) => trim((string) $value) !== '')) continue;
            $code = trim((string) $data['subject code']);
            $name = trim((string) $data['subject name']);
            // Accept legacy column headings while standardizing new imports on "Subject Section".
            $sectionName = trim((string) ($data['subject section'] ?? $data['subject session'] ?? $data['teaching section'] ?? '')) ?: 'General';
            if (!$code || !$name) throw new \RuntimeException("Row {$line}: Subject Code and Subject Name are required.");
            if (mb_strlen($code) > 20 || mb_strlen($name) > 150 || mb_strlen($sectionName) > 50) throw new \RuntimeException("Row {$line}: one or more values are too long.");
            $key = $departmentId.'|'.Str::lower($code).'|'.Str::lower($sectionName);
            if (isset($seen[$key])) throw new \RuntimeException("Row {$line}: this Department, Subject Code, and Section is duplicated in the file.");
            $seen[$key] = true;
            $result[] = ['DepartmentID' => $departmentId, 'Code' => $code, 'SubjectName' => $name, 'Section' => $sectionName];
        }
        if (!$result) throw new \RuntimeException('No subject rows were found below the header row.');
        return $result;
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
