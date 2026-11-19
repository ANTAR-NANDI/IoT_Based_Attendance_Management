<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TeacherClassLoadReportController extends RosterReportController
{
    public function index(Request $request)
    {
        [$fromDate, $toDate, $teacherId] = $this->filters($request);
        $people = DB::table('tblRosterPerson')->where('Status', 1)->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'RoleName']);
        $rows = $this->reportRows($fromDate, $toDate, $teacherId);
        $summary = $this->summary($rows);
        return view('roster.reports.teacher-class-load', compact('fromDate', 'toDate', 'teacherId', 'people', 'rows', 'summary'));
    }

    public function exportPdf(Request $request)
    {
        [$fromDate, $toDate, $teacherId] = $this->filters($request);
        $rows = $this->reportRows($fromDate, $toDate, $teacherId);
        $summary = $this->summary($rows);
        $teacherName = $teacherId ? DB::table('tblRosterPerson')->where('RosterPersonID', $teacherId)->value('PersonName') : 'All teachers';
        $fromLabel = Carbon::parse($fromDate)->format('d M Y');
        $toLabel = Carbon::parse($toDate)->format('d M Y');
        return Pdf::loadView('roster.reports.teacher-class-load-pdf', compact('fromDate', 'toDate', 'fromLabel', 'toLabel', 'teacherName', 'rows', 'summary'))
            ->setPaper('a4', 'landscape')
            ->download("teacher-class-load-{$fromDate}-to-{$toDate}.pdf");
    }

    private function filters(Request $request): array
    {
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'RosterPersonID' => ['nullable', 'exists:tblRosterPerson,RosterPersonID'],
        ]);
        $fromDate = $request->input('from_date', now()->startOfMonth()->toDateString());
        $toDate = $request->input('to_date', now()->toDateString());
        return [$fromDate, $toDate, $request->filled('RosterPersonID') ? (int) $request->RosterPersonID : null];
    }

    private function reportRows(string $fromDate, string $toDate, ?int $teacherId)
    {
        $classes = $this->attendanceRows($fromDate, $toDate, function ($query) use ($teacherId) {
            $query->where('ra.AssignmentType', 'Class Duty')->whereNotNull('ra.SubjectID');
            if ($teacherId) $query->where('ra.RosterPersonID', $teacherId);
        })->reject(fn ($row) => $row['Status'] === 'Holiday')->values();

        $sourceIds = $classes->pluck('RosterAssignmentID')->map(fn ($id) => (int) $id)->all();
        $makeupAssignments = $sourceIds ? DB::table('tblRosterAssignment')
            ->whereIn('MakeupOfRosterAssignmentID', $sourceIds)->where('AssignmentType', 'Makeup Class')->where('Status', 'Active')
            ->get(['RosterAssignmentID', 'MakeupOfRosterAssignmentID', 'RosterDate']) : collect();
        $makeups = collect();
        if ($makeupAssignments->isNotEmpty()) {
            $makeups = $this->attendanceRows(
                $makeupAssignments->min('RosterDate'),
                $makeupAssignments->max('RosterDate'),
                fn ($query) => $query->whereIn('ra.RosterAssignmentID', $makeupAssignments->pluck('RosterAssignmentID')->all())
            )->keyBy('MakeupOfRosterAssignmentID');
        }
        $takenStatuses = ['Present', 'No Punch-out'];

        return $classes->groupBy(fn ($row) => $row['RosterPersonID'].'|'.$row['SubjectID'])->map(function ($items) use ($makeups, $takenStatuses) {
            $first = $items->first();
            $directTaken = $items->filter(fn ($row) => in_array($row['Status'], $takenStatuses, true))->count();
            $makeupTaken = $items->filter(function ($row) use ($makeups, $takenStatuses) {
                $makeup = $makeups->get($row['RosterAssignmentID']);
                return !in_array($row['Status'], $takenStatuses, true) && $makeup && in_array($makeup['Status'], $takenStatuses, true);
            })->count();
            $proxy = $items->where('Status', 'Proxy')->count();
            $scheduled = $items->count();
            return [
                'Teacher' => $first['PersonName'], 'RoleName' => $first['RoleName'],
                'Department' => $first['AcademicDepartmentName'], 'Batch' => $first['BatchName'],
                'Session' => $first['AcademicSession'], 'Semester' => $first['AcademicSemester'],
                'SubjectCode' => $first['SubjectCode'], 'SubjectName' => $first['SubjectName'], 'SubjectSectionID' => $first['SubjectSectionID'], 'SubjectSection' => $first['SubjectSection'],
                'Scheduled' => $scheduled, 'DirectTaken' => $directTaken, 'MakeupTaken' => $makeupTaken,
                'Taken' => $directTaken + $makeupTaken, 'Proxy' => $proxy,
                'NotTaken' => $scheduled - $directTaken - $makeupTaken,
            ];
        })->sortBy(['Teacher', 'SubjectCode'])->values();
    }

    private function summary($rows): array
    {
        return ['Scheduled' => $rows->sum('Scheduled'), 'Taken' => $rows->sum('Taken'), 'NotTaken' => $rows->sum('NotTaken'), 'MakeupTaken' => $rows->sum('MakeupTaken')];
    }
}
