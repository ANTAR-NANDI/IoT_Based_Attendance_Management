@extends('layouts.master')
@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
<style>.select2-container { width: 100% !important; }.select2-container--default .select2-selection--single { min-height: 42px; border-color: #cbd5e1; border-radius: .375rem; padding: 6px; }.select2-container--default .select2-selection__arrow { height: 40px; }</style>
@endpush
@section('content')
<div class="max-w-4xl space-y-6">
    <div class="flex justify-between"><div><h1 class="text-2xl font-bold">{{ $assignment ? 'Edit' : 'Add' }} Roster Duty</h1><p class="text-sm text-slate-500">Use General Class Duty for regular classes, Rescheduled Class for makeup classes, and Exam Duty for examinations.</p></div><a href="{{ route('roster.assignments.index') }}" class="rounded-lg bg-slate-700 px-4 py-2 text-white">Back</a></div>
    @if($errors->any())<div class="rounded border border-red-200 bg-red-50 p-4 text-red-700"><ul class="list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @php($savedWeekdays = old('Weekdays', $assignment?->Weekdays ? json_decode($assignment->Weekdays, true) : []))
    <form method="POST" action="{{ $assignment ? route('roster.assignments.update',$assignment->RosterAssignmentID) : route('roster.assignments.store') }}" class="rounded-xl border bg-white p-6">
        @csrf @if($assignment) @method('PUT') @endif
        <div class="grid gap-5 md:grid-cols-2">
            <div><label>Start date *</label><input required type="date" name="RosterDate" value="{{ old('RosterDate',$assignment?->SeriesStartDate ?? $assignment?->RosterDate ?? now()->toDateString()) }}" class="mt-1 w-full rounded border p-2"></div>
            <div><label>Duty type *</label><select id="assignment-type" name="AssignmentType" class="mt-1 w-full rounded border p-2">@foreach(['Class Duty' => 'General Class Duty', 'Rescheduled Class' => 'Rescheduled Class', 'Exam Duty' => 'Exam Duty'] as $value => $label)<option value="{{ $value }}" @selected(old('AssignmentType',$assignment?->AssignmentType ?? 'Class Duty') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div id="makeup-source-section" class="hidden md:col-span-2 rounded-lg border border-amber-200 bg-amber-50 p-4"><label class="font-semibold text-amber-900">Missed class to replace *</label><select id="makeup-source" name="MakeupOfRosterAssignmentID" class="mt-1 w-full rounded border p-2"><option value="">Select a missed class</option>@foreach($missedClasses as $missed)<option value="{{ $missed['RosterAssignmentID'] }}" data-teacher-id="{{ $missed['RosterPersonID'] }}" data-department-id="{{ $missed['DepartmentID'] }}" data-batch-id="{{ $missed['BatchID'] }}" data-subject-id="{{ $missed['SubjectID'] }}" @selected(old('MakeupOfRosterAssignmentID',$assignment?->MakeupOfRosterAssignmentID) == $missed['RosterAssignmentID'])>{{ $missed['RosterDateLabel'] }} · {{ $missed['PersonName'] }} · {{ $missed['SubjectCode'] }} — {{ $missed['SubjectName'] }} · {{ $missed['BatchName'] }} · {{ $missed['Start'] }}–{{ $missed['End'] }}</option>@endforeach</select><p class="mt-2 text-xs text-amber-800">Only completed Class Duties marked absent are shown. Choosing one automatically fills the teacher, department, batch and subject; choose a new date, time and room below.</p></div>
            <div><label>Repeat</label><select id="repeat-mode" name="RepeatMode" class="mt-1 w-full rounded border p-2">@foreach(['Once' => 'Once only', 'Daily' => 'Every day in date range', 'Weekly' => 'Selected weekdays in date range'] as $value => $label)<option value="{{ $value }}" @selected(old('RepeatMode',$assignment?->RepeatMode ?? 'Once') === $value)>{{ $label }}</option>@endforeach</select></div>
            <div><label>End date</label><input type="date" name="EndDate" value="{{ old('EndDate',$assignment?->SeriesEndDate ?? $assignment?->RosterDate) }}" class="mt-1 w-full rounded border p-2"></div>
            <div id="weekly-weekdays-section" class="hidden md:col-span-2"><label>Weekly weekdays</label><div class="mt-2 flex flex-wrap gap-3">@foreach(['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $i => $day)<label class="rounded border px-3 py-2"><input type="checkbox" name="Weekdays[]" value="{{ $i }}" @checked(in_array($i, $savedWeekdays))> {{ $day }}</label>@endforeach</div>@if($assignment)<p class="mt-2 text-xs text-slate-500">Saving a repeated routine updates every date in that routine. Older one-day duties are shown as “Once only”.</p>@endif</div>
            <div id="academic-section" class="md:col-span-2 rounded-lg border border-indigo-100 bg-indigo-50 p-4">
                <div class="mb-3 text-sm font-semibold text-indigo-900">Academic details — required for General Class Duty and Rescheduled Class</div>
                <div class="grid gap-5 md:grid-cols-3">
                    <div>
                        <label>Department</label>
                        <select id="department-id" name="DepartmentID" class="mt-1 w-full rounded border p-2">
                            <option value="">Select department</option>
                            @foreach($departments as $department)<option value="{{ $department->DepartmentID }}" @selected(old('DepartmentID',$assignment?->DepartmentID) == $department->DepartmentID)>{{ $department->DepartmentName }}</option>@endforeach
                        </select>
                    </div>
                    <div><label>Session</label><select id="session-id" name="SessionID" class="mt-1 w-full rounded border p-2" disabled><option value="">Select department first</option>@foreach($sessions as $session)<option value="{{ $session->SessionID }}" @selected(old('SessionID', $selectedAcademicSetup?->SessionID) == $session->SessionID)>{{ $session->SessionName }}</option>@endforeach</select></div>
                    <div><label>Semester</label><select id="semester-id" name="SemesterID" class="mt-1 w-full rounded border p-2" disabled><option value="">Select session first</option>@foreach($semesters as $semester)<option value="{{ $semester->SemesterID }}" @selected(old('SemesterID', $selectedAcademicSetup?->SemesterID) == $semester->SemesterID)>{{ $semester->SemesterName }}</option>@endforeach</select></div>
                    <div>
                        <label>Batch</label>
                        <select id="batch-id" name="BatchID" class="mt-1 w-full rounded border p-2" disabled>
                            <option value="">Select semester first</option>
                            @foreach($batches as $batch)<option value="{{ $batch->BatchID }}" data-department-id="{{ $batch->DepartmentID }}" @selected(old('BatchID',$assignment?->BatchID) == $batch->BatchID)>{{ $batch->BatchName }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label>Subject</label>
                        <select id="subject-id" name="SubjectID" class="select2-subject mt-1 w-full rounded border p-2" disabled>
                            <option value="">Search subject by code or name</option>
                            @foreach($subjects as $subject)<option value="{{ $subject->SubjectID }}" data-department-id="{{ $subject->DepartmentID }}" data-subject-type="{{ strtolower(trim($subject->SubjectType ?? 'Theory')) }}" @selected(old('SubjectID',$assignment?->SubjectID) == $subject->SubjectID)>{{ $subject->Code }} — {{ $subject->SubjectName }} · {{ $subject->SubjectSectionName }} · {{ $subject->SubjectDepartmentName }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <p class="mt-3 text-xs text-indigo-700">Choose department, session, and semester in order. Only batches imported or linked to that academic combination will be shown.</p>
            </div>
            <div id="lab-group-mode-section" class="hidden rounded-lg border border-violet-100 bg-violet-50 p-4"><label class="font-semibold text-violet-900">Class group mode</label><select id="lab-group-mode" name="LabGroupMode" class="mt-1 w-full rounded border p-2"><option value="WholeBatch" @selected(old('LabGroupMode', $assignment?->SubjectGroupID ? 'Group' : 'WholeBatch') === 'WholeBatch')>Whole batch</option><option value="Group" @selected(old('LabGroupMode', $assignment?->SubjectGroupID ? 'Group' : 'WholeBatch') === 'Group')>Specific group</option></select><p class="mt-1 text-xs text-violet-700">Choose whether this class is taken by the full batch or by one group.</p></div>
            <div id="subject-group-section" class="hidden"><label>Group *</label><select id="subject-group-id" name="SubjectGroupID" class="mt-1 w-full rounded border p-2"><option value="">Select group</option>@foreach($subjectGroups as $group)<option data-department-id="{{ $group->DepartmentID }}" data-batch-id="{{ $group->BatchID }}" value="{{ $group->SubjectGroupID }}" @selected(old('SubjectGroupID', $assignment?->SubjectGroupID) == $group->SubjectGroupID)>{{ $group->SubjectGroupName }}</option>@endforeach</select></div>
            <div id="exact-time-section" class="md:col-span-2 rounded-lg border border-emerald-100 bg-emerald-50 p-4"><div class="mb-3 text-sm font-semibold text-emerald-900">Exact class / exam time — required for all duty types</div><div class="grid gap-5 md:grid-cols-2"><div><label>Start time</label><input type="time" name="CustomStartTime" value="{{ old('CustomStartTime',$assignment ? \Carbon\Carbon::parse($assignment->StartTime)->format('H:i') : '') }}" class="mt-1 w-full rounded border p-2"></div><div><label>End time</label><input type="time" name="CustomEndTime" value="{{ old('CustomEndTime',$assignment ? \Carbon\Carbon::parse($assignment->EndTime)->format('H:i') : '') }}" class="mt-1 w-full rounded border p-2"></div></div></div>
            <div><label>Faculty 1 *</label><select required id="roster-person-id" name="RosterPersonID" class="select2-teacher mt-1 w-full rounded border p-2"><option value="">Search faculty by name</option>@foreach($people as $person)<option value="{{ $person->RosterPersonID }}" @selected(old('RosterPersonID',$assignment?->RosterPersonID) == $person->RosterPersonID)>{{ $person->PersonName }} — {{ $person->RoleName }}</option>@endforeach</select></div>
            <div><label>Planned proxy faculty</label><select name="ProxyPersonID" class="select2-teacher mt-1 w-full rounded border p-2"><option value="">Search proxy faculty by name</option>@foreach($people as $person)<option value="{{ $person->RosterPersonID }}" @selected(old('ProxyPersonID',$assignment?->ProxyPersonID) == $person->RosterPersonID)>{{ $person->PersonName }}</option>@endforeach</select></div>
            @if(!$assignment)
            <div id="second-faculty-toggle" class="hidden md:col-span-2"><label><input type="checkbox" id="add-second-faculty" name="AddSecondFaculty" value="1" @checked(old('AddSecondFaculty'))> Add Faculty 2 for this lab class</label></div>
            <div id="second-faculty-section" class="hidden"><label>Faculty 2 *</label><select id="second-faculty-id" name="SecondFacultyID" class="select2-teacher mt-1 w-full rounded border p-2"><option value="">Search faculty by name</option>@foreach($people as $person)<option value="{{ $person->RosterPersonID }}" @selected(old('SecondFacultyID') == $person->RosterPersonID)>{{ $person->PersonName }} — {{ $person->RoleName }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">Each faculty gets a separate attendance record for the same class.</p></div>
            @endif
            <div id="shift-section"><label>Shift template (General / Other / Security)</label><select name="RosterShiftID" class="mt-1 w-full rounded border p-2"><option value="">Select a shift template</option>@foreach($shifts as $shift)<option value="{{ $shift->RosterShiftID }}" @selected(old('RosterShiftID',$assignment?->RosterShiftID) == $shift->RosterShiftID)>{{ $shift->ShiftName }}</option>@endforeach</select></div>
            <div><label>Room No.</label><select name="RosterLocationID" class="mt-1 w-full rounded border p-2"><option value="">Select room</option>@foreach($locations as $location)<option value="{{ $location->RosterLocationID }}" @selected(old('RosterLocationID',$assignment?->RosterLocationID) == $location->RosterLocationID)>{{ $location->LocationName }}{{ $location->DeviceName ? ' — '.$location->DeviceName : ' — no ZKT device' }}</option>@endforeach</select><p class="mt-1 text-xs text-slate-500">The room’s active ZKT device is assigned automatically. A room is required for classes and exams.</p></div>
            <div><label>Status</label><select name="Status" class="mt-1 w-full rounded border p-2"><option value="Active" @selected(old('Status',$assignment?->Status ?? 'Active') === 'Active')>Active</option><option value="Cancelled" @selected(old('Status',$assignment?->Status) === 'Cancelled')>Cancelled</option><option value="Hold" @selected(old('Status',$assignment?->Status) === 'Hold')>Hold</option></select></div>
            <div class="md:col-span-2"><label>Remarks</label><input name="Remarks" value="{{ old('Remarks',$assignment?->Remarks) }}" class="mt-1 w-full rounded border p-2"></div>
        </div><div class="mt-6 text-right"><button class="rounded-lg bg-green-600 px-5 py-2 text-white">Save roster duty</button></div>
    </form>
</div>
<script>
    const assignmentType = document.getElementById('assignment-type');
    const repeatMode = document.getElementById('repeat-mode');
    const weeklyWeekdaysSection = document.getElementById('weekly-weekdays-section');
    const academicSection = document.getElementById('academic-section');
    const exactTimeSection = document.getElementById('exact-time-section');
    const shiftSection = document.getElementById('shift-section');
    const departmentSelect = document.getElementById('department-id');
    const sessionSelect = document.getElementById('session-id');
    const semesterSelect = document.getElementById('semester-id');
    const batchSelect = document.getElementById('batch-id');
    const subjectSelect = document.getElementById('subject-id');
    const labGroupModeSection = document.getElementById('lab-group-mode-section');
    const labGroupMode = document.getElementById('lab-group-mode');
    const subjectGroupSection = document.getElementById('subject-group-section');
    const subjectGroupSelect = document.getElementById('subject-group-id');
    const teacherSelect = document.getElementById('roster-person-id');
    const secondFacultyToggle = document.getElementById('second-faculty-toggle');
    const addSecondFaculty = document.getElementById('add-second-faculty');
    const secondFacultySection = document.getElementById('second-faculty-section');
    const secondFacultySelect = document.getElementById('second-faculty-id');
    const makeupSourceSection = document.getElementById('makeup-source-section');
    const makeupSource = document.getElementById('makeup-source');

    const academicSetups = @json($academicSetups);
    function filterOptions(select, allowed, placeholder, reset = true) {
        const selected = select.value;
        [...select.options].forEach((option, index) => { if (index) { const show = allowed.includes(String(option.value)); option.hidden = !show; option.disabled = !show; } });
        select.disabled = !allowed.length;
        select.options[0].text = placeholder;
        if (reset && !allowed.includes(String(selected))) select.value = '';
    }
    function updateAcademicFields() {
        const departmentId = String(departmentSelect.value);
        const sessionIds = [...sessionSelect.options].slice(1).map(option => String(option.value));
        filterOptions(sessionSelect, sessionIds, departmentId ? 'Select session' : 'Select department first');
        const sessionId = String(sessionSelect.value);
        const semesterIds = [...semesterSelect.options].slice(1).map(option => String(option.value));
        filterOptions(semesterSelect, semesterIds, sessionId ? 'Select semester' : 'Select session first');
        const semesterId = String(semesterSelect.value);
        const batchIds = [...batchSelect.options].slice(1).filter(option => option.dataset.departmentId === departmentId).map(option => String(option.value));
        filterOptions(batchSelect, batchIds, semesterId ? 'Select batch' : 'Select semester first');
        const subjectIds = [...subjectSelect.options].slice(1).map(option => String(option.value));
        filterOptions(subjectSelect, subjectIds, departmentId ? 'Select subject' : 'Select department first');
        if (window.jQuery) window.jQuery(subjectSelect).trigger('change.select2');
        updateLabGroupFields();
    }
    function updateDutyFields() {
        const academic = ['Class Duty', 'Rescheduled Class'].includes(assignmentType.value);
        const usesExactTime = ['Class Duty', 'Rescheduled Class', 'Exam Duty'].includes(assignmentType.value);
        const makeup = assignmentType.value === 'Makeup Class';
        academicSection.classList.toggle('hidden', !academic);
        exactTimeSection.classList.toggle('hidden', !usesExactTime);
        shiftSection.classList.toggle('hidden', usesExactTime);
        makeupSourceSection.classList.toggle('hidden', !makeup);
        makeupSource.disabled = !makeup;
        updateLabGroupFields();
    }
    function updateLabGroupFields() {
        const selectedSubject = subjectSelect.selectedOptions[0];
        if (secondFacultyToggle) {
            const eligible = assignmentType.value === 'Class Duty' && /\blab(?:oratory)?\b/i.test(selectedSubject?.dataset.subjectType || '');
            secondFacultyToggle.classList.toggle('hidden', !eligible);
            if (!eligible) addSecondFaculty.checked = false;
            const enabled = eligible && addSecondFaculty.checked;
            secondFacultySection.classList.toggle('hidden', !enabled);
            secondFacultySelect.disabled = !enabled;
            secondFacultySelect.required = enabled;
        }
        const isLab = !academicSection.classList.contains('hidden') && Boolean(selectedSubject?.value);
        const useGroup = isLab && labGroupMode.value === 'Group';
        [...subjectGroupSelect.options].slice(1).forEach(option => { const matches = option.dataset.departmentId === departmentSelect.value && option.dataset.batchId === batchSelect.value; option.hidden = option.disabled = !matches; });
        if (subjectGroupSelect.selectedOptions[0]?.disabled) subjectGroupSelect.value = '';
        labGroupModeSection.classList.toggle('hidden', !isLab);
        labGroupMode.disabled = !isLab;
        subjectGroupSection.classList.toggle('hidden', !useGroup);
        subjectGroupSelect.disabled = !useGroup;
        if (!useGroup) subjectGroupSelect.value = '';
    }
    function updateRepeatFields() {
        const weekly = repeatMode.value === 'Weekly';
        weeklyWeekdaysSection.classList.toggle('hidden', !weekly);
        weeklyWeekdaysSection.querySelectorAll('input').forEach(input => input.disabled = !weekly);
    }
    function applyMakeupSource() {
        const option = makeupSource.options[makeupSource.selectedIndex];
        if (!option?.value) return;
        teacherSelect.value = option.dataset.teacherId;
        departmentSelect.value = option.dataset.departmentId;
        updateAcademicFields();
        batchSelect.value = option.dataset.batchId;
        subjectSelect.value = option.dataset.subjectId;
        if (window.jQuery) window.jQuery(teacherSelect).add(subjectSelect).trigger('change.select2');
    }
    assignmentType.addEventListener('change', updateDutyFields);
    repeatMode.addEventListener('change', updateRepeatFields);
    departmentSelect.addEventListener('change', updateAcademicFields);
    sessionSelect.addEventListener('change', updateAcademicFields);
    semesterSelect.addEventListener('change', updateAcademicFields);
    batchSelect.addEventListener('change', updateLabGroupFields);
    subjectSelect.addEventListener('change', updateLabGroupFields);
    labGroupMode.addEventListener('change', updateLabGroupFields);
    if (addSecondFaculty) addSecondFaculty.addEventListener('change', updateLabGroupFields);
    makeupSource.addEventListener('change', applyMakeupSource);
    updateDutyFields();
    updateRepeatFields();
    updateAcademicFields();
    updateLabGroupFields();
    if (makeupSource.value) applyMakeupSource();
</script>
@endsection
@push('scripts')
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>$(function () { $('#subject-id').select2({ placeholder: 'Search subject by code or name', width: '100%' }).on('select2:select select2:clear', updateLabGroupFields); $('.select2-teacher').select2({ placeholder: 'Search faculty by name', width: '100%' }); });</script>
@endpush
