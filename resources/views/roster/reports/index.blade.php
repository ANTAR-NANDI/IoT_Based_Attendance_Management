@extends('layouts.master')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>.select2-container{width:100%!important}.select2-container--default .select2-selection--multiple{min-height:42px;border-color:#cbd5e1;border-radius:.375rem;padding:4px}</style>
@endpush

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold">Roster Attendance Report</h1>
        <p class="text-sm text-slate-500">Select employees to review their assigned roster duties and attendance.</p>
    </div>

    <form class="rounded-xl border bg-white p-5">
        <div class="grid gap-3 md:grid-cols-4">
            <div><label class="text-xs font-semibold">From date</label><input type="date" name="from_date" value="{{ $fromDate }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label class="text-xs font-semibold">To date</label><input type="date" name="to_date" value="{{ $toDate }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label for="roster-employees" class="text-xs font-semibold">Employees</label><select id="roster-employees" name="RosterPersonIDs[]" multiple required class="mt-1 w-full rounded border p-2">@foreach($people as $person)<option value="{{ $person->RosterPersonID }}" @selected($personIds->contains((int) $person->RosterPersonID))>{{ $person->PersonName }}{{ $person->EmployeeCode ? ' — '.$person->EmployeeCode : '' }} · {{ $person->RoleName }}{{ $person->Status ? '' : ' (Inactive)' }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">Search by name or employee ID. Select or remove any number of employees.</p></div>
            @include('partials.report-filters', ['showReportFilters' => ['department', 'subject', 'room']])
            <div class="self-end flex gap-2"><button class="rounded-lg bg-indigo-600 px-5 py-2 text-white">Filter report</button>@if($personIds->isNotEmpty() && auth()->user()->hasPermission('report.download'))<a href="{{ route('reports.roster-attendance.pdf', request()->query()) }}" class="rounded-lg bg-red-600 px-5 py-2 text-white">Export PDF</a>@endif</div>
        </div>
    </form>

    <div class="overflow-hidden rounded-xl border bg-white">
        <div class="border-b bg-slate-50 px-4 py-3 text-xs font-bold uppercase">Employee summary</div>
        <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left"><tr><th class="p-3">Person / role</th><th class="p-3">Duties</th><th class="p-3">Present</th><th class="p-3">Proxy</th><th class="p-3">Late</th><th class="p-3">Early out</th><th class="p-3">No out</th><th class="p-3">Absent</th><th class="p-3">Scheduled</th><th class="p-3">Actual</th><th class="p-3">Total short timing</th></tr></thead><tbody>
            @forelse($summary as $item)
            <tr class="border-t"><td class="p-3 font-medium">{{ $item['PersonName'] }}<div class="text-xs text-slate-500">{{ $item['RoleName'] }}</div></td><td class="p-3">{{ $item['Scheduled'] }}</td><td class="p-3 text-green-700">{{ $item['Present'] }}</td><td class="p-3 text-amber-700">{{ $item['Proxy'] }}</td><td class="p-3">{{ $item['Late'] }}</td><td class="p-3">{{ $item['EarlyOut'] }}</td><td class="p-3">{{ $item['NoPunchOut'] }}</td><td class="p-3 text-red-600">{{ $item['Absent'] }}</td><td class="p-3">{{ number_format((float) $item['ScheduledMinutes'], 2) }} min</td><td class="p-3">{{ number_format((float) $item['ActualMinutes'], 2) }} min</td><td class="p-3 font-semibold text-red-600">{{ number_format((float) $item['ShortMinutes'], 2) }} min</td></tr>
            @empty
            <tr><td colspan="11" class="p-8 text-center text-slate-500">{{ $personIds->isEmpty() ? 'Select one or more employees to view their roster attendance.' : 'No roster duties found for the selected employees in this period.' }}</td></tr>
            @endforelse
        </tbody></table></div>
    </div>

    <div class="overflow-hidden rounded-xl border bg-white">
        <div class="border-b bg-slate-50 px-4 py-3 text-xs font-bold uppercase">Duty details</div>
        <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left"><tr><th class="p-3">Date</th><th class="p-3">Scheduled person</th><th class="p-3">Duty / class</th><th class="p-3">Class type</th><th class="p-3">Actual / proxy</th><th class="p-3">Location / device</th><th class="p-3">Shift</th><th class="p-3">Punch in / out</th><th class="p-3">Status</th><th class="p-3">Short timing</th></tr></thead><tbody>
            @forelse($rows as $row)
            <tr class="border-t">
                <td class="p-3">{{ \Carbon\Carbon::parse($row['RosterDate'])->format('d M Y') }}</td>
                <td class="p-3 font-medium">{{ $row['PersonName'] }}<div class="text-xs text-slate-500">{{ $row['RoleName'] }}</div></td>
                <td class="p-3">{{ $row['AssignmentType'] }}
                    @if(!empty($row['SubjectName']))
                    <div class="text-xs text-slate-500">{{ $row['SubjectCode'] }} — {{ $row['SubjectName'] }}</div>
                    <div class="text-xs text-slate-500">{{ $row['AcademicDepartmentName'] }} · {{ $row['BatchName'] }} · {{ $row['AcademicSession'] }}, Sem {{ $row['AcademicSemester'] }}</div>
                    @endif
                </td>
                <td class="p-3">{{ \App\Support\ClassTypeLabel::forAssignment($row['AssignmentType']) }}</td>
                <td class="p-3">
                    @if($row['ActualPerson'])
                        @if($row['Status'] === 'Proxy')<span class="font-medium text-amber-700">Proxy faculty: {{ $row['ActualPerson'] }}</span>
                        @else Actual faculty: {{ $row['ActualPerson'] }}
                        @endif
                    @else —
                    @endif
                    @if(!empty($row['ProxyPersonName']))<div class="text-xs text-slate-500">Planned proxy: {{ $row['ProxyPersonName'] }}</div>@endif
                </td>
                <td class="p-3">{{ $row['LocationName'] ?? '—' }}<div class="text-xs text-slate-500">{{ $row['DeviceName'] ?? 'No device' }}</div></td>
                <td class="p-3">{{ $row['Start'] }} – {{ $row['End'] }}</td>
                <td class="p-3">{{ $row['CheckIn'] ?? '—' }} – {{ $row['CheckOut'] ?? ($row['CheckIn'] ? 'No exit punch recorded' : '—') }}</td>
                <td class="p-3">{{ $row['Status'] }}
                    @if($row['LateMinutes'] !== null)<div class="text-xs text-red-600">Late {{ $row['LateMinutes'] }} min</div>@endif
                    @if($row['EarlyOutMinutes'] !== null)<div class="text-xs text-red-600">Early out {{ ($row['EarlyOutSeconds'] ?? round((float) $row['EarlyOutMinutes'] * 60)) < 60 ? ($row['EarlyOutSeconds'] ?? round((float) $row['EarlyOutMinutes'] * 60)).' sec' : number_format((float) $row['EarlyOutMinutes'], 2).' min' }}</div>@endif
                </td>
                <td class="p-3 font-semibold">{{ $row['ShortMinutes'] === null ? 'N/A' : number_format((float) $row['ShortMinutes'], 2).' min' }}</td>
            </tr>
            @empty
            <tr><td colspan="10" class="p-8 text-center text-slate-500">No details for this period.</td></tr>
            @endforelse
        </tbody></table></div>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>$(function () { $('#roster-employees').select2({ placeholder: 'Search employee name or ID', width: '100%', closeOnSelect: false }); });</script>
@endpush
