<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DataExportController extends Controller
{
    /** Whitelisted tables only; PDF is a data export, not a restorable database backup. */
    private const RECORDS_PER_PART = 100;
    private const EXPORTS = [
        'faculties' => ['Faculty and employees', 'tblRosterPerson', 'RosterPersonID', 'Faculty and employee records, including IDs and ZKT mappings.'],
        'routines' => ['Routines and roster duties', 'tblRosterAssignment', 'RosterAssignmentID', 'Dated routine, makeup and roster records, including related IDs.'],
        'departments' => ['Departments', 'tblDepartment', 'DepartmentID', 'Department names, codes and IDs.'],
        'designations' => ['Designations', 'tblDesignation', 'DesignationID', 'Designation names and IDs.'],
        'rooms' => ['Rooms', 'tblRosterLocation', 'RosterLocationID', 'Rooms and their linked device IDs.'],
        'devices' => ['Room devices', 'tblDevice', 'DeviceID', 'Device IDs, IP addresses and serial numbers.'],
        'sections' => ['Department sections', 'tblAcademicSection', 'AcademicSectionID', 'Department and batch sections.'],
        'subject-sections' => ['Subject sections', 'tblSubjectSection', 'SubjectSectionID', 'Teaching section names and IDs.'],
        'groups' => ['Groups', 'tblSubjectGroup', 'SubjectGroupID', 'Department and batch groups.'],
        'subjects' => ['Subjects', 'tblSubject', 'SubjectID', 'Subject codes, sections and department IDs.'],
        'batches' => ['Batches', 'tblBatch', 'BatchID', 'Batch names, IDs and department relationships.'],
        'sessions' => ['Sessions', 'tblSession', 'SessionID', 'Academic sessions.'],
        'semesters' => ['Semesters', 'tblSemester', 'SemesterID', 'Academic semesters.'],
    ];

    public function index(Request $request)
    {
        abort_unless($request->user()->hasPermission('permissions.manage'), 403);
        $exports = [];
        foreach (self::EXPORTS as $type => [$label, $table, $id, $description]) {
            $available = Schema::hasTable($table);
            $count = $available ? $this->query($type, $table)->count() : null;
            $exports[$type] = compact('label', 'description', 'available', 'count') + [
                'parts' => $count === null ? 0 : max(1, (int) ceil($count / self::RECORDS_PER_PART)),
            ];
        }
        return view('data-exports.index', ['exports' => $exports, 'recordsPerPart' => self::RECORDS_PER_PART]);
    }

    public function download(Request $request, string $type)
    {
        abort_unless($request->user()->hasPermission('permissions.manage'), 403);
        $export = self::EXPORTS[$type] ?? null;
        abort_unless($export, 404);
        [$label, $table, $id] = $export;
        abort_unless(Schema::hasTable($table), 404, 'This data table is unavailable.');
        $data = $request->validate(['part' => ['nullable', 'integer', 'min:1']]);
        $part = (int) ($data['part'] ?? 1);
        $columns = Schema::getColumnListing($table);
        $query = $this->query($type, $table);
        $total = (clone $query)->count();
        $parts = max(1, (int) ceil($total / self::RECORDS_PER_PART));
        if ($part > $parts) return back()->withErrors(['part' => "{$label} has only {$parts} PDF part(s)."]);
        $records = $query->select($columns)->orderBy($id)->offset(($part - 1) * self::RECORDS_PER_PART)->limit(self::RECORDS_PER_PART)->get();
        $recordsPerPart = self::RECORDS_PER_PART;
        return Pdf::loadView('data-exports.pdf', compact('label', 'columns', 'records', 'part', 'parts', 'total', 'recordsPerPart'))
            ->setPaper('a4', 'portrait')
            ->download('project-'.$type.'-part-'.$part.'-'.now()->format('Y-m-d-His').'.pdf')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    private function query(string $type, string $table): \Illuminate\Database\Query\Builder
    {
        $query = DB::table($table);
        if ($type === 'faculties') $query->where('CampusRole', '!=', 'Student');
        return $query;
    }
}
