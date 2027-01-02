@extends('layouts.master')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    @if(session('routine_conflict_token'))
        <div class="rounded-xl border border-red-200 bg-red-50 p-4 text-red-900"><p>Import বন্ধ হয়েছে। কোনো routine save হয়নি। নিচে conflict-এর বিস্তারিত দেখুন।</p><a class="mt-3 inline-block rounded bg-red-700 px-4 py-2 text-white" href="{{ route('roster.assignments.import.conflicts', session('routine_conflict_token')) }}">View conflict details</a></div>
    @endif
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">Import class routine</h1><p class="text-sm text-slate-500">Choose the routine period, then upload the completed Excel sheet.</p></div><a href="{{ route('roster.assignments.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back</a></div>
    <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900"><strong>সাপ্তাহিক export দিয়ে সময় পরিবর্তন:</strong> Routine Demo Data Export থেকে সাপ্তাহিক Excel download করুন। শুধু In Time ও Out Time পরিবর্তন করে এখানে upload করুন। একই Department ও date range নির্বাচন করুন; Session ও Semester ফাঁকা রাখুন। Assignment ID অনুযায়ী বর্তমান routine-এর শুধু সময় update হবে। আগের snapshot মিলতে হবে না; teacher বা room conflict হলে কোনো update হবে না।</div>
    <div class="rounded-xl border bg-white p-6"><a id="download-template" href="{{ route('roster.assignments.import.template') }}" class="inline-flex rounded bg-indigo-600 px-4 py-2 text-white">Download Excel template</a><p class="mt-3 text-sm text-slate-600">Select the Subject Code and, if applicable, Subject Section; Subject ID fills automatically. If the subject has no section, leave Subject Section blank. Save the workbook after Excel recalculates. Use the dropdowns for day, times, teacher, room, level, term, and section. The Room ID, Teacher Short Name, and Teacher Code columns are filled automatically. For a class taught by multiple teachers, enter their Teacher Codes in the same cell separated by a line break (Alt+Enter) or comma. If you enter multiple teacher names, put one name on each line in the same order as the codes. The automatic Teacher Code formula supports a single name; replace it with the codes for a shared class. Use the Teachers tab to check codes. If teachers share the same name, enter the correct Teacher Code manually using the Teachers tab. The Sections and Groups tabs list active options from all departments and batches. Choose the correct options for the department and batch you will select when uploading. Each teacher must have a unique numeric ZKT user ID. Enter an optional Group for any subject. Department is required. Batch, Session, Semester, and student Section/Group are optional for teacher schedules. Select a Batch to use student Section or Group. If selecting Session or Semester, select all three: Batch, Session, and Semester. Subjects may belong to any department; use the Subjects tab to check the subject department and teaching section.</p></div>
    <form method="POST" action="{{ route('roster.assignments.import.store') }}" enctype="multipart/form-data" class="rounded-xl border bg-white p-6">
        @csrf
        <div class="grid gap-5 md:grid-cols-2">
            <div><label>Department *</label><select required id="department" name="DepartmentID" class="mt-1 w-full rounded border p-2"><option value="">Select department</option>@foreach($departments as $department)<option value="{{ $department->DepartmentID }}" @selected(old('DepartmentID') == $department->DepartmentID)>{{ $department->DepartmentName }}</option>@endforeach</select></div>
            <div><label>Session (optional)</label><select id="session" name="SessionID" class="mt-1 w-full rounded border p-2"><option value="">Select session</option>@foreach($sessions as $session)<option value="{{ $session->SessionID }}" @selected(old('SessionID') == $session->SessionID)>{{ $session->SessionName }}</option>@endforeach</select></div>
            <div><label>Semester (optional)</label><select id="semester" name="SemesterID" class="mt-1 w-full rounded border p-2"><option value="">Select semester</option>@foreach($semesters as $semester)<option value="{{ $semester->SemesterID }}" @selected(old('SemesterID') == $semester->SemesterID)>{{ $semester->SemesterName }}</option>@endforeach</select></div>
            <div class="md:col-span-2"><label>Batch (optional)</label><select id="batch" name="BatchID" class="mt-1 w-full rounded border p-2"><option value="">Select department first</option>@foreach($batches as $batch)<option value="{{ $batch->BatchID }}" data-department="{{ $batch->DepartmentID }}" @selected(old('BatchID') == $batch->BatchID)>{{ $batch->BatchName }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">A complete Batch, Session, and Semester combination is saved for the main roster form. Teacher schedules can be imported without these fields.</p></div>
            <div><label>From date *</label><input required type="date" name="StartDate" value="{{ old('StartDate') }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label>To date *</label><input required type="date" name="EndDate" value="{{ old('EndDate') }}" class="mt-1 w-full rounded border p-2"></div>
            <div class="md:col-span-2"><label>Routine Excel file *</label><input required type="file" name="routine_file" accept=".xlsx,.csv" class="mt-1 w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">Maximum 5 MB. Exact existing classes are left unchanged. The same teacher, subject and room at different non-overlapping times are treated as separate classes. To change the time of an existing class, use Bulk Routine Update and select its assignment ID; changing the Excel time creates a new class if there is no conflict. Conflicting time slots stop the entire import. Up to two different teachers can share an identical class regardless of subject type.</p></div>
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
department.addEventListener('change', filterBatches);
session.addEventListener('change', filterBatches);
semester.addEventListener('change', filterBatches);
filterBatches();
</script>
@endsection
