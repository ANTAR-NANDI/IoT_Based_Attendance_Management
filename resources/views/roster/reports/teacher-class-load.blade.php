@extends('layouts.master')
@push('styles')<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css"><style>.select2-container{width:100%!important}.select2-selection--single{min-height:42px!important;padding:6px!important;border-color:#cbd5e1!important}</style>@endpush
@section('content')
<div class="space-y-6"><div class="flex flex-wrap items-start justify-between gap-4"><div><h1 class="text-2xl font-bold">Teacher Subject Wise Class Report</h1><p class="mt-1 text-sm text-slate-500">Compare classes assigned by subject with classes taken directly or completed through makeup classes.</p></div>@if(auth()->user()->hasPermission('report.download'))<a href="{{ route('reports.teacher-class-load.pdf', request()->query()) }}" class="rounded bg-red-600 px-4 py-2 text-white">Export PDF</a>@endif</div>
@if($errors->any())<div class="rounded border border-red-200 bg-red-50 p-4 text-red-700">{{ $errors->first() }}</div>@endif
<form method="GET" class="grid gap-4 rounded-xl border bg-white p-5 md:grid-cols-5"><div><label class="text-sm">From date</label><input type="date" name="from_date" value="{{ $fromDate }}" class="mt-1 w-full rounded border p-2"></div><div><label class="text-sm">To date</label><input type="date" name="to_date" value="{{ $toDate }}" class="mt-1 w-full rounded border p-2"></div><div><label class="text-sm">Teacher</label><select name="RosterPersonID" class="teacher-filter mt-1 w-full rounded border p-2"><option value="">All teachers</option>@foreach($people as $person)<option value="{{ $person->RosterPersonID }}" @selected($teacherId == $person->RosterPersonID)>{{ $person->PersonName }} — {{ $person->RoleName }}</option>@endforeach</select></div><div><label class="text-sm" for="class-subject">Subject</label><select id="class-subject" name="SubjectID" class="mt-1 w-full rounded border p-2" @disabled(!$teacherId)><option value="">All subjects</option>@foreach($subjects as $subject)<option value="{{ $subject->SubjectID }}" @selected($subjectId == $subject->SubjectID)>{{ $subject->Code }} — {{ $subject->SubjectName }}{{ $subject->SubjectSectionName ? ' · '.$subject->SubjectSectionName : '' }}</option>@endforeach</select><p id="subject-message" class="mt-1 text-xs text-slate-500">{{ $teacherId ? 'Subjects assigned to this teacher.' : 'Select a teacher to choose a subject.' }}</p></div><div class="self-end"><button class="rounded bg-indigo-600 px-5 py-2 text-white">Filter report</button></div>@include('partials.report-filters', ['showReportFilters' => ['department', 'room']])</form>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">@foreach(['Scheduled' => ['Classes assigned','bg-slate-700'], 'Taken' => ['Taken','bg-emerald-600'], 'MakeupTaken' => ['Taken as makeup','bg-indigo-600'], 'NotTaken' => ['Not taken','bg-rose-600']] as $key => [$label,$color])<div class="{{ $color }} rounded-2xl p-5 text-white shadow"><p class="text-sm text-white/80">{{ $label }}</p><p class="mt-2 text-4xl font-bold">{{ $summary[$key] }}</p></div>@endforeach</div>
<div class="overflow-hidden rounded-xl border bg-white"><div class="overflow-x-auto"><table class="min-w-full text-sm"><thead class="bg-slate-100 text-left text-xs uppercase text-slate-600"><tr><th class="p-3">Teacher</th><th class="p-3">Subject</th><th class="p-3">Batch / session</th><th class="p-3 text-center">Assigned</th><th class="p-3 text-center">Direct taken</th><th class="p-3 text-center">Makeup taken</th><th class="p-3 text-center">Taken</th><th class="p-3 text-center">Proxy</th><th class="p-3 text-center">Not taken</th></tr></thead><tbody class="divide-y">@forelse($rows as $row)<tr><td class="p-3 font-medium">{{ $row['Teacher'] }}<div class="text-xs text-slate-500">{{ $row['RoleName'] }}</div></td><td class="p-3">{{ $row['SubjectCode'] }} — {{ $row['SubjectName'] }}<div class="text-xs text-slate-500">Teaching section: {{ $row['SubjectSection'] }} · {{ $row['Department'] }}</div></td><td class="p-3">{{ $row['Batch'] }}<div class="text-xs text-slate-500">{{ $row['Session'] }}, Sem {{ $row['Semester'] }}</div></td><td class="p-3 text-center">{{ $row['Scheduled'] }}</td><td class="p-3 text-center text-emerald-700">{{ $row['DirectTaken'] }}</td><td class="p-3 text-center text-indigo-700">{{ $row['MakeupTaken'] }}</td><td class="p-3 text-center font-semibold text-emerald-700">{{ $row['Taken'] }}</td><td class="p-3 text-center text-amber-700">{{ $row['Proxy'] }}</td><td class="p-3 text-center font-semibold text-rose-700">{{ $row['NotTaken'] }}</td></tr>@empty<tr><td colspan="9" class="p-8 text-center text-slate-500">No class duties found for the selected filters.</td></tr>@endforelse</tbody></table></div></div></div>
@endsection
@push('scripts')<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script><script>
$(function () {
    const teacher = $('.teacher-filter');
    const subject = document.getElementById('class-subject');
    const message = document.getElementById('subject-message');
    let requestNumber = 0;
    teacher.select2({placeholder: 'Search teacher by name', width: '100%'});
    teacher.on('change', async function () {
        const currentRequest = ++requestNumber;
        subject.replaceChildren(new Option('All subjects', ''));
        subject.disabled = true;
        if (!this.value) { message.textContent = 'Select a teacher to choose a subject.'; return; }
        message.textContent = 'Loading subjects…';
        try {
            const params = new URLSearchParams({RosterPersonID: this.value});
            const response = await fetch('{{ route('reports.teacher-class-load.subjects') }}?' + params, {headers: {'Accept': 'application/json'}});
            if (!response.ok) throw new Error('Unable to load subjects');
            const subjects = await response.json();
            if (currentRequest !== requestNumber) return;
            subjects.forEach(item => subject.add(new Option(item.Code + ' — ' + item.SubjectName + (item.SubjectSectionName ? ' · ' + item.SubjectSectionName : ''), item.SubjectID)));
            subject.disabled = false;
            message.textContent = subjects.length ? 'Subjects assigned to this teacher.' : 'No assigned subjects found.';
        } catch (error) {
            if (currentRequest === requestNumber) message.textContent = 'Could not load subjects. Change the teacher to try again.';
        }
    });
});
</script>@endpush
