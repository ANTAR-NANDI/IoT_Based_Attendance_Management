@extends('layouts.master')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>.select2-container{width:100%!important}.select2-selection--single{min-height:42px!important;padding:6px!important;border-color:#cbd5e1!important}</style>
@endpush

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Bulk Routine Update</h1><p class="text-sm text-slate-500">Filter class duties, select their assignment IDs, and update the faculty or time.</p></div>
        <a href="{{ route('roster.assignments.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back to routine</a>
    </div>

    <form method="GET" action="{{ route('roster.assignments.bulk.edit') }}" class="grid gap-4 rounded-xl border bg-white p-5 md:grid-cols-3 lg:grid-cols-6">
        <div><label for="bulk-from" class="block text-sm">From date *</label><input id="bulk-from" type="date" name="from_date" value="{{ $filters['from_date'] }}" required class="mt-1 w-full rounded border p-2"></div>
        <div><label for="bulk-to" class="block text-sm">To date *</label><input id="bulk-to" type="date" name="to_date" value="{{ $filters['to_date'] }}" required class="mt-1 w-full rounded border p-2"></div>
        <div><label for="bulk-day" class="block text-sm">Day</label><select id="bulk-day" name="day" class="mt-1 w-full rounded border p-2"><option value="">All days</option>@foreach(['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $i => $day)<option value="{{ $i }}" @selected((string) ($filters['day'] ?? '') === (string) $i)>{{ $day }}</option>@endforeach</select></div>
        <div><label for="bulk-department" class="block text-sm">Department</label><select id="bulk-department" name="department_id" class="mt-1 w-full rounded border p-2"><option value="">All departments</option>@foreach($departments as $department)<option value="{{ $department->DepartmentID }}" @selected($filters['department_id'] == $department->DepartmentID)>{{ $department->DepartmentName }}</option>@endforeach</select></div>
        <div><label for="bulk-subject" class="block text-sm">Subject</label><select id="bulk-subject" name="subject_id" class="bulk-search mt-1 w-full rounded border p-2"><option value="">All subjects</option>@foreach($subjects as $subject)<option value="{{ $subject->SubjectID }}" @selected($filters['subject_id'] == $subject->SubjectID)>{{ $subject->Code }} — {{ $subject->SubjectName }}{{ $subject->SubjectSectionName ? ' · '.$subject->SubjectSectionName : '' }} (ID {{ $subject->SubjectID }})</option>@endforeach</select></div>
        <div><label for="bulk-faculty" class="block text-sm">Current faculty</label><select id="bulk-faculty" name="faculty_id" class="bulk-search mt-1 w-full rounded border p-2"><option value="">All faculties</option>@foreach($faculties as $faculty)<option value="{{ $faculty->RosterPersonID }}" @selected($filters['faculty_id'] == $faculty->RosterPersonID)>{{ $faculty->PersonName }}{{ $faculty->EmployeeCode ? ' — '.$faculty->EmployeeCode : '' }}{{ $faculty->Status ? '' : ' (Inactive)' }}</option>@endforeach</select></div>
        <div><label for="bulk-filter-start" class="block text-sm">Current start time</label><input id="bulk-filter-start" type="time" name="filter_start_time" value="{{ $filters['filter_start_time'] }}" class="mt-1 w-full rounded border p-2"></div>
        <div><label for="bulk-filter-end" class="block text-sm">Current end time</label><input id="bulk-filter-end" type="time" name="filter_end_time" value="{{ $filters['filter_end_time'] }}" class="mt-1 w-full rounded border p-2"></div>
        <p class="text-xs text-slate-500 md:col-span-3 lg:col-span-4">Optional: match the existing start and/or end time to the minute.</p>
        <div class="flex gap-2 md:col-span-3 lg:col-span-6"><button class="rounded bg-indigo-600 px-4 py-2 text-white">Show routines</button><a href="{{ route('roster.assignments.bulk.edit') }}" class="rounded bg-slate-600 px-4 py-2 text-white">Reset</a></div>
    </form>

    @if($tooMany)<div class="rounded border border-amber-300 bg-amber-50 p-4 text-amber-900">More than 5,000 assignments match. Only the first 5,000 are shown; narrow the filters to work with the remaining assignments.</div>@endif
    <div class="rounded border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Only checked assignment IDs will be updated. Selecting past dates can change historical attendance reports. Active and Hold class duties are shown; cancelled and makeup classes are excluded.</div>
    <noscript><div class="rounded border border-red-300 bg-red-50 p-4 text-red-700">JavaScript is required to select and submit routines.</div></noscript>

    <form id="bulk-update-form" method="POST" action="{{ route('roster.assignments.bulk.update') }}" class="space-y-4">
        @csrf @method('PUT')
        @foreach($filters as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <input id="selected-json" type="hidden" name="selected_json" value="[]">
        <div class="grid gap-4 rounded-xl border bg-white p-5 md:grid-cols-3">
            <div><label for="new-faculty" class="block text-sm">New faculty <span class="text-slate-500">(optional)</span></label><select id="new-faculty" name="new_faculty_id" class="bulk-search mt-1 w-full rounded border p-2"><option value="">Keep current faculty</option>@foreach($faculties as $faculty)@if($faculty->Status && $faculty->CampusRole !== null)<option value="{{ $faculty->RosterPersonID }}" @selected(old('new_faculty_id') == $faculty->RosterPersonID)>{{ $faculty->PersonName }}{{ $faculty->EmployeeCode ? ' — '.$faculty->EmployeeCode : '' }}</option>@endif @endforeach</select></div>
            <div><label for="new-start" class="block text-sm">New start time <span class="text-slate-500">(optional)</span></label><input id="new-start" type="time" name="new_start_time" value="{{ old('new_start_time') }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label for="new-end" class="block text-sm">New end time <span class="text-slate-500">(optional)</span></label><input id="new-end" type="time" name="new_end_time" value="{{ old('new_end_time') }}" class="mt-1 w-full rounded border p-2"></div>
            <p class="text-xs text-slate-500 md:col-span-3">Leave faculty blank to keep it unchanged. Enter both times to change time; leave both blank to keep each class time.</p>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3"><p class="text-sm text-slate-600">{{ $rows->count() }} assignment(s) shown. <span id="selected-count">0</span> selected.</p><button type="submit" class="rounded bg-emerald-700 px-5 py-2 text-white">Update selected routines</button></div>
        <div class="overflow-x-auto rounded-xl border bg-white">
            <table class="min-w-full text-sm">
                <thead class="bg-slate-100 text-left"><tr><th class="p-3"><label class="whitespace-nowrap"><input id="select-all-routines" type="checkbox"> Select all shown</label></th><th class="p-3">Assignment ID</th><th class="p-3">Date / Day</th><th class="p-3">Department / Batch</th><th class="p-3">Subject</th><th class="p-3">Faculty</th><th class="p-3">Time</th><th class="p-3">Room</th><th class="p-3">Status</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        @php($snapshot = collect(['RosterDate', 'RosterPersonID', 'ProxyPersonID', 'SubjectID', 'RosterLocationID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID', 'StartTime', 'EndTime', 'CrossesMidnight', 'Status', 'RosterSeriesID', 'updated_at'])->mapWithKeys(fn ($field) => [$field => $row->$field ?? null])->all())
                        <tr class="border-t"><td class="p-3"><input class="routine-choice" type="checkbox" value="{{ $row->RosterAssignmentID }}" data-snapshot="{{ json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE) }}" aria-label="Select routine {{ $row->RosterAssignmentID }}"></td><td class="p-3 font-mono">{{ $row->RosterAssignmentID }}</td><td class="p-3">{{ \Carbon\Carbon::parse($row->RosterDate)->format('d M Y, D') }}</td><td class="p-3">{{ $row->DepartmentName ?: '—' }}<div class="text-xs text-slate-500">{{ $row->BatchName ?: 'No batch' }}{{ $row->AcademicSectionName ? ' · '.$row->AcademicSectionName : '' }}{{ $row->SubjectGroupName ? ' · '.$row->SubjectGroupName : '' }}</div></td><td class="p-3">{{ $row->SubjectCode ?: '—' }}{{ $row->SubjectSectionName ? ' · '.$row->SubjectSectionName : '' }}<div class="text-xs text-slate-500">{{ $row->SubjectName }}</div></td><td class="p-3">{{ $row->PersonName }}<div class="text-xs text-slate-500">{{ $row->EmployeeCode }}</div></td><td class="p-3 whitespace-nowrap">{{ \Carbon\Carbon::parse($row->StartTime)->format('h:i A') }} – {{ \Carbon\Carbon::parse($row->EndTime)->format('h:i A') }}{{ $row->CrossesMidnight ? ' next day' : '' }}</td><td class="p-3">{{ $row->LocationName ?: '—' }}</td><td class="p-3">{{ $row->Status }}</td></tr>
                    @empty
                        <tr><td colspan="9" class="p-8 text-center text-slate-500">No class duties match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
if (window.jQuery && jQuery.fn.select2) jQuery(function () { jQuery('.bulk-search').select2({width: '100%'}); });
(() => {
    const form = document.getElementById('bulk-update-form'), all = document.getElementById('select-all-routines');
    const choices = [...document.querySelectorAll('.routine-choice')], count = document.getElementById('selected-count');
    function refresh() { const selected = choices.filter(c => c.checked).length; count.textContent = selected; all.checked = choices.length > 0 && selected === choices.length; all.indeterminate = selected > 0 && selected < choices.length; }
    all.addEventListener('change', () => { choices.forEach(c => c.checked = all.checked); refresh(); });
    choices.forEach(c => c.addEventListener('change', refresh));
    form.addEventListener('submit', event => {
        const selected = choices.filter(c => c.checked).map(c => ({id: c.value, snapshot: JSON.parse(c.dataset.snapshot)}));
        const faculty = document.getElementById('new-faculty').value, start = document.getElementById('new-start').value, end = document.getElementById('new-end').value;
        if (!selected.length) { event.preventDefault(); alert('Select at least one routine.'); return; }
        if (!faculty && !start && !end) { event.preventDefault(); alert('Choose a new faculty, new time, or both.'); return; }
        if (Boolean(start) !== Boolean(end)) { event.preventDefault(); alert('Enter both the new start and end times.'); return; }
        document.getElementById('selected-json').value = JSON.stringify(selected);
        if (!confirm(`Update ${selected.length} selected routine assignment(s)? Past dates may affect historical attendance reports.`)) event.preventDefault();
    });
    refresh();
})();
</script>
@endpush
