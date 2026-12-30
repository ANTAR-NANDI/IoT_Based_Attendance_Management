<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px 30px; }
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 9px; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        p { color: #475569; margin: 0 0 12px; }
        table { border-collapse: collapse; width: 100%; table-layout: fixed; }
        th, td { border: 1px solid #64748b; padding: 5px; vertical-align: top; }
        th { background: #173b63; color: #fff; text-align: left; }
        th.time { width: 18%; background: #173b63; color: #fff; }
        td.time { background: #f1f5f9; font-weight: bold; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .room-group + .room-group { page-break-before: always; }
        .group-label { font-size: 9px; color: #475569; margin: 0 0 8px; }
        .empty { background: #e2e8f0; color: #475569; text-align: center; vertical-align: middle; }
        .present { background: #dbeafe; } .proxy { background: #fef3c7; } .absent { background: #fee2e2; }
        .small { font-size: 7px; } .status { font-weight: bold; margin-top: 5px; }
    </style>
</head>
<body>
@php($roomGroups = $selectedLocations->chunk(3))
@foreach($roomGroups as $roomGroup)
<div class="room-group">
    @include('partials.report-header')
    <h1>{{ $title }}</h1>
    <p>{{ $subtitle }}</p>
    @if($roomGroups->count() > 1)<p class="group-label">Room group {{ $loop->iteration }} of {{ $roomGroups->count() }}</p>@endif
    @php($groupIds = $roomGroup->pluck('RosterLocationID')->all())
    @php($groupSlots = $matrix->filter(fn ($slot) => count(array_intersect($groupIds, array_keys($slot['rooms']))) > 0))
    <table>
        <thead><tr><th class="time">Date &amp; time slot</th>@foreach($roomGroup as $location)<th>{{ $location->LocationName }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($groupSlots as $slot)
                <tr>
                    <td class="time">{{ \Carbon\Carbon::parse($slot['Date'])->format('d M Y') }}<br>{{ $slot['Start'] }} - {{ $slot['End'] }}</td>
                    @foreach($roomGroup as $location)
                        @php($roomRows = $slot['rooms'][$location->RosterLocationID] ?? [])
                        @if(!$roomRows)
                            <td class="empty">Not scheduled</td>
                        @else
                            <td>
                            @foreach($roomRows as $row)
                            @php($color = $row['Status'] === 'Present' ? 'present' : ($row['Status'] === 'Proxy' ? 'proxy' : ($row['Status'] === 'Absent' ? 'absent' : '')))
                            <div class="{{ $color }}" style="padding: 4px; margin-bottom: 5px;">
                                <strong>{{ $row['PersonName'] }}</strong><br>
                                <span class="small">{{ $row['SubjectName'] ? $row['SubjectCode'].' - '.$row['SubjectName'] : $row['AssignmentType'] }}</span><br>
                                <span class="small">{{ $row['SubjectSection'] ? 'Section: '.$row['SubjectSection'] : '' }}{{ $row['AcademicDepartmentName'] ? ' · '.$row['AcademicDepartmentName'] : '' }}<br>{{ $row['BatchName'] ? $row['BatchName'].($row['AcademicSession'] ? ', '.$row['AcademicSession'] : '').($row['AcademicSemester'] ? ', Sem '.$row['AcademicSemester'] : '') : '' }}</span><br>
                                @if($row['Status'] !== 'Present')<div class="status">{{ $row['Status'] }}{{ (float) $row['ShortMinutes'] >= 5 ? ' · '.number_format((float) $row['ShortMinutes'], 2).' min short' : '' }}</div>@endif
                                <span class="small">In: {{ $row['CheckIn'] ?? '-' }} · Out: {{ $row['CheckOut'] ?? ($row['CheckIn'] ? 'No exit punch recorded' : '-') }}</span>
                                <br><span class="small">Late By: {{ ($row['LateByMinutes'] ?? null) !== null ? number_format((float) $row['LateByMinutes'], 2).' min' : 'N/A' }} · Early Out: {{ ($row['EarlyByMinutes'] ?? null) !== null ? number_format((float) $row['EarlyByMinutes'], 2).' min' : 'N/A' }}</span>
                                @if($row['Status'] === 'Proxy' && $row['ActualPerson'])<br><span class="small">Proxy: {{ $row['ActualPerson'] }}</span>@endif
                            </div>
                            @endforeach
                            </td>
                        @endif
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ $roomGroup->count() + 1 }}">No classes or duties scheduled for these rooms.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="small" style="margin-top:14px">Generated: {{ now()->format('d M Y h:i A') }}</p>

@include('partials.report-footer')
</div>
@endforeach
</body>
</html>
