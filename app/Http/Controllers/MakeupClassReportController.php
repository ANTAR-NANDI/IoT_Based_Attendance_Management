<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Barryvdh\DomPDF\Facade\Pdf;

class MakeupClassReportController extends MakeupClassController
{
    public function index(Request $request)
    {
        $records = $this->reportQuery($request)->paginate(30)->withQueryString();

        $options = $this->options();
        $options['people'] = DB::table('tblRosterPerson')->where('CampusRole', 'Faculty')->orderBy('PersonName')->get();

        return view('reports.makeup-classes', $options + compact('records'));
    }

    public function export(Request $request)
    {
        $query = $this->reportQuery($request);

        return response()->streamDownload(function () use ($query) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Date', 'Start time', 'End time', 'Faculty', 'Subject code', 'Subject', 'Department', 'Batch', 'Section', 'Group', 'Room', 'Schedule status', 'Remarks']);
            foreach ($query->cursor() as $record) {
                $values = [$record->RosterDate, $record->StartTime, $record->EndTime, $record->PersonName, $record->Code, $record->SubjectName, $record->DepartmentName, $record->BatchName, $record->AcademicSectionName ?: 'All sections', $record->SubjectGroupName ?: 'All groups', $record->LocationName, $record->Status, $record->Remarks];
                fputcsv($output, array_map(function ($value) {
                    $value = (string) ($value ?? '');
                    return preg_match('/^[\t\r\n]|^[\s\x00-\x1f]*[=+\-@]/u', $value) ? "'".$value : $value;
                }, $values));
            }
            fclose($output);
        }, 'makeup-class-report.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportPdf(Request $request)
    {
        $records = $this->reportQuery($request)->get();
        return Pdf::loadView('reports.makeup-classes-pdf', compact('records'))->setPaper('a4', 'landscape')->download('makeup-class-report.pdf');
    }

    private function reportQuery(Request $request)
    {
        $input = $request->validate([
            'from_date' => ['nullable', 'date_format:Y-m-d'],
            'to_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'search' => ['nullable', 'string', 'max:100'],
            'RosterPersonID' => ['nullable', 'integer'], 'DepartmentID' => ['nullable', 'integer'],
            'SubjectID' => ['nullable', 'integer', 'exists:tblSubject,SubjectID'], 'RosterLocationID' => ['nullable', 'integer', 'exists:tblRosterLocation,RosterLocationID'],
            'BatchID' => ['nullable', 'integer'], 'AcademicSectionID' => ['nullable', 'integer'],
            'SubjectGroupID' => ['nullable', 'integer'], 'status' => ['nullable', Rule::in(['Active', 'Hold', 'Cancelled'])],
        ]);
        $query = $this->query();
        foreach (['RosterPersonID', 'DepartmentID', 'SubjectID', 'RosterLocationID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID'] as $field) {
            if (!empty($input[$field])) $query->where('a.'.$field, $input[$field]);
        }
        if (!empty($input['from_date'])) $query->where('a.RosterDate', '>=', $input['from_date']);
        if (!empty($input['to_date'])) $query->where('a.RosterDate', '<=', $input['to_date']);
        if (!empty($input['status'])) $query->where('a.Status', $input['status']);
        if (!empty($input['search'])) {
            $search = '%'.$input['search'].'%';
            $query->where(fn ($q) => $q->where('c.Code', 'like', $search)->orWhere('c.SubjectName', 'like', $search)->orWhere('p.PersonName', 'like', $search));
        }

        return $query->orderByDesc('a.RosterDate')->orderBy('a.StartTime')->orderBy('a.RosterAssignmentID');
    }
}
