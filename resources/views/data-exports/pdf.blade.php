<!doctype html>
<html><head><meta charset="utf-8"><style>
@page { margin: 30px 32px; }
body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #172033; }
h1 { font-size: 18px; margin: 0 0 6px; }
p { color: #475569; margin: 0 0 14px; }
.record { margin: 0 0 14px; page-break-inside: avoid; }
.record-title { font-weight: bold; background: #e2e8f0; padding: 5px; }
table { border-collapse: collapse; width: 100%; table-layout: fixed; }
td { border: 1px solid #cbd5e1; padding: 4px; vertical-align: top; word-wrap: break-word; }
.label { width: 18%; color: #475569; font-weight: bold; }
.value { width: 32%; white-space: pre-wrap; }
</style></head><body>
@include('partials.report-header')
<h1>{{ $label }}</h1>
<p>Part {{ $part }} of {{ $parts }} · {{ $records->count() }} of {{ $total }} total records · Generated {{ now()->format('d M Y h:i A') }}</p>
@forelse($records as $record)
    <div class="record"><div class="record-title">Record {{ (($part - 1) * $recordsPerPart) + $loop->iteration }}</div><table>
        @foreach(array_chunk($columns, 2) as $pair)
            <tr>@foreach($pair as $column)<td class="label">{{ $column }}</td><td class="value">{{ $record->{$column} ?? '—' }}</td>@endforeach @if(count($pair) === 1)<td class="label"></td><td class="value"></td>@endif</tr>
        @endforeach
    </table></div>
@empty
    <p>No records found.</p>
@endforelse
@include('partials.report-footer')
</body></html>
