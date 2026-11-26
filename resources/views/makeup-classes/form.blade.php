@extends('layouts.master')
@section('content')
<div class="max-w-5xl space-y-5">
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">{{ $item ? 'Edit' : 'Add' }} Makeup Class</h1><p class="text-sm text-slate-500">Select the audience for this class. Section and group are optional and independent.</p></div><a class="rounded bg-slate-700 px-4 py-2 text-white" href="{{ route('makeup-classes.index') }}">View classes</a></div>
    @if($item?->MakeupOfRosterAssignmentID)<div class="rounded bg-amber-50 p-4 text-sm text-amber-900">This makeup is linked to an original class. Its teacher, department, batch and subject must remain the same.</div>@endif
    @if($item?->SubjectGroupID)<div class="rounded bg-amber-50 p-4 text-sm text-amber-900">Current group: {{ $item->SubjectGroupName }}. If it is unavailable below, assign it to this department and batch in Group Management before saving, or explicitly confirm all groups.</div>@endif
    @if($errors->any())<div class="rounded bg-red-50 p-4 text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form method="POST" action="{{ $item ? route('makeup-classes.update', $item->RosterAssignmentID) : route('makeup-classes.store') }}" class="rounded-xl border bg-white p-6">@csrf @if($item) @method('PUT') @endif
        <div class="grid gap-4 md:grid-cols-2">
            <div><label>Teacher *</label><select required name="RosterPersonID" class="mt-1 w-full rounded border p-2"><option value="">Select teacher</option>@foreach($people as $p)<option value="{{ $p->RosterPersonID }}" @selected(old('RosterPersonID', $item?->RosterPersonID) == $p->RosterPersonID)>{{ $p->PersonName }}</option>@endforeach</select></div>
            <div><label>Date *</label><input required type="date" name="RosterDate" value="{{ old('RosterDate', $item?->RosterDate ?? now()->toDateString()) }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label>Department *</label><select required id="department" name="DepartmentID" class="mt-1 w-full rounded border p-2"><option value="">Select department</option>@foreach($departments as $d)<option value="{{ $d->DepartmentID }}" @selected(old('DepartmentID', $item?->DepartmentID) == $d->DepartmentID)>{{ $d->DepartmentName }}</option>@endforeach</select></div>
            <div><label>Batch *</label><select required id="batch" name="BatchID" class="mt-1 w-full rounded border p-2"><option value="">Select batch</option>@foreach($batches as $b)@if($b->Status)<option data-department="{{ $b->DepartmentID }}" value="{{ $b->BatchID }}" @selected(old('BatchID', $item?->BatchID) == $b->BatchID)>{{ $b->BatchName }}</option>@endif @endforeach</select></div>
            <div><label>Section</label><select id="section" name="AcademicSectionID" class="mt-1 w-full rounded border p-2"><option value="">All sections</option>@foreach($sections as $s)@if($s->Status)<option data-department="{{ $s->DepartmentID }}" data-batch="{{ $s->BatchID }}" value="{{ $s->AcademicSectionID }}" @selected(old('AcademicSectionID', $item?->AcademicSectionID) == $s->AcademicSectionID)>{{ $s->AcademicSectionName }}</option>@endif @endforeach</select></div>
            <div><label>Group</label><select id="group" name="SubjectGroupID" class="mt-1 w-full rounded border p-2"><option value="">All groups</option>@foreach($groups as $g)@if($g->Status)<option data-department="{{ $g->DepartmentID }}" data-batch="{{ $g->BatchID }}" value="{{ $g->SubjectGroupID }}" @selected(old('SubjectGroupID', $item?->SubjectGroupID) == $g->SubjectGroupID)>{{ $g->SubjectGroupName }}</option>@endif @endforeach</select><p class="mt-1 text-xs text-slate-500">Groups are managed under Group Management for each department and batch.</p></div>
            @if($item?->SubjectGroupID)<div><label><input type="checkbox" name="clear_group" value="1" @checked(old('clear_group'))> Confirm changing the current group to all groups</label></div>@endif
            <div><label>Subject / course code *</label><select required id="subject" name="SubjectID" class="mt-1 w-full rounded border p-2"><option value="">Select subject</option>@foreach($subjects as $s)<option data-department="{{ $s->DepartmentID }}" value="{{ $s->SubjectID }}" @selected(old('SubjectID', $item?->SubjectID) == $s->SubjectID)>{{ $s->Code }} — {{ $s->SubjectName }}{{ $s->Section ? ' · '.$s->Section : '' }}</option>@endforeach</select></div>
            <div><label>Room *</label><select required name="RosterLocationID" class="mt-1 w-full rounded border p-2"><option value="">Select room</option>@foreach($locations as $l)<option value="{{ $l->RosterLocationID }}" @selected(old('RosterLocationID', $item?->RosterLocationID) == $l->RosterLocationID)>{{ $l->LocationName }}</option>@endforeach</select></div>
            <div><label>Start time *</label><input required type="time" name="StartTime" value="{{ old('StartTime', $item ? substr($item->StartTime, 0, 5) : '') }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label>End time *</label><input required type="time" name="EndTime" value="{{ old('EndTime', $item ? substr($item->EndTime, 0, 5) : '') }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label>Status</label><select name="Status" class="mt-1 w-full rounded border p-2">@foreach(['Active','Hold','Cancelled'] as $status)<option @selected(old('Status', $item?->Status ?? 'Active') == $status)>{{ $status }}</option>@endforeach</select></div>
            <div><label>Remarks</label><input name="Remarks" maxlength="255" value="{{ old('Remarks', $item?->Remarks) }}" class="mt-1 w-full rounded border p-2"></div>
        </div><div class="mt-6 text-right"><button class="rounded bg-green-600 px-5 py-2 text-white">Save makeup class</button></div>
    </form>
</div>
@endsection
@push('scripts')
<script>
    const department = document.getElementById('department'), batch = document.getElementById('batch');
    function filterAudience() {
        for (const id of ['batch','section','group','subject']) {
            const select = document.getElementById(id);
            [...select.options].slice(1).forEach(option => { const ok = option.dataset.department === department.value && (!['section','group'].includes(id) || option.dataset.batch === batch.value); option.hidden = option.disabled = !ok; });
            if (select.selectedOptions[0]?.disabled) select.value = '';
        }
    }
    department.addEventListener('change', filterAudience); batch.addEventListener('change', filterAudience); filterAudience();
</script>
@endpush
