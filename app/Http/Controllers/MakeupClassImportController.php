<?php

namespace App\Http\Controllers;

use App\Support\MakeupImportTemplate;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class MakeupClassImportController extends MakeupClassController
{
    private const MAX_ROWS = 1000;

    public function create()
    {
        return view('makeup-classes.import');
    }

    public function template(MakeupImportTemplate $template)
    {
        return response()->streamDownload(function () use ($template) {
            $path = tempnam(storage_path('app'), 'makeup-template-');
            if ($path === false) throw new \RuntimeException('The template could not be prepared.');
            try {
                $template->write($path);
                readfile($path);
            } finally {
                if (is_file($path)) unlink($path);
            }
        }, 'makeup-class-import-template.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store']);
    }

    public function store(Request $request)
    {
        $request->validate(['makeup_file' => ['required', 'file', 'mimes:xlsx,csv', 'max:5120']]);
        try {
            $file = $request->file('makeup_file');
            $rows = $this->readFile($file->getPathname(), strtolower($file->getClientOriginalExtension()));
            $resolved = $this->resolveRows($rows);
            DB::transaction(function () use ($resolved) {
                foreach ($resolved as $line => $data) {
                    try {
                        $this->checkConflicts($data);
                    } catch (ValidationException $exception) {
                        throw new \RuntimeException('Row '.$line.': '.collect($exception->errors())->flatten()->first());
                    }
                    DB::table('tblRosterAssignment')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
                }
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            report($exception);
            return back()->withErrors(['makeup_file' => 'The import could not be saved. No classes were added. Please check the file and try again.']);
        } catch (\RuntimeException $exception) {
            return back()->withErrors(['makeup_file' => $exception->getMessage()]);
        }
        return redirect()->route($request->user()->hasPermission('makeup.view') ? 'makeup-classes.index' : 'makeup-classes.import.create')
            ->with('success', count($resolved).' makeup class(es) imported successfully.');
    }

    private function readFile(string $path, string $extension): array
    {
        if ($extension === 'csv') {
            $file = fopen($path, 'rb');
            if (!$file) throw new \RuntimeException('The CSV file could not be read.');
            $rows = []; $line = 0;
            try {
                while (($row = fgetcsv($file, 0, ',', '"', '\\')) !== false) {
                    if (++$line > self::MAX_ROWS + 1) throw new \RuntimeException('A file may contain at most '.self::MAX_ROWS.' data rows.');
                    $rows[$line] = $row;
                }
            } finally { fclose($file); }
            return $rows;
        }
        if ($extension !== 'xlsx' || !class_exists(ZipArchive::class)) throw new \RuntimeException('Upload an XLSX or CSV file; XLSX requires the PHP ZIP extension.');
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) throw new \RuntimeException('The Excel file could not be opened.');
        try {
            foreach (['xl/workbook.xml', 'xl/worksheets/sheet1.xml', 'xl/sharedStrings.xml'] as $part) {
                $stat = $zip->statName($part);
                if ($stat && $stat['size'] > 8 * 1024 * 1024) throw new \RuntimeException('The Excel worksheet is too large.');
                $xml = $stat ? $zip->getFromName($part) : '';
                if (stripos($xml ?: '', '<!DOCTYPE') !== false) throw new \RuntimeException('The Excel file contains an unsupported XML declaration.');
                if ($part === 'xl/workbook.xml' && preg_match('/date1904\s*=\s*["\'](?:1|true)["\']/i', $xml ?: '')) throw new \RuntimeException('Excel files using the 1904 date system are not supported. Save dates as text or use the provided template.');
                if ($part === 'xl/worksheets/sheet1.xml') {
                    if (!$stat || !$xml) throw new \RuntimeException('The first worksheet is missing.');
                    if (preg_match_all('/<(?:\w+:)?row\b/i', $xml) > self::MAX_ROWS + 1) throw new \RuntimeException('A file may contain at most '.self::MAX_ROWS.' data rows.');
                    preg_match_all('/<(?:\w+:)?c\b[^>]*\br\s*=\s*["\']([A-Z]+)\d+["\']/i', $xml, $cells);
                    foreach ($cells[1] as $column) {
                        $number = 0;
                        foreach (str_split(strtoupper($column)) as $letter) $number = $number * 26 + ord($letter) - 64;
                        if ($number > 64) throw new \RuntimeException('The worksheet contains cells outside the supported columns.');
                    }
                }
            }
        } finally { $zip->close(); }
        return app(RoutineImportController::class)->readRows($path, 'xlsx', true);
    }

    private function resolveRows(array $rows): array
    {
        $headers = $rows[1] ?? [];
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), $headers);
        $required = ['date', 'faculty code', 'department id', 'batch id', 'subject id', 'start time', 'end time', 'room id'];
        if (array_diff($required, $headers)) throw new \RuntimeException('Use the provided template and keep its required column headers in the first row.');
        if (count(array_filter($headers)) !== count(array_unique(array_filter($headers)))) throw new \RuntimeException('The file contains duplicate column headers.');
        $resolved = [];
        foreach ($rows as $line => $row) {
            if ($line === 1 || !array_filter($row, fn ($value) => trim((string) ($value ?? '')) !== '')) continue;
            $values = [];
            foreach ($headers as $i => $header) if ($header !== '') $values[$header] = trim((string) ($row[$i] ?? ''));
            $code = $this->choiceValue($values['faculty'] ?? $values['faculty code']);
            if ($code === '') throw new \RuntimeException("Row {$line}: enter the faculty code.");
            $teachers = DB::table('tblRosterPerson')->where('EmployeeCode', $code)->where('Status', 1)->where('CampusRole', 'Faculty')->get(['RosterPersonID']);
            if ($teachers->count() !== 1) throw new \RuntimeException("Row {$line}: faculty code was not found or is not unique among active faculty.");
            $input = [
                'RosterPersonID' => $teachers->first()->RosterPersonID,
                'RosterDate' => $this->date($values['date'], $line),
                'DepartmentID' => $this->id($values['department'] ?? $values['department id'], $line, 'Department ID'),
                'BatchID' => $this->id($values['batch'] ?? $values['batch id'], $line, 'Batch ID'),
                'SubjectID' => $this->id($values['subject'] ?? $values['subject id'], $line, 'Subject ID'),
                'AcademicSectionID' => $this->id($values['section'] ?? ($values['section id'] ?? ''), $line, 'Section ID', true),
                'SubjectGroupID' => $this->id($values['group'] ?? ($values['group id'] ?? ''), $line, 'Group ID', true),
                'StartTime' => $this->time($values['start time'], $line), 'EndTime' => $this->time($values['end time'], $line),
                'RosterLocationID' => $this->id($values['room'] ?? $values['room id'], $line, 'Room ID'),
                'Remarks' => ($values['remarks'] ?? '') ?: null, 'Status' => 'Active',
            ];
            try { $resolved[$line] = $this->data(Request::create('/', 'POST', $input)); }
            catch (ValidationException $exception) { throw new \RuntimeException('Row '.$line.': '.collect($exception->errors())->flatten()->first()); }
            if (count($resolved) > self::MAX_ROWS) throw new \RuntimeException('A file may contain at most '.self::MAX_ROWS.' data rows.');
        }
        if (!$resolved) throw new \RuntimeException('The file has no makeup class data rows.');
        return $resolved;
    }

    private function id(string $value, int $line, string $label, bool $optional = false): ?int
    {
        $value = $this->choiceValue($value);
        if ($value === '' && $optional) return null;
        $normal = ltrim($value, '0');
        if ($value === '' || !ctype_digit($value) || $normal === '' || strlen($normal) > 18) throw new \RuntimeException("Row {$line}: enter a valid {$label} from the template lookup sheet.");
        return (int) $normal;
    }

    private function choiceValue(string $value): string
    {
        // Lookup sheet options start with the ID/code followed by a label.
        return trim(explode(' | ', $value, 2)[0]);
    }

    private function date(string $value, int $line): string
    {
        if (is_numeric($value) && floor((float) $value) === (float) $value && (float) $value >= 61 && (float) $value <= 2958465) {
            return Carbon::create(1899, 12, 30, 0, 0, 0, 'UTC')->addDays((int) $value)->toDateString();
        }
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date && $date->format($format) === $value) return $date->format('Y-m-d');
        }
        throw new \RuntimeException("Row {$line}: enter the date as YYYY-MM-DD or DD/MM/YYYY.");
    }

    private function time(string $value, int $line): string
    {
        if ($value !== '' && is_numeric($value) && (float) $value >= 0 && (float) $value < 1) {
            $minutes = (float) $value * 1440;
            if (abs($minutes - round($minutes)) < 0.01 && round($minutes) < 1440) return sprintf('%02d:%02d', intdiv((int) round($minutes), 60), (int) round($minutes) % 60);
        }
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::00)?$/', $value, $match)) return sprintf('%02d:%s', (int) $match[1], $match[2]);
        if (preg_match('/^(1[0-2]|0?[1-9]):([0-5]\d)\s*(AM|PM)$/i', $value, $match)) return sprintf('%02d:%s', ((int) $match[1] % 12) + (strtoupper($match[3]) === 'PM' ? 12 : 0), $match[2]);
        throw new \RuntimeException("Row {$line}: enter a valid start and end time, for example 09:30 or 2:30 PM.");
    }
}
