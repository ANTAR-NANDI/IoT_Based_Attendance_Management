@extends('layouts.master')
@section('content')
<div class="space-y-5">
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">Makeup Class View</h1><p class="text-sm text-slate-500">Search and review makeup class records.</p></div><a href="{{ route('makeup-classes.create') }}" class="rounded bg-indigo-600 px-4 py-2 text-white">+ Makeup Class Entry</a></div>
    @if(session('success'))<div class="rounded bg-green-50 p-4 text-green-700">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="rounded bg-red-50 p-4 text-red-700">{{ $errors->first() }}</div>@endif
    <form method="GET" class="grid gap-3 rounded-xl border bg-white p-5 md:grid-cols-4">
        <div><label>Teacher</label><select name="RosterPersonID" class="mt-1 w-full rounded border p-2"><option value="">All teachers</option>@foreach($people as $p)<option value="{{ $p->RosterPersonID }}" @selected(request('RosterPersonID') == $p->RosterPersonID)>{{ $p->PersonName }}</option>@endforeach</select></div>
        <div><label>Date</label><input type="date" name="date" value="{{ request('date') }}" class="mt-1 w-full rounded border p-2"></div>
        <div><label>Subject / course code</label><input name="search" value="{{ request('search') }}" placeholder="Search code or name" class="mt-1 w-full rounded border p-2"></div>
        <div><label>Department</label><select id="department" name="DepartmentID" class="mt-1 w-full rounded border p-2"><option value="">All departments</option>@foreach($departments as $d)<option value="{{ $d->DepartmentID }}" @selected(request('DepartmentID') == $d->DepartmentID)>{{ $d->DepartmentName }}</option>@endforeach</select></div>
        <div><label>Batch</label><select id="batch" name="BatchID" class="mt-1 w-full rounded border p-2"><option value="">All batches</option>@foreach($batches as $b)<option data-department="{{ $b->DepartmentID }}" value="{{ $b->BatchID }}" @selected(request('BatchID') == $b->BatchID)>{{ $b->BatchName }}</option>@endforeach</select></div>
        <div><label>Section</label><select id="section" name="AcademicSectionID" class="mt-1 w-full rounded border p-2"><option value="">All sections</option>@foreach($sections as $s)<option data-department="{{ $s->DepartmentID }}" data-batch="{{ $s->BatchID }}" value="{{ $s->AcademicSectionID }}" @selected(request('AcademicSectionID') == $s->AcademicSectionID)>{{ $s->AcademicSectionName }}</option>@endforeach</select></div>
        <div><label>Group</label><select id="group" name="SubjectGroupID" class="mt-1 w-full rounded border p-2"><option value="">All groups</option>@foreach($groups as $g)<option data-department="{{ $g->DepartmentID }}" data-batch="{{ $g->BatchID }}" value="{{ $g->SubjectGroupID }}" @selected(request('SubjectGroupID') == $g->SubjectGroupID)>{{ $g->SubjectGroupName }}</option>@endforeach</select></div>
        <div class="self-end flex gap-2"><button class="rounded bg-indigo-600 px-4 py-2 text-white">Filter</button><a class="rounded bg-slate-500 px-4 py-2 text-white" href="{{ route('makeup-classes.index') }}">Reset</a></div>
    </form>
    <div class="overflow-x-auto rounded-xl border bg-white"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left"><tr><th class="p-3">Date / time</th><th class="p-3">Teacher</th><th class="p-3">Subject</th><th class="p-3">Department / batch</th><th class="p-3">Section / group</th><th class="p-3">Room / status</th><th class="p-3">Actions</th></tr></thead><tbody class="divide-y">
        @forelse($records as $record)<tr><td class="p-3">{{ $record->RosterDate }}<br>{{ substr($record->StartTime,0,5) }}–{{ substr($record->EndTime,0,5) }}</td><td class="p-3">{{ $record->PersonName }}</td><td class="p-3">{{ $record->Code }} — {{ $record->SubjectName }}</td><td class="p-3">{{ $record->DepartmentName }}<br>{{ $record->BatchName }}</td><td class="p-3">{{ $record->AcademicSectionName ?: 'All sections' }}<br>{{ $record->SubjectGroupName ?: 'All groups' }}</td><td class="p-3">{{ $record->LocationName }}<br>{{ $record->Status }}</td><td class="p-3 whitespace-nowrap"><a class="text-indigo-600" href="{{ route('makeup-classes.show', $record->RosterAssignmentID) }}">Details</a> <a class="ml-2 text-blue-600" href="{{ route('makeup-classes.edit', $record->RosterAssignmentID) }}">Edit</a><form class="inline" method="POST" action="{{ route('makeup-classes.destroy', $record->RosterAssignmentID) }}" onsubmit="return confirm('Delete this makeup class?')">@csrf @method('DELETE')<button class="ml-2 text-red-600">Delete</button></form></td></tr>@empty<tr><td colspan="7" class="p-8 text-center text-slate-500">No makeup classes found.</td></tr>@endforelse
    </tbody></table><div class="p-4">{{ $records->links() }}</div></div>
</div>
@endsection
@push('scripts')
<script>
    const department = document.getElementById('department'), batch = document.getElementById('batch');
    function filterAudience() { for (const id of ['batch','section','group']) { const select = document.getElementById(id); [...select.options].slice(1).forEach(option => { const ok = !!department.value && option.dataset.department === department.value && (id === 'batch' || !batch.value || option.dataset.batch === batch.value); option.hidden = option.disabled = !ok; }); if (select.selectedOptions[0]?.disabled) select.value = ''; } }
    department.addEventListener('change', filterAudience); batch.addEventListener('change', filterAudience); filterAudience();
</script>
@endpush
