@extends('layouts.master')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">Import class routine</h1><p class="text-sm text-slate-500">Choose the routine period, then upload the completed Excel sheet.</p></div><a href="{{ route('roster.assignments.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back</a></div>
    <div class="rounded-xl border bg-white p-6"><a id="download-template" href="{{ route('roster.assignments.import.template') }}" class="inline-flex rounded bg-indigo-600 px-4 py-2 text-white">Download Excel template</a><p class="mt-3 text-sm text-slate-600">Choose the subject in the Subject selection dropdown (column D); Subject Code, Subject Section, and Subject ID fill automatically. You can also enter code and teaching section manually. If you change a filled code or section, choose the matching subject again. Save the workbook after Excel recalculates. Use the dropdowns for day, times, teacher, room, level, term, and section. The Room ID, Teacher Short Name, and Teacher Code columns are filled automatically. Select Department and Batch before downloading to include their active Sections and Groups in the dropdowns and reference tabs. Each teacher must have a unique numeric ZKT user ID. Enter an optional Group for any subject. Select the same department and batch before uploading. Subjects may belong to any department; use the Subjects tab to check the subject department and teaching section.</p></div>
    <form method="POST" action="{{ route('roster.assignments.import.store') }}" enctype="multipart/form-data" class="rounded-xl border bg-white p-6">
        @csrf
        <div class="grid gap-5 md:grid-cols-2">
            <div><label>Department *</label><select required id="department" name="DepartmentID" class="mt-1 w-full rounded border p-2"><option value="">Select department</option>@foreach($departments as $department)<option value="{{ $department->DepartmentID }}" @selected(old('DepartmentID') == $department->DepartmentID)>{{ $department->DepartmentName }}</option>@endforeach</select></div>
            <div><label>Session *</label><select required id="session" name="SessionID" class="mt-1 w-full rounded border p-2"><option value="">Select session</option>@foreach($sessions as $session)<option value="{{ $session->SessionID }}" @selected(old('SessionID') == $session->SessionID)>{{ $session->SessionName }}</option>@endforeach</select></div>
            <div><label>Semester *</label><select required id="semester" name="SemesterID" class="mt-1 w-full rounded border p-2"><option value="">Select semester</option>@foreach($semesters as $semester)<option value="{{ $semester->SemesterID }}" @selected(old('SemesterID') == $semester->SemesterID)>{{ $semester->SemesterName }}</option>@endforeach</select></div>
            <div class="md:col-span-2"><label>Batch *</label><select required id="batch" name="BatchID" class="mt-1 w-full rounded border p-2"><option value="">Select department first</option>@foreach($batches as $batch)<option value="{{ $batch->BatchID }}" data-department="{{ $batch->DepartmentID }}" @selected(old('BatchID') == $batch->BatchID)>{{ $batch->BatchName }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">This import saves the selected Department, Batch, Session, and Semester combination for the main roster form.</p></div>
            <div><label>From date *</label><input required type="date" name="StartDate" value="{{ old('StartDate') }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label>To date *</label><input required type="date" name="EndDate" value="{{ old('EndDate') }}" class="mt-1 w-full rounded border p-2"></div>
            <div class="md:col-span-2"><label>Routine Excel file *</label><input required type="file" name="routine_file" accept=".xlsx,.csv" class="mt-1 w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">Maximum 5 MB. The system validates every row before adding any routine record.</p></div>
        </div>
        <div class="mt-6 text-right"><button class="rounded bg-green-600 px-5 py-2 text-white">Validate and import routine</button></div>
    </form>
</div>
<script>
const department = document.getElementById('department');
const session = document.getElementById('session');
const semester = document.getElementById('semester');
const batch = document.getElementById('batch');
function filterBatches() {
    const departmentId = department.value;
    [...batch.options].forEach((option, index) => {
        if (!index) return;
        const show = option.dataset.department === departmentId;
        option.hidden = !show;
        option.disabled = !show;
    });
    if (batch.selectedOptions[0]?.hidden) batch.value = '';
    batch.options[0].text = departmentId ? 'Select batch' : 'Select department first';
}
document.getElementById('download-template').addEventListener('click', function (event) {
    if (!department.value || !batch.value) {
        event.preventDefault();
        alert('Select a department and batch before downloading the Excel template.');
        return;
    }
    const url = new URL(this.href, window.location.href);
    url.searchParams.set('DepartmentID', department.value);
    url.searchParams.set('BatchID', batch.value);
    this.href = url.toString();
});
department.addEventListener('change', filterBatches);
session.addEventListener('change', filterBatches);
semester.addEventListener('change', filterBatches);
filterBatches();
</script>
@endsection
