@extends('layouts.master')

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        .select2-container { width: 100% !important; }
        .select2-container--default .select2-selection--single { min-height: 42px; border-color: #cbd5e1; border-radius: .375rem; padding: 6px; }
        .select2-container--default .select2-selection__arrow { height: 40px; }
    </style>
@endpush

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">Movement Attendance</h1>
            <p class="mt-1 text-sm text-slate-500">Review any faculty member or employee’s daily attendance and every biometric movement from all attendance machines.</p>
        </div>
        <a href="{{ route('reports.employee-movement-attendance') }}" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Employee Movement Attendance</a>
    </div>

    <form method="GET" class="rounded-xl border bg-white p-5 shadow-sm">
        <div class="grid gap-4 md:grid-cols-[1fr_170px_170px_auto]">
            <div>
                <label class="text-xs font-semibold text-slate-700">Faculty / Employee</label>
                <select required name="RosterPersonID" class="employee-filter mt-1 w-full rounded border p-2">
                    <option value="">Write faculty or employee name</option>
                    @foreach($employees as $person)
                        <option value="{{ $person->RosterPersonID }}" @selected($employee && $employee->RosterPersonID === $person->RosterPersonID)>{{ $person->PersonName }}{{ $person->EmployeeCode ? ' — '.$person->EmployeeCode : '' }} ({{ $person->CampusRole }}{{ $person->Status ? '' : ' — Inactive' }})</option>
                    @endforeach
                </select>
            </div>
            <div><label class="text-xs font-semibold text-slate-700">From date</label><input required type="date" name="from_date" value="{{ $fromDate }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label class="text-xs font-semibold text-slate-700">To date</label><input required type="date" name="to_date" value="{{ $toDate }}" class="mt-1 w-full rounded border p-2"></div>
            @include('partials.report-filters', ['showReportFilters' => ['department']])
            <div class="self-end"><button class="rounded-lg bg-indigo-600 px-5 py-2 text-white hover:bg-indigo-700">View records</button></div>
            @if($employee && auth()->user()->hasPermission('report.download'))<div class="self-end"><a href="{{ route('reports.employee-movement-attendance.pdf', request()->query()) }}" class="inline-block rounded-lg bg-red-600 px-5 py-2 text-white">Export PDF</a></div>@endif
        </div>
    </form>

    @if($employee)
        <div class="rounded-xl border border-indigo-100 bg-indigo-50 px-5 py-4 text-sm text-slate-700">
            <span class="font-semibold text-slate-900">{{ $employee->PersonName }}</span>
            <span class="mx-2 text-slate-400">•</span>{{ $employee->CampusRole }}
            <span class="mx-2 text-slate-400">•</span>{{ $employee->DepartmentName ?: 'No department' }}
            <span class="mx-2 text-slate-400">•</span>ZKT ID: {{ $employee->ZKUserID ?: 'Not assigned' }}
        </div>

        <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
            <div class="border-b bg-slate-50 px-4 py-3 text-xs font-bold uppercase text-slate-700">Daily attendance summary</div>
            <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left text-xs uppercase text-slate-600"><tr><th class="p-3">Date</th><th class="p-3">First attendance</th><th class="p-3">Last attendance</th><th class="p-3">Total movements</th></tr></thead><tbody>
                @forelse($dailyAttendance as $day)
                    <tr class="border-t"><td class="p-3 font-medium">{{ \Carbon\Carbon::parse($day->AttendanceDate)->format('d M Y (D)') }}</td><td class="p-3 text-emerald-700">{{ \Carbon\Carbon::parse($day->FirstPunch)->format('h:i:s A') }}</td><td class="p-3 text-indigo-700">{{ \Carbon\Carbon::parse($day->LastPunch)->format('h:i:s A') }}</td><td class="p-3">{{ $day->PunchCount }}</td></tr>
                @empty
                    <tr><td colspan="4" class="p-8 text-center text-slate-500">No attendance record was found in this date range.</td></tr>
                @endforelse
            </tbody></table></div>
        </div>

        <div class="overflow-hidden rounded-xl border bg-white shadow-sm">
            <div class="border-b bg-slate-50 px-4 py-3 text-xs font-bold uppercase text-slate-700">All movement records · every attendance machine</div>
            <div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left text-xs uppercase text-slate-600"><tr><th class="p-3">Date &amp; time</th><th class="p-3">Attendance machine</th><th class="p-3">Machine serial</th><th class="p-3">Punch state</th><th class="p-3">Verification</th><th class="p-3">Work code</th></tr></thead><tbody>
                @forelse($movements as $movement)
                    <tr class="border-t"><td class="p-3 font-medium">{{ \Carbon\Carbon::parse($movement->PunchTime)->format('d M Y, h:i:s A') }}</td><td class="p-3">{{ $movement->DeviceName ?: 'Unknown machine' }}</td><td class="p-3 font-mono text-xs">{{ $movement->DeviceSerialNo ?: '—' }}</td><td class="p-3">{{ $movement->PunchState ?? '—' }}</td><td class="p-3">{{ $movement->VerifyMode ?? '—' }}</td><td class="p-3">{{ $movement->WorkCode ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="6" class="p-8 text-center text-slate-500">No movement record was found in this date range.</td></tr>
                @endforelse
            </tbody></table></div>
            @if($movements instanceof \Illuminate\Pagination\LengthAwarePaginator)<div class="border-t px-4 py-3">{{ $movements->links() }}</div>@endif
        </div>
    @else
        <div class="rounded-xl border border-dashed bg-white p-10 text-center text-slate-500">Select a faculty member or employee and date range to view attendance and movement records.</div>
    @endif
</div>
@endsection

@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(function () {
            $('.employee-filter').select2({
                placeholder: 'Write faculty or employee name',
                width: '100%'
            });
        });
    </script>
@endpush
