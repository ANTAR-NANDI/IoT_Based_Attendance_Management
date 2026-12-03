@php($reportBranding = \App\Support\ReportBranding::current())
@if($reportBranding->organization_name || $reportBranding->address || $reportBranding->logo_data_uri)
<div style="text-align:center; margin-bottom:16px; border-bottom:1px solid #cbd5e1; padding-bottom:10px;">
    @if($reportBranding->logo_data_uri)<img src="{{ $reportBranding->logo_data_uri }}" alt="Organization logo" style="max-height:64px; max-width:120px; object-fit:contain; margin:0 auto 4px;">@endif
    @if($reportBranding->organization_name)<div style="font-size:16px; font-weight:bold;">{{ $reportBranding->organization_name }}</div>@endif
    @if($reportBranding->address)<div style="font-size:10px; white-space:pre-line;">{{ $reportBranding->address }}</div>@endif
</div>
@endif
