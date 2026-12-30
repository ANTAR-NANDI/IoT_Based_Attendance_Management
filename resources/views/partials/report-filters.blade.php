@php($showReportFilters = $showReportFilters ?? ['department', 'subject', 'teacher', 'room'])
@php($reportFilterOptions = \App\Support\ReportFilters::options($showReportFilters))
@if(in_array('department', $showReportFilters))
<div><label class="text-xs font-semibold">Department</label><select name="filter_department" class="mt-1 w-full rounded border p-2"><option value="">All departments</option>@foreach($reportFilterOptions['departments'] as $item)<option value="{{ $item->DepartmentID }}" @selected((string) request('filter_department') === (string) $item->DepartmentID)>{{ $item->DepartmentName }}</option>@endforeach</select></div>
@endif
@if(in_array('subject', $showReportFilters))
<div><label class="text-xs font-semibold">Subject</label><select name="filter_subject" class="mt-1 w-full rounded border p-2"><option value="">All subjects</option>@foreach($reportFilterOptions['subjects'] as $item)<option value="{{ $item->SubjectID }}" @selected((string) request('filter_subject') === (string) $item->SubjectID)>{{ $item->Code }} — {{ $item->SubjectName }}{{ $item->SubjectSectionName ? ' · '.$item->SubjectSectionName : '' }}</option>@endforeach</select></div>
@endif
@if(in_array('teacher', $showReportFilters))
<div><label class="text-xs font-semibold">Faculty</label><select name="filter_teacher" class="mt-1 w-full rounded border p-2"><option value="">All faculties</option>@foreach($reportFilterOptions['teachers'] as $item)<option value="{{ $item->RosterPersonID }}" @selected((string) request('filter_teacher') === (string) $item->RosterPersonID)>{{ $item->PersonName }}{{ $item->EmployeeCode ? ' — '.$item->EmployeeCode : '' }}</option>@endforeach</select></div>
@endif
@if(in_array('room', $showReportFilters))
<div><label class="text-xs font-semibold">Room</label><select name="filter_room" class="mt-1 w-full rounded border p-2"><option value="">All rooms</option>@foreach($reportFilterOptions['rooms'] as $item)<option value="{{ $item->RosterLocationID }}" @selected((string) request('filter_room') === (string) $item->RosterLocationID)>{{ $item->LocationName }}</option>@endforeach</select></div>
@endif
