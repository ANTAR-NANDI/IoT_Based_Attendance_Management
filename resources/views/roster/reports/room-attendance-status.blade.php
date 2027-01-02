@php
    $late = $row['LateMinutes'] ?? null;
    $early = $row['EarlyOutMinutes'] ?? null;
    $hasDeviation = ($late !== null && (float) $late > 0) || ($early !== null && (float) $early > 0);
@endphp
<div class="{{ $statusClass ?? '' }}">
    @if($hasDeviation && in_array($row['Status'], ['Present', 'Proxy', 'No Punch-out'], true))
        <strong>{{ $row['Status'] }}</strong><br>
        @if((float) ($late ?? 0) > 0)
            Late By: {{ number_format((float) $late, 2) }} min<br>
        @endif
        Early Out: {{ ($row['CheckOut'] ?? null) !== null ? number_format((float) ($early ?? 0), 2).' min' : 'N/A' }}
    @else
        <strong>{{ $row['Status'] }}</strong>
    @endif
</div>
