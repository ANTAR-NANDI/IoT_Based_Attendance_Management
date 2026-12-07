@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex items-start justify-between"><div><h1 class="text-2xl font-bold">Import Designations</h1><p class="mt-1 text-sm text-slate-500">Add multiple designations from an Excel or CSV file.</p></div><a href="{{ route('designations.index') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Back</a></div>
    <div class="rounded-xl border bg-white p-6"><a href="{{ route('designations.import.template') }}" class="inline-flex rounded bg-indigo-600 px-4 py-2 text-white">Download Excel template</a><p class="mt-3 text-sm text-slate-600">The Existing Designations tab lists current names. Enter only new Designation Names on the Designations tab, one per row. New designations are active.</p><p class="mt-2 text-sm text-slate-600">If any row is invalid or repeats an existing name, the entire file is rejected and no designations are added.</p></div>
    <form method="POST" action="{{ route('designations.import.store') }}" enctype="multipart/form-data" class="rounded-xl border bg-white p-6">@csrf<label for="designation-file" class="font-semibold">Excel or CSV file *</label><input id="designation-file" type="file" name="designation_file" accept=".xlsx,.csv" required class="mt-2 block w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">Maximum file size: 5 MB.</p><button class="mt-5 rounded bg-emerald-700 px-5 py-2 text-white">Validate and import</button></form>
</div>
@endsection
