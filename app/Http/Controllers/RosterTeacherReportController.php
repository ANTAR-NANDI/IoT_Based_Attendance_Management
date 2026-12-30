<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Support\ReportFilters;

class RosterTeacherReportController extends RosterReportController
{
    public function index(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate([
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
            'RosterPersonIDs' => ['nullable', 'array'],
            'RosterPersonIDs.*' => ['exists:tblRosterPerson,RosterPersonID'],
        ]);
        $fromDate = $request->input('from_date', now()->toDateString());
        $toDate = $request->input('to_date', $fromDate);
        $people = DB::table('tblRosterPerson')->where(function ($query) {
            $query->where('CampusRole', '!=', 'Student')->orWhereNull('CampusRole');
        })->orderBy('PersonName')->orderBy('RosterPersonID')->get();
        $personIds = collect($request->input('RosterPersonIDs', []))->map(fn ($id) => (int) $id)->unique()->values();
        $selectedPeople = $people->whereIn('RosterPersonID', $personIds->all())->values();
        $rows = $personIds->isNotEmpty()
            ? $this->attendanceRows($fromDate, $toDate, fn ($query) => $query->whereIn('ra.RosterPersonID', $personIds->all()), $filters)
            : collect();
        $matrix = $this->scheduleMatrix($rows);
        $counted = $rows->where('Status', '!=', 'Holiday');
        $summary = [
            'Assigned' => $counted->whereIn('AssignmentType', ['Class Duty', 'Makeup Class', 'Rescheduled Class'])->count(),
            'Taken' => $counted->whereIn('Status', ['Present', 'No Punch-out'])->count(),
            'Missed' => $counted->whereIn('Status', ['Absent', 'Late - Absent'])->count(),
            'Makeup' => $counted->where('AssignmentType', 'Makeup Class')->count(),
        ];

        return view('roster.reports.teacher', compact('fromDate', 'toDate', 'people', 'personIds', 'selectedPeople', 'rows', 'matrix', 'summary'));
    }

    public function exportPdf(Request $request)
    {
        $filters = ReportFilters::validate($request);
        $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'RosterPersonIDs' => ['required', 'array', 'min:1'],
            'RosterPersonIDs.*' => ['exists:tblRosterPerson,RosterPersonID'],
        ]);
        $fromDate = $request->from_date;
        $toDate = $request->to_date;
        $personIds = collect($request->RosterPersonIDs)->map(fn ($id) => (int) $id)->unique()->values();
        $selectedPeople = DB::table('tblRosterPerson')->whereIn('RosterPersonID', $personIds)->orderBy('PersonName')->get();
        $rows = $this->attendanceRows($fromDate, $toDate, fn ($query) => $query->whereIn('ra.RosterPersonID', $personIds->all()), $filters);
        $matrix = $this->scheduleMatrix($rows);
        $title = 'Faculty-wise Attendance Report';
        $subtitle = $selectedPeople->pluck('PersonName')->join(', ').' - '.\Carbon\Carbon::parse($fromDate)->format('d M Y').' to '.\Carbon\Carbon::parse($toDate)->format('d M Y');
        return Pdf::loadView('roster.reports.teacher-matrix-pdf', compact('matrix', 'selectedPeople', 'title', 'subtitle'))
            ->setPaper('a4', 'portrait')
            ->stream("teacher-attendance-{$fromDate}-to-{$toDate}.pdf");
    }

    private function scheduleMatrix($rows)
    {
        $slots = [];
        foreach ($rows as $row) {
            $key = $row['RosterDate'].'|'.$row['StartRaw'].'|'.$row['EndRaw'];
            if (!isset($slots[$key])) {
                $slots[$key] = [
                    'Date' => $row['RosterDate'],
                    'Start' => $row['Start'],
                    'End' => $row['End'],
                    'StartRaw' => $row['StartRaw'],
                    'people' => [],
                ];
            }
            $slots[$key]['people'][$row['RosterPersonID']] = $row;
        }
        uasort($slots, fn ($left, $right) => strcmp($left['Date'].' '.$left['StartRaw'], $right['Date'].' '.$right['StartRaw']));
        return collect($slots)->values();
    }
}
