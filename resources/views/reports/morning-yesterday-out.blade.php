@extends('layouts.master')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-800">Today Morning and Yesterday Out Report</h1>
        <p class="mt-1 text-sm text-slate-500">First punch on the selected date and last punch on the previous calendar day, across all attendance machines.</p>
    </div>
    <form method="GET" class="flex flex-wrap items-end gap-4 rounded-xl border bg-white p-5">
        <div><label for="report-date" class="block text-sm font-semibold">Morning date</label><input id="report-date" type="date" name="date" value="{{ $date->toDateString() }}" required class="mt-1 rounded border p-2"></div>
        @include('partials.report-filters', ['showReportFilters' => ['department', 'teacher']])
        <button class="rounded-lg bg-indigo-600 px-5 py-2 text-white">View report</button>
        @if(auth()->user()->hasPermission('report.download'))<a href="{{ route('reports.morning-yesterday-out.pdf', request()->query()) }}" class="rounded-lg bg-red-600 px-5 py-2 text-white">Export PDF</a>@endif
    </form>
    <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
        <div class="overflow-x-auto"><table class="min-w-full text-sm">
            <thead class="bg-slate-100 text-left text-xs uppercase text-slate-600"><tr><th class="p-3">Faculty / Employee</th><th class="p-3">Department</th><th class="p-3">Yesterday out<br>{{ $yesterday->format('d M Y') }}</th><th class="p-3">Morning in<br>{{ $date->format('d M Y') }}</th></tr></thead>
            <tbody class="divide-y">
            @forelse($rows as $row)
                <tr><td class="p-3 font-medium">{{ $row->person->PersonName }}<div class="text-xs text-slate-500">{{ $row->person->EmployeeCode ?: '—' }} · {{ $row->person->CampusRole }}</div></td><td class="p-3">{{ $row->person->DepartmentName ?: '—' }}</td><td class="p-3">{{ $row->yesterdayOut ? \Carbon\Carbon::parse($row->yesterdayOut)->format('h:i:s A') : '—' }}</td><td class="p-3">{{ $row->todayIn ? \Carbon\Carbon::parse($row->todayIn)->format('h:i:s A') : '—' }}</td></tr>
            @empty
                <tr><td colspan="4" class="p-8 text-center text-slate-500">No active faculty or employees found.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <p class="border-t px-4 py-3 text-xs text-slate-500">A previous-day exit is shown only when at least two punches were recorded that day. A dash means the time is unavailable.</p>
    </div>
</div>
@endsection
