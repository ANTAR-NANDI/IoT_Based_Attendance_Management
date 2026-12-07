<?php

namespace App\Http\Controllers;

use App\Support\StudentImportTemplate;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class StudentImportController extends StudentController
{
    private const LIMIT = 5000;

    public function create() { return view('students.import'); }

    public function template(StudentImportTemplate $template)
    {
        return response()->streamDownload(function () use ($template) {
            $path = tempnam(storage_path('app'), 'students-');
            if (!$path) throw new \RuntimeException('The Excel template could not be prepared.');
            try { $template->write($path, $this->options()); readfile($path); }
            finally { if (is_file($path)) unlink($path); }
        }, 'student-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
    }

    public function store(Request $request)
    {
        $request->validate(['student_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120']]);
        try {
            $file = $request->file('student_file');
            $rows = $this->readFile($file->getPathname(), strtolower($file->getClientOriginalExtension()));
            $students = $this->resolveRows($rows);
            DB::transaction(function () use ($students) {
                foreach ($students as $data) {
                    try {
                        $this->createStudent($data);
                    } catch (QueryException $exception) {
                        report($exception);
                        throw new \RuntimeException('Row '.$data['_row_number'].': the database could not save this student. Check the student and ZKT IDs; contact the administrator if the problem continues.', 0, $exception);
                    }
                }
            });
        } catch (QueryException $exception) {
            report($exception);
            return back()->withErrors(['student_file' => 'The import could not be saved. No students were added; check for duplicate IDs and try again.']);
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['student_file' => $exception->getMessage()]);
        }
        return redirect()->route($request->user()->hasPermission('student.view') ? 'students.index' : 'students.import.create')->with('success', count($students).' student(s) imported.');
    }

    private function readFile(string $path, string $extension): array
    {
        if ($extension === 'csv') {
            $stream = fopen($path, 'rb');
            if (!$stream) throw new \RuntimeException('The CSV file could not be opened.');
            $rows = []; $line = 0;
            try { while (($row = fgetcsv($stream, 0, ',', '"', '\\')) !== false) { if (++$line > self::LIMIT + 1) throw new \RuntimeException('A file may contain at most '.self::LIMIT.' data rows.'); $rows[$line] = $row; } }
            finally { fclose($stream); }
            return $rows;
        }
        if ($extension !== 'xlsx' || !class_exists(ZipArchive::class)) throw new \RuntimeException('Upload an XLSX or CSV file. Excel import requires PHP ZIP.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('The Excel file could not be opened.');
        try {
            foreach (['xl/worksheets/sheet1.xml', 'xl/sharedStrings.xml'] as $part) {
                $stat = $zip->statName($part);
                if ($stat && $stat['size'] > 12 * 1024 * 1024) throw new \RuntimeException('The worksheet is too large.');
                $xml = $stat ? $zip->getFromName($part) : '';
                if (stripos($xml ?: '', '<!DOCTYPE') !== false) throw new \RuntimeException('The Excel file contains unsupported XML.');
                if ($part === 'xl/worksheets/sheet1.xml') {
                    if (!$xml) throw new \RuntimeException('The first worksheet is missing.');
                    if (preg_match_all('/<(?:\w+:)?row\b/i', $xml) > self::LIMIT + 1) throw new \RuntimeException('A file may contain at most '.self::LIMIT.' data rows.');
                    preg_match_all('/<(?:\w+:)?c\b[^>]*\br\s*=\s*["\']([A-Z]+)\d+["\']/i', $xml, $matches);
                    foreach ($matches[1] as $column) if (strlen($column) > 1 || strtoupper($column) > 'Z') throw new \RuntimeException('The worksheet contains cells outside the supported columns.');
                }
            }
        } finally { $zip->close(); }
        return app(RoutineImportController::class)->readRows($path, 'xlsx', true);
    }

    private function resolveRows(array $rows): array
    {
        $headers = $rows[1] ?? [];
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($v) => strtolower(trim((string) $v)), $headers);
        if (array_diff(['student id', 'student name', 'zkt user id', 'department', 'batch'], $headers) || count(array_filter($headers)) !== count(array_unique(array_filter($headers)))) throw new \RuntimeException('Use the provided template with its original column headers.');
        $options = $this->options();
        $lookup = ['departments' => [], 'batches' => [], 'sections' => [], 'groups' => []];
        foreach ($options['departments'] as $d) $lookup['departments'][(int) $d->DepartmentID] = $d->DepartmentName;
        foreach ($options['batches'] as $b) $lookup['batches'][(int) $b->BatchID] = (int) $b->DepartmentID;
        foreach ($options['sections'] as $s) $lookup['sections'][(int) $s->AcademicSectionID] = [(int) $s->DepartmentID, (int) $s->BatchID];
        foreach ($options['groups'] as $g) $lookup['groups'][(int) $g->SubjectGroupID] = [(int) $g->DepartmentID, (int) $g->BatchID];
        $keys = $this->biometricKeys(); $seenStudents = []; $result = [];
        foreach (DB::table('students')->pluck('student_id') as $studentId) $seenStudents[mb_strtolower(trim($studentId))] = true;
        foreach ($rows as $line => $row) {
            if ($line === 1 || !array_filter($row, fn ($v) => trim((string) ($v ?? '')) !== '')) continue;
            $values = []; foreach ($headers as $i => $header) if ($header !== '') $values[$header] = trim((string) ($row[$i] ?? ''));
            $status = strtolower($values['status'] ?? '') ?: 'active';
            if (!in_array($status, ['active', 'inactive'], true)) throw new \RuntimeException("Row {$line}: status must be Active or Inactive.");
            $input = ['student_id' => $values['student id'], 'name' => $values['student name'], 'zkt_user_id' => $values['zkt user id'], 'department_id' => $this->choice($values['department']), 'batch_id' => $this->choice($values['batch']), 'section_id' => $this->choice($values['section'] ?? ''), 'group_id' => $this->choice($values['group'] ?? ''), 'email' => ($values['email'] ?? '') ?: null, 'status' => $status === 'active' ? 1 : 0];
            try { $data = $this->validateStudent($input, null, $lookup); } catch (ValidationException $e) { throw new \RuntimeException('Row '.$line.': '.collect($e->errors())->flatten()->first()); }
            $studentKey = mb_strtolower($data['student_id']);
            if (isset($seenStudents[$studentKey])) throw new \RuntimeException("Row {$line}: student ID already exists or is repeated in the file.");
            if (isset($keys[$data['zkt_user_id']])) throw new \RuntimeException("Row {$line}: ZKT user ID is already assigned or repeated in the file.");
            $data['_department_name'] = $lookup['departments'][(int) $data['department_id']];
            $data['_row_number'] = $line;
            $seenStudents[$studentKey] = true; $keys[$data['zkt_user_id']] = true; $result[] = $data;
        }
        if (!$result) throw new \RuntimeException('No student data rows were found.');
        return $result;
    }

    private function choice(string $value): ?string { return trim(explode(' | ', $value, 2)[0]) ?: null; }
}
