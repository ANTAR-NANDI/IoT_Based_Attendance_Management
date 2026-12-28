<!doctype html>
<html><head><meta charset="utf-8"><style>
    @page { margin: 25px 28px; }
    body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 8px; }
    h1 { font-size: 17px; margin: 0 0 5px; }
    .period { color: #52606d; margin: 0 0 12px; }
    table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    th, td { border: 1px solid #bcc7d4; padding: 5px; text-align: left; vertical-align: top; overflow-wrap: break-word; }
    th { background: #173b63; color: #fff; }
    .muted { color: #52606d; font-size: 7px; }
    .time { white-space: nowrap; }
    .empty { text-align: center; padding: 15px; }
</style></head><body>
@include('partials.report-header')
<h1>First/Last Punch Report</h1>
<p class="period">{{ \Carbon\Carbon::parse($fromDate)->format('d M Y') }} to {{ \Carbon\Carbon::parse($toDate)->format('d M Y') }} &middot; {{ config('app.timezone') }}</p>
<table>
    <thead><tr><th style="width:10%">Employee / Faculty ID</th><th style="width:15%">Name</th><th style="width:16%">Department</th><th style="width:12%">Designation</th><th style="width:10%">Date</th><th style="width:10%">First punch</th><th style="width:10%">Last punch</th><th style="width:7%">Elapsed</th><th style="width:10%">Status</th></tr></thead>
    <tbody>@forelse($rows as $row)
        <tr><td>{{ $row['code'] ?: 'N/A' }}<br><span class="muted">Device ID: {{ $row['biometric'] }}</span></td><td>{{ $row['name'] }}<br><span class="muted">{{ $row['type'] }}</span></td><td>{{ $row['department'] ?: 'N/A' }}</td><td>{{ $row['designation'] ?: 'N/A' }}</td><td>{{ \Carbon\Carbon::parse($row['date'])->format('d M Y') }}</td><td class="time">{{ $row['first'] }}</td><td class="time">{{ $row['last'] }}</td><td>{{ $row['elapsed'] !== null ? intdiv($row['elapsed'], 60).'h '.($row['elapsed'] % 60).'m' : 'N/A' }}</td><td>{{ $row['status'] }}</td></tr>
    @empty<tr><td colspan="9" class="empty">No matching faculty or employee punches found.</td></tr>@endforelse</tbody>
</table>
@include('partials.report-footer')
</body></html>
