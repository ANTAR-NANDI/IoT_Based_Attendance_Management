@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div><h1 class="text-2xl font-bold">Data Export</h1><p class="mt-1 text-sm text-slate-500">Download project records as PDF documents.</p></div>
    <div class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900"><strong>PDF files are not a complete database backup and cannot restore the system.</strong> Attendance punches, students, user accounts, roles, audit logs, and other tables are not included. Take and test a full database backup before cleaning or changing the database.</div>
    <p class="text-sm text-slate-600">Each PDF contains up to {{ $recordsPerPart }} records. When there are multiple parts, download every part. Counts and parts reflect the data at the time of download.</p>
    <div class="grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        @foreach($exports as $type => $export)
            <div class="flex flex-col justify-between rounded-xl border bg-white p-5 shadow-sm"><div><h2 class="font-semibold text-slate-900">{{ $export['label'] }}</h2><p class="mt-2 text-sm text-slate-600">{{ $export['description'] }}</p></div>
                @if($export['available'])
                    <p class="mt-3 text-xs text-slate-500">{{ $export['count'] }} records · {{ $export['parts'] }} PDF {{ $export['parts'] === 1 ? 'part' : 'parts' }}</p>
                    <form method="GET" action="{{ route('data-exports.download', $type) }}" class="mt-3 flex items-end gap-2"><div><label for="part-{{ $type }}" class="text-xs font-medium">Part</label><input id="part-{{ $type }}" type="number" name="part" min="1" max="{{ $export['parts'] }}" value="1" required class="mt-1 block w-20 rounded border px-2 py-2 text-sm"></div><button type="submit" class="rounded bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Download PDF</button></form>
                @else
                    <p class="mt-4 text-sm text-slate-500">Data table unavailable.</p>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endsection
