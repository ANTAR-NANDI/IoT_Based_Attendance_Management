@php($reportFooter = $reportBranding ?? \App\Support\ReportBranding::current())
@if($reportFooter->footer_text)
<div style="text-align:center; margin-top:20px; border-top:1px solid #cbd5e1; padding-top:8px; font-size:10px; white-space:pre-line;">{{ $reportFooter->footer_text }}</div>
@endif
