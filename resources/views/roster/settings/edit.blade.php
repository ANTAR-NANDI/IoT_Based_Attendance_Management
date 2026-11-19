@extends('layouts.master')

@section('content')
<div class="max-w-5xl space-y-6">
    <div><h1 class="text-2xl font-bold">Class Attendance Grace Settings</h1><p class="mt-1 text-sm text-slate-500">Class attendance and campus attendance use separate settings. Configure the late-arrival grace for every role below; it applies only to scheduled classes and duties.</p></div>

    <form method="POST" action="{{ route('roster.settings.update') }}" class="space-y-6">@csrf @method('PUT')
        <section class="rounded-xl border bg-white p-6">
            <div><h2 class="text-lg font-semibold">Role-specific class late-arrival grace</h2><p class="mt-1 text-sm text-slate-500">A role is marked on time when its first class punch is within this many minutes after the scheduled class start.</p></div>
            <div class="mt-5 grid gap-5 md:grid-cols-2">
                @foreach (['Student' => 'StudentGraceMinutes', 'Faculty' => 'TeacherGraceMinutes', 'Staff' => 'StaffGraceMinutes', 'Visitor' => 'VisitorGraceMinutes'] as $role => $field)
                    <div><label class="block font-semibold">{{ $role }} class grace (minutes)</label><input required min="0" max="240" type="number" name="{{ $field }}" value="{{ old($field, $settings->$field ?? 0) }}" class="mt-1 w-full rounded border p-2"><p class="mt-1 text-xs text-slate-500">Applies only to {{ strtolower($role) }} class/duty attendance.</p></div>
                @endforeach
            </div>
        </section>

        <section class="rounded-xl border bg-white p-6">
            <div><h2 class="text-lg font-semibold">Shared class punch window</h2><p class="mt-1 text-sm text-slate-500">These values define when a room-device punch can be matched with a scheduled class. They do not change the role-specific late-arrival grace above.</p></div>
            <div class="mt-5 grid gap-5 md:grid-cols-3">
                <div><label class="block font-semibold">Entry before class (minutes)</label><input required min="0" max="240" type="number" name="EntryEarlyMinutes" value="{{ old('EntryEarlyMinutes', $settings->EntryEarlyMinutes) }}" class="mt-1 w-full rounded border p-2"></div>
                <div><label class="block font-semibold">Exit before class end (minutes)</label><input required min="0" max="240" type="number" name="ExitEarlyMinutes" value="{{ old('ExitEarlyMinutes', $settings->ExitEarlyMinutes) }}" class="mt-1 w-full rounded border p-2"></div>
                <div><label class="block font-semibold">Exit after class end (minutes)</label><input required min="0" max="240" type="number" name="ExitLateMinutes" value="{{ old('ExitLateMinutes', $settings->ExitLateMinutes) }}" class="mt-1 w-full rounded border p-2"></div>
            </div>
        </section>

        <div class="rounded-lg border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">Campus gate entry and leave times are configured independently in <a href="{{ route('campus-attendance.settings') }}" class="font-semibold underline">Campus Time Settings</a>. They never override class attendance grace.</div>
        <div class="text-right"><button class="rounded-lg bg-green-600 px-5 py-2 text-white">Save class attendance settings</button></div>
    </form>
</div>
@endsection
