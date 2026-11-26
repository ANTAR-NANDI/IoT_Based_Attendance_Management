@extends('layouts.master')
@section('content')
<div class="max-w-3xl space-y-5"><div class="flex justify-between"><h1 class="text-2xl font-bold">ID Search Result</h1><a href="{{ route('dashboard') }}" class="rounded bg-slate-700 px-4 py-2 text-white">Dashboard</a></div>
<div class="rounded-xl border bg-white p-6">
@if($person)
<h2 class="text-xl font-semibold">{{ $person->PersonName }}</h2><dl class="mt-5 grid gap-4 sm:grid-cols-2">@foreach(['Employee code' => $person->EmployeeCode, 'Biometric ID' => $person->ZKUserID, 'Roster person ID' => $person->RosterPersonID, 'Department' => $person->department, 'Designation' => $person->designation, 'Campus role' => $person->CampusRole, 'Status' => $person->Status ? 'Active' : 'Inactive'] as $label => $field)<div><dt class="text-xs font-semibold uppercase text-slate-500">{{ $label }}</dt><dd class="mt-1">{{ $field ?? '—' }}</dd></div>@endforeach</dl><div class="mt-6"><a class="rounded bg-indigo-600 px-4 py-2 text-white" href="{{ route('reports.employee-movement-attendance', ['RosterPersonID' => $person->RosterPersonID]) }}">View movement attendance</a></div>
@else
<p class="text-slate-700">No matching record was found for {{ ['employee' => 'employee code', 'biometric' => 'biometric ID', 'roster' => 'roster person ID'][$data['id_type']] }}: <strong>{{ $value }}</strong>.</p>
@endif
</div></div>
@endsection
