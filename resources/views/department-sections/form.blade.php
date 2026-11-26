@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-2xl space-y-6"><div class="flex items-start justify-between"><div><h1 class="text-2xl font-bold">{{ $item ? 'Edit' : 'Add' }} Department Section</h1><p class="mt-1 text-sm text-slate-500">This is separate from Subject Sections such as Physics Part A/B.</p></div><a href="{{ route('department-sections.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back</a></div>
@if($errors->any())<div class="rounded border border-red-200 bg-red-50 p-4 text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<form method="POST" action="{{ $item ? route('department-sections.update', $item->AcademicSectionID) : route('department-sections.store') }}" class="rounded-xl border bg-white p-6">@csrf @if($item) @method('PUT') @endif<div class="grid gap-5"><div><label>Department *</label><select id="section-department" required name="DepartmentID" class="mt-1 w-full rounded border p-2"><option value="">Select department</option>@foreach($departments as $department)<option value="{{ $department->DepartmentID }}" @selected(old('DepartmentID', $item?->DepartmentID) == $department->DepartmentID)>{{ $department->DepartmentName }}</option>@endforeach</select></div><div><label>Batch *</label><select id="section-batch" required name="BatchID" class="mt-1 w-full rounded border p-2"><option value="">Select batch</option>@foreach($batches as $batch)<option value="{{ $batch->BatchID }}" data-department="{{ $batch->DepartmentID }}" @selected(old('BatchID', $item?->BatchID) == $batch->BatchID)>{{ $batch->BatchName }}{{ $batch->Status ? '' : ' (Inactive)' }}</option>@endforeach</select></div><div><label>Department Section *</label><input required name="AcademicSectionName" value="{{ old('AcademicSectionName', $item?->AcademicSectionName) }}" placeholder="For example: Section A" class="mt-1 w-full rounded border p-2"></div><div><label>Status</label><select name="Status" class="mt-1 w-full rounded border p-2"><option value="1" @selected(old('Status', $item?->Status ?? 1) == 1)>Active</option><option value="0" @selected(old('Status', $item?->Status) == 0)>Inactive</option></select></div></div><div class="mt-6 text-right"><button class="rounded bg-green-600 px-5 py-2 text-white">Save Department Section</button></div></form></div>
@endsection
@push('scripts')
<script>
    const sectionDepartment = document.getElementById('section-department');
    const sectionBatch = document.getElementById('section-batch');
    function filterSectionBatches() {
        [...sectionBatch.options].slice(1).forEach(option => { option.hidden = option.disabled = option.dataset.department !== sectionDepartment.value; });
        if (sectionBatch.selectedOptions[0]?.disabled) sectionBatch.value = '';
    }
    sectionDepartment.addEventListener('change', filterSectionBatches);
    filterSectionBatches();
</script>
@endpush
