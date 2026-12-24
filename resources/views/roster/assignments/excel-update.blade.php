@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div><h1 class="text-2xl font-bold">Routine Excel Upload</h1><p class="mt-1 text-sm text-slate-600">রুটিন ডাউনলোড করুন, Excel-এ পরিবর্তন করুন এবং আবার আপলোড করুন।</p></div>
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">উপর থেকে ডাউনলোড করা Excel-এ প্রতিটি তারিখের ক্লাস আলাদা row-তে থাকে। সাধারণ update-এর জন্য শুধু <strong>Date, Day, In Time ও Out Time</strong> পরিবর্তন করুন। Date ও Day মিলতে হবে। আগের তারিখের রুটিন পরিবর্তন করলে পুরোনো attendance report-ও বদলাতে পারে।</div>
    <form method="GET" action="{{ route('roster.assignments.excel.download') }}" class="rounded-xl border bg-white p-6">
        <h2 class="mb-2 text-lg font-semibold">Download existing routines</h2><p class="mb-4 text-sm text-slate-600">যে রুটিনগুলো Excel-এ দেখতে চান, নিচে তাদের department ও তারিখ নির্বাচন করুন। Subject, Teacher ও Day দিয়ে তালিকা আরও ছোট করতে পারেন।</p>
        <div class="grid gap-4 md:grid-cols-3">
            <div><label for="download-department" class="block text-sm font-semibold">Department *</label><select required id="download-department" name="department_id" class="mt-1 w-full rounded border p-2"><option value="">Select department</option>@foreach($departments as $d)<option value="{{ $d->DepartmentID }}">{{ $d->DepartmentName }}</option>@endforeach</select></div>
            <div><label for="download-from" class="block text-sm font-semibold">From date *</label><input required id="download-from" type="date" name="from_date" value="{{ now()->toDateString() }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label for="download-to" class="block text-sm font-semibold">To date *</label><input required id="download-to" type="date" name="to_date" value="{{ now()->copy()->endOfMonth()->toDateString() }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label class="block text-sm font-semibold">Subject</label><select name="subject_id" class="mt-1 w-full rounded border p-2"><option value="">All subjects</option>@foreach($subjects as $s)<option value="{{ $s->SubjectID }}">{{ $s->Code }} — {{ $s->SubjectName }}{{ $s->SubjectSectionName ? ' · '.$s->SubjectSectionName : '' }}</option>@endforeach</select></div>
            <div><label class="block text-sm font-semibold">Teacher</label><select name="faculty_id" class="mt-1 w-full rounded border p-2"><option value="">All teachers</option>@foreach($faculties as $p)<option value="{{ $p->RosterPersonID }}">{{ $p->PersonName }}{{ $p->EmployeeCode ? ' — '.$p->EmployeeCode : '' }}</option>@endforeach</select></div>
            <div><label class="block text-sm font-semibold">Day</label><select name="day" class="mt-1 w-full rounded border p-2"><option value="">All days</option>@foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $n => $day)<option value="{{ $n }}">{{ $day }}</option>@endforeach</select></div>
        </div>
        <button class="mt-5 rounded-lg bg-blue-700 px-5 py-2 text-white">Download routine Excel</button><p class="mt-2 text-xs text-slate-500">একবারে সর্বোচ্চ ৫,০০০টি active বা hold রুটিন ডাউনলোড করা যাবে।</p>
    </form>
    <form method="POST" enctype="multipart/form-data" action="{{ route('roster.assignments.excel.upload') }}" class="space-y-4 rounded-xl border bg-white p-6">@csrf
        <h2 class="text-lg font-semibold">Upload routine workbook</h2>
        <div><label for="routine_file" class="block text-sm font-semibold">Excel or CSV file *</label><input required id="routine_file" type="file" name="routine_file" accept=".xlsx,.csv" class="mt-1 w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">সাধারণ update-এর জন্য উপরে ডাউনলোড করা Excel নির্বাচন করুন। সর্বোচ্চ file size ৫ MB।</p></div>
        <div class="rounded border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700"><strong>টিক না দিলে:</strong> Excel-এর Assignment ID অনুযায়ী শুধু file-এ থাকা রুটিন update হবে। Excel-এ নেই এমন রুটিন delete হবে না।</div>
        @if(auth()->user()->hasPermission('routine.delete'))
        <label class="flex items-start gap-2 rounded border border-red-200 bg-red-50 p-4 text-sm"><input id="replace-existing" type="checkbox" name="replace_existing" value="1" class="mt-1"><span><strong>Delete and replace selected routines</strong><br><strong>টিক দিলে:</strong> নিচের filter দিয়ে কোন পুরোনো রুটিন replace করবেন তা নির্বাচন করতে হবে। শুধু টিক দিলেই কিছু delete হয় না; upload ও যাচাই সফল হলে পরিবর্তন হবে।</span></label>
        <fieldset id="replace-filters" disabled class="hidden rounded border border-red-200 p-4"><legend class="px-2 text-sm font-semibold">Delete and import scope</legend>
            <p class="mb-4 text-sm text-red-800"><strong>এই filter-গুলো delete-এর সীমা নির্ধারণ করে।</strong> উপরে যে filter দিয়ে Excel ডাউনলোড করেছেন, এখানে সেটিই নির্বাচন করুন। বেশি বড় scope দিলে Excel-এ না থাকা অন্য রুটিনও delete হতে পারে।</p>
            <div class="grid gap-4 md:grid-cols-3">
                <div><label class="block text-sm font-semibold">Department *</label><select required name="department_id" class="mt-1 w-full rounded border p-2"><option value="">Select department</option>@foreach($departments as $d)<option value="{{ $d->DepartmentID }}">{{ $d->DepartmentName }}</option>@endforeach</select></div>
                <div><label class="block text-sm font-semibold">From date *</label><input required type="date" name="from_date" class="mt-1 w-full rounded border p-2"></div>
                <div><label class="block text-sm font-semibold">To date *</label><input required type="date" name="to_date" class="mt-1 w-full rounded border p-2"></div>
                <div><label class="block text-sm font-semibold">Subject</label><select name="subject_id" class="mt-1 w-full rounded border p-2"><option value="">All subjects</option>@foreach($subjects as $s)<option value="{{ $s->SubjectID }}">{{ $s->Code }} — {{ $s->SubjectName }}{{ $s->SubjectSectionName ? ' · '.$s->SubjectSectionName : '' }}</option>@endforeach</select></div>
                <div><label class="block text-sm font-semibold">Teacher</label><select name="faculty_id" class="mt-1 w-full rounded border p-2"><option value="">All teachers</option>@foreach($faculties as $p)<option value="{{ $p->RosterPersonID }}">{{ $p->PersonName }}{{ $p->EmployeeCode ? ' — '.$p->EmployeeCode : '' }}</option>@endforeach</select></div>
                <div><label class="block text-sm font-semibold">Day</label><select name="day" class="mt-1 w-full rounded border p-2"><option value="">All days</option>@foreach(['Sunday','Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'] as $n => $day)<option value="{{ $n }}">{{ $day }}</option>@endforeach</select></div>
            </div>
            <div class="mt-4 space-y-2 text-sm text-red-800">
                <p><strong>উপরের dated Excel ব্যবহার করলে:</strong> নির্বাচিত সীমার মধ্যে Excel-এ রাখা row পুরোনো Assignment ID রেখে update হবে। একই সীমার মধ্যে Excel থেকে পুরো row বাদ দিলে সেটি database থেকে delete হবে। Excel-এর প্রতিটি row-এর পুরোনো রুটিন নির্বাচিত filter-এর মধ্যে হতে হবে। নতুন Date-ও নির্বাচিত date range-এর মধ্যে থাকতে হবে; Day বদলালে নতুন Day আগের filter-এর থেকে আলাদা হতে পারে।</p>
                <p><strong>Weekly Import Routine template ব্যবহার করলে:</strong> নির্বাচিত সীমার active/hold রুটিন delete হয়ে Excel থেকে নতুন রুটিন তৈরি হবে। পুরোনো Assignment ID মিলবে না; নতুন রুটিনে batch, session ও semester ফাঁকা থাকবে। নির্বাচিত Subject, Teacher ও Day-এর সঙ্গে Excel-এর প্রতিটি row মিলতে হবে।</p>
                <p>Cancelled ও makeup রুটিন delete হবে না। Delete হতে যাওয়া রুটিনের সঙ্গে অন্য record যুক্ত থাকলে অথবা কোনো conflict হলে পুরো কাজ বন্ধ হবে; কিছুই delete বা update হবে না। Replace করার আগে backup রাখুন।</p>
            </div>
        </fieldset>
        @endif
        <button class="rounded-lg bg-emerald-700 px-5 py-2 text-white">Upload routines</button>
    </form>
</div>
@endsection
@push('scripts')
<script>
const replaceCheckbox = document.getElementById('replace-existing');
const replaceFilters = document.getElementById('replace-filters');
if (replaceCheckbox && replaceFilters) replaceCheckbox.addEventListener('change', () => { replaceFilters.disabled = !replaceCheckbox.checked; replaceFilters.classList.toggle('hidden', !replaceCheckbox.checked); });
</script>
@endpush
