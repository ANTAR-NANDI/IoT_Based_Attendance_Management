@extends('layouts.master')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">Import Faculties</h1><p class="text-sm text-slate-500">Download the Excel template, choose department and designation from its dropdowns, then upload the completed file.</p></div><a href="{{ route('roster.people.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back</a></div>
    @if($errors->any())<div class="rounded border border-red-200 bg-red-50 p-4 text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="rounded-xl border bg-white p-6"><a href="{{ route('roster.people.import.template') }}" class="inline-flex rounded bg-indigo-600 px-4 py-2 text-white">Download faculty Excel template</a><p class="mt-3 text-sm text-slate-600">The template has Departments and Designations tabs. Select names in the Faculty Import tab; the matching IDs are calculated automatically. Do not type in the ID columns. An employee portal account is created for each imported email with the initial password <code>123456</code>.</p></div>
    <form method="POST" action="{{ route('roster.people.import.store') }}" enctype="multipart/form-data" class="rounded-xl border bg-white p-6">@csrf<div><label>Faculty Excel file *</label><input required type="file" name="faculty_file" accept=".xlsx,.csv" class="mt-1 block w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">Required: Faculty Name, Faculty Code (Teacher ID), Email, Department and Designation. Optional: Short Name, ZKT User ID, Schedule Mode and Status. Maximum file size: 5 MB.</p></div><div class="mt-6 text-right"><button class="rounded bg-green-600 px-5 py-2 text-white">Import faculties</button></div></form>
</div>
@endsection
