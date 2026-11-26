@extends('layouts.master')
@section('content')
<div class="max-w-3xl space-y-5"><div class="flex justify-between"><h1 class="text-2xl font-bold">Makeup Class Details</h1><a class="rounded bg-slate-700 px-4 py-2 text-white" href="{{ route('makeup-classes.index') }}">Back</a></div>
@if(session('success'))<div class="rounded bg-green-50 p-4 text-green-700">{{ session('success') }}</div>@endif
<div class="rounded-xl border bg-white p-6"><dl class="grid gap-4 md:grid-cols-2">
@foreach(['Teacher' => $item->PersonName, 'Date' => $item->RosterDate, 'Time' => substr($item->StartTime,0,5).' – '.substr($item->EndTime,0,5), 'Subject' => $item->Code.' — '.$item->SubjectName, 'Department' => $item->DepartmentName, 'Batch' => $item->BatchName, 'Section' => $item->AcademicSectionName ?: 'All sections', 'Group' => $item->SubjectGroupName ?: 'All groups', 'Room' => $item->LocationName, 'Status' => $item->Status, 'Original class ID' => $item->MakeupOfRosterAssignmentID ?: 'Not linked', 'Remarks' => $item->Remarks ?: '—'] as $label => $value)<div><dt class="text-xs font-semibold uppercase text-slate-500">{{ $label }}</dt><dd class="mt-1">{{ $value }}</dd></div>@endforeach
</dl><div class="mt-6"><a class="rounded bg-indigo-600 px-4 py-2 text-white" href="{{ route('makeup-classes.edit', $item->RosterAssignmentID) }}">Edit</a></div></div></div>
@endsection
