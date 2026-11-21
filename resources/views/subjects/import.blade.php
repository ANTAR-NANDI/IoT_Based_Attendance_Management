@extends('layouts.master')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">Import Subjects</h1><p class="text-sm text-slate-500">Use the sample spreadsheet to add or update many subjects at once.</p></div><a href="{{ route('subjects.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back</a></div>
    @if($errors->any())<div class="rounded border border-red-200 bg-red-50 p-4 text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <div class="rounded-xl border bg-white p-6"><a href="{{ route('subjects.import.template', ['v' => filemtime(app_path('Http/Controllers/SubjectImportController.php'))]) }}" class="inline-flex rounded bg-indigo-600 px-4 py-2 text-white">Download subject Excel template</a><p class="mt-3 text-sm text-slate-600">The template includes dynamic Departments, Subject Types, and Subject Sections tabs. Select a department in each row. Subject Type is optional and defaults to Theory; Subject Section is optional and defaults to General.</p></div>
    <form method="POST" action="{{ route('subjects.import.store') }}" enctype="multipart/form-data" class="rounded-xl border bg-white p-6">@csrf<div><label>Completed subject file *</label><input required type="file" name="subject_file" accept=".xlsx,.csv,.txt" class="mt-1 block w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">Required columns: Subject Code, Subject Name, and Department. Upload the downloaded XLSX template or a CSV file. Maximum file size: 5 MB.</p></div><div class="mt-6 text-right"><button class="rounded bg-green-600 px-5 py-2 text-white">Import subjects</button></div></form>
</div>
@endsection
