<?php

namespace App\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubjectRoutineReportController extends RosterReportController
{
    public function index(Request $request)
    {
        [$fromDate, $toDate, $subjectId] = $this->filters($request);
        $subjects = $this->subjects();
        $rows = $subjectId ? $this->rows($fromDate, $toDate, $subjectId) : collect();
        return view('roster.reports.subject-routine', compact('fromDate', 'toDate', 'subjectId', 'subjects', 'rows'));
    }

    public function exportPdf(Request $request)
    {
        [$fromDate, $toDate, $subjectId] = $this->filters($request);
        abort_unless($subjectId, 422, 'Select a subject.');
        $subject = $this->subjects()->firstWhere('SubjectID', $subjectId);
        $rows = $this->rows($fromDate, $toDate, $subjectId);
        return Pdf::loadView('roster.reports.subject-routine-pdf', compact('fromDate', 'toDate', 'subject', 'rows'))
            ->setPaper('a4', 'landscape')->download("subject-routine-{$fromDate}-to-{$toDate}.pdf");
    }

    private function filters(Request $request): array
    {
        $request->validate(['from_date' => ['nullable', 'date'], 'to_date' => ['nullable', 'date', 'after_or_equal:from_date'], 'SubjectID' => ['nullable', 'exists:tblSubject,SubjectID']]);
        return [$request->input('from_date', now()->toDateString()), $request->input('to_date', $request->input('from_date', now()->toDateString())), $request->filled('SubjectID') ? (int) $request->SubjectID : null];
    }

    private function subjects()
    {
        return DB::table('tblSubject as subject')->join('tblDepartment as dept', 'subject.DepartmentID', '=', 'dept.DepartmentID')->join('tblSubjectSection as section', 'subject.SubjectSectionID', '=', 'section.SubjectSectionID')->orderBy('subject.Code')->orderBy('section.SubjectSectionName')->get(['subject.SubjectID', 'subject.Code', 'subject.SubjectName', 'section.SubjectSectionName', 'dept.DepartmentName']);
    }

    private function rows(string $fromDate, string $toDate, int $subjectId)
    {
        return $this->attendanceRows($fromDate, $toDate, fn ($query) => $query->where('ra.SubjectID', $subjectId)->whereIn('ra.AssignmentType', ['Class Duty', 'Makeup Class', 'Rescheduled Class']))->reject(fn ($row) => $row['Status'] === 'Holiday')->values();
    }
}
