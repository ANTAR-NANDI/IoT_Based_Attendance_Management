<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportFilters
{
    public static function validate(Request $request): array
    {
        return $request->validate([
            'filter_department' => ['nullable', 'integer', 'exists:tblDepartment,DepartmentID'],
            'filter_subject' => ['nullable', 'integer', 'exists:tblSubject,SubjectID'],
            'filter_teacher' => ['nullable', 'integer', 'exists:tblRosterPerson,RosterPersonID'],
            'filter_room' => ['nullable', 'integer', 'exists:tblRosterLocation,RosterLocationID'],
        ]);
    }

    public static function apply($query, array $filters, string $alias = 'ra'): void
    {
        foreach (['filter_department' => 'DepartmentID', 'filter_subject' => 'SubjectID', 'filter_teacher' => 'RosterPersonID', 'filter_room' => 'RosterLocationID'] as $key => $field) {
            if (!empty($filters[$key])) $query->where($alias.'.'.$field, $filters[$key]);
        }
    }

    public static function options(array $show = ['department', 'subject', 'teacher', 'room']): array
    {
        return [
            'departments' => in_array('department', $show) ? DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']) : collect(),
            'subjects' => in_array('subject', $show) ? DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ss', 'ss.SubjectSectionID', '=', 's.SubjectSectionID')->orderBy('s.Code')->get(['s.SubjectID', 's.Code', 's.SubjectName', 'ss.SubjectSectionName']) : collect(),
            'teachers' => in_array('teacher', $show) ? DB::table('tblRosterPerson')->where(fn ($q) => $q->where('CampusRole', '!=', 'Student')->orWhereNull('CampusRole'))->orderBy('PersonName')->get(['RosterPersonID', 'PersonName', 'EmployeeCode']) : collect(),
            'rooms' => in_array('room', $show) ? DB::table('tblRosterLocation')->orderBy('LocationName')->get(['RosterLocationID', 'LocationName']) : collect(),
        ];
    }
}
