@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <div><h1 class="text-2xl font-bold">Routine Data Delete</h1><p class="mt-1 text-sm text-slate-600">Filter নির্বাচন করে routine-এর তালিকা দেখুন।</p></div>
    <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">এই page-এ routine delete করার সুবিধা বর্তমানে বন্ধ আছে। Checkbox ও Delete button ব্যবহার করা যাবে না।</div>
    <form method="GET" action="{{ route('roster.assignments.data-delete.index') }}" class="rounded-xl border bg-white p-6">
        @include('roster.assignments._data-filters')
        <button class="mt-5 rounded-lg bg-slate-700 px-5 py-2 text-white">রুটিনের তালিকা দেখুন</button>
    </form>
    @if($preview !== null)
        <section class="rounded-xl border bg-white p-6">
            @if($tooMany)
                <p class="font-semibold text-red-700">৫,০০০টির বেশি রুটিন পাওয়া গেছে। ছোট date range বা আরও নির্দিষ্ট filter দিন।</p>
            @elseif($preview->isEmpty())
                <p class="text-slate-600">নির্বাচিত filter-এ কোনো রুটিন পাওয়া যায়নি।</p>
            @else
                <p class="font-semibold text-slate-700">নির্বাচিত filter অনুযায়ী {{ $preview->count() }}টি রুটিন পাওয়া গেছে।</p>
                @if($preview->count() > 100)<p class="mt-1 text-xs text-slate-600">নিচে প্রথম ১০০টি রুটিন দেখানো হচ্ছে।</p>@endif
                <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="bg-slate-100"><tr><th class="p-2">ID</th><th class="p-2">Date</th><th class="p-2">Teacher</th><th class="p-2">Subject</th><th class="p-2">Room</th><th class="p-2">Time</th><th class="p-2">Status</th></tr></thead><tbody>@foreach($preview->take(100) as $row)<tr class="border-t"><td class="p-2">{{ $row->RosterAssignmentID }}</td><td class="p-2">{{ $row->RosterDate }}</td><td class="p-2">{{ $teacherNames[$row->RosterPersonID] ?? '—' }}</td><td class="p-2">{{ $subjectNames[$row->SubjectID] ?? '—' }}</td><td class="p-2">{{ $roomNames[$row->RosterLocationID] ?? '—' }}</td><td class="p-2">{{ $row->StartTime }}–{{ $row->EndTime }}</td><td class="p-2">{{ $row->Status }}</td></tr>@endforeach</tbody></table></div>
                <form method="POST" action="{{ route('roster.assignments.data-delete.destroy') }}" class="mt-5 space-y-4">@csrf @method('DELETE')
                    @foreach($filters as $key => $value)@if($value !== null && $value !== '')<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif @endforeach
                    <input type="hidden" name="preview_token" value="{{ $token }}">
                    <label class="flex cursor-not-allowed items-start gap-2 text-sm text-slate-500"><input disabled type="checkbox" name="confirm_delete" value="1" class="mt-1"><span>আমি নির্বাচন করা {{ $preview->count() }}টি রুটিন স্থায়ীভাবে delete করতে চাই।</span></label>
                    <button disabled type="submit" class="cursor-not-allowed rounded-lg bg-slate-400 px-5 py-2 text-white">নির্বাচিত রুটিন Delete করুন</button>
                </form>
            @endif
        </section>
    @endif
</div>
@endsection
