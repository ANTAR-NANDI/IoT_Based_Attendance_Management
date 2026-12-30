@extends('layouts.master')
@section('content')
<div class="space-y-5">
    <div class="flex flex-wrap justify-between gap-3">
        <div><h1 class="text-2xl font-bold">Makeup Class Report</h1><p class="text-sm text-slate-500">Review scheduled makeup classes. Status indicates the schedule status.</p></div>
        @if(auth()->user()->hasPermission('report.download'))<div class="flex gap-2"><a href="{{ route('reports.makeup-classes.csv', request()->query()) }}" class="rounded bg-emerald-700 px-4 py-2 text-white">Download CSV</a><a href="{{ route('reports.makeup-classes.pdf', request()->query()) }}" class="rounded bg-red-700 px-4 py-2 text-white">Export PDF</a></div>@endif
    </div>
    @if($errors->any())<div class="rounded bg-red-50 p-4 text-red-700">{{ $errors->first() }}</div>@endif
    <form method="GET" class="grid gap-3 rounded-xl border bg-white p-5 md:grid-cols-4">
        <div><label for="from_date">From date</label><input id="from_date" type="date" name="from_date" value="{{ request('from_date') }}" class="mt-1 w-full rounded border p-2"></div>
        <div><label for="to_date">To date</label><input id="to_date" type="date" name="to_date" value="{{ request('to_date') }}" class="mt-1 w-full rounded border p-2"></div>
        <div><label for="teacher">Faculty</label><select id="teacher" name="RosterPersonID" class="mt-1 w-full rounded border p-2"><option value="">All faculty</option>@foreach($people as $person)<option value="{{ $person->RosterPersonID }}" @selected(request('RosterPersonID') == $person->RosterPersonID)>{{ $person->PersonName }}{{ !$person->Status ? ' (Inactive)' : '' }}</option>@endforeach</select></div>
        <div><label for="search">Subject or faculty</label><input id="search" name="search" value="{{ request('search') }}" placeholder="Name or course code" class="mt-1 w-full rounded border p-2"></div>
        <div><label for="department">Department</label><select id="department" name="DepartmentID" class="mt-1 w-full rounded border p-2"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->DepartmentID }}" @selected(request('DepartmentID') == $d->DepartmentID)>{{ $d->DepartmentName }}</option>@endforeach</select></div>
        <div><label for="report-subject">Subject</label><select id="report-subject" name="SubjectID" class="mt-1 w-full rounded border p-2"><option value="">All subjects</option>@foreach($subjects as $s)<option value="{{ $s->SubjectID }}" @selected(request('SubjectID') == $s->SubjectID)>{{ $s->Code }} — {{ $s->SubjectName }}</option>@endforeach</select></div>
        <div><label for="report-room">Room</label><select id="report-room" name="RosterLocationID" class="mt-1 w-full rounded border p-2"><option value="">All rooms</option>@foreach($locations as $room)<option value="{{ $room->RosterLocationID }}" @selected(request('RosterLocationID') == $room->RosterLocationID)>{{ $room->LocationName }}</option>@endforeach</select></div>
        <div><label for="batch">Batch</label><select id="batch" name="BatchID" class="mt-1 w-full rounded border p-2"><option value="">All batches</option>@foreach($batches as $b)<option data-department="{{ $b->DepartmentID }}" value="{{ $b->BatchID }}" @selected(request('BatchID') == $b->BatchID)>{{ $b->BatchName }}</option>@endforeach</select></div>
        <div><label for="section">Section</label><select id="section" name="AcademicSectionID" class="mt-1 w-full rounded border p-2"><option value="">All sections</option>@foreach($sections as $s)<option data-department="{{ $s->DepartmentID }}" data-batch="{{ $s->BatchID }}" value="{{ $s->AcademicSectionID }}" @selected(request('AcademicSectionID') == $s->AcademicSectionID)>{{ $s->AcademicSectionName }}</option>@endforeach</select></div>
        <div><label for="group">Group</label><select id="group" name="SubjectGroupID" class="mt-1 w-full rounded border p-2"><option value="">All groups</option>@foreach($groups as $g)<option data-department="{{ $g->DepartmentID }}" data-batch="{{ $g->BatchID }}" value="{{ $g->SubjectGroupID }}" @selected(request('SubjectGroupID') == $g->SubjectGroupID)>{{ $g->SubjectGroupName }}</option>@endforeach</select></div>
        <div><label for="status">Schedule status</label><select id="status" name="status" class="mt-1 w-full rounded border p-2"><option value="">All statuses</option>@foreach(['Active', 'Hold', 'Cancelled'] as $status)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $status }}</option>@endforeach</select></div>
        <div class="flex items-end gap-2"><button class="rounded bg-indigo-600 px-4 py-2 text-white">Filter</button><a href="{{ route('reports.makeup-classes') }}" class="rounded bg-slate-600 px-4 py-2 text-white">Reset</a></div>
    </form>
    <div class="overflow-x-auto rounded-xl border bg-white"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left"><tr><th class="p-3">Date / time</th><th class="p-3">Faculty</th><th class="p-3">Subject</th><th class="p-3">Department / batch</th><th class="p-3">Section / group</th><th class="p-3">Room</th><th class="p-3">Schedule status</th><th class="p-3">Remarks</th></tr></thead><tbody class="divide-y">
        @forelse($records as $record)<tr><td class="p-3 whitespace-nowrap">{{ $record->RosterDate }}<br>{{ substr($record->StartTime, 0, 5) }}–{{ substr($record->EndTime, 0, 5) }}</td><td class="p-3">{{ $record->PersonName ?: '—' }}</td><td class="p-3">{{ $record->Code }} — {{ $record->SubjectName }}</td><td class="p-3">{{ $record->DepartmentName }}<br>{{ $record->BatchName }}</td><td class="p-3">{{ $record->AcademicSectionName ?: 'All sections' }}<br>{{ $record->SubjectGroupName ?: 'All groups' }}</td><td class="p-3">{{ $record->LocationName ?: '—' }}</td><td class="p-3">{{ $record->Status }}</td><td class="p-3">{{ $record->Remarks ?: '—' }}</td></tr>@empty<tr><td colspan="8" class="p-8 text-center text-slate-500">No makeup classes match the selected filters.</td></tr>@endforelse
    </tbody></table><div class="p-4">{{ $records->links() }}</div></div>
</div>
@endsection
@push('scripts')
<script>
    const department = document.getElementById('department'), batch = document.getElementById('batch');
    function filterAudience() {
        for (const id of ['batch', 'section', 'group']) {
            const select = document.getElementById(id);
            [...select.options].slice(1).forEach(option => {
                const matches = (!department.value || option.dataset.department === department.value) && (id === 'batch' || !batch.value || option.dataset.batch === batch.value);
                option.hidden = option.disabled = !matches;
            });
            if (select.selectedOptions[0]?.disabled) select.value = '';
        }
    }
    department.addEventListener('change', filterAudience); batch.addEventListener('change', filterAudience); filterAudience();
</script>
@endpush
