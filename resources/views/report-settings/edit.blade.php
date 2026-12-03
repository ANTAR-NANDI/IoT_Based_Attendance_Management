@extends('layouts.master')
@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <div><h1 class="text-2xl font-bold">Report Settings</h1><p class="text-sm text-slate-500">Set the shared header and footer for report pages and PDF downloads.</p></div>
    <form method="POST" action="{{ route('report-settings.update') }}" enctype="multipart/form-data" class="space-y-5 rounded-xl border bg-white p-6">@csrf @method('PUT')
        <div><label for="organization_name" class="block font-medium">Organization name</label><input id="organization_name" name="organization_name" maxlength="200" value="{{ old('organization_name', $settings->organization_name) }}" class="mt-1 w-full rounded border p-2"></div>
        <div><label for="address" class="block font-medium">Address</label><textarea id="address" name="address" rows="3" maxlength="500" class="mt-1 w-full rounded border p-2">{{ old('address', $settings->address) }}</textarea></div>
        <div><label for="logo" class="block font-medium">Logo</label><input id="logo" name="logo" type="file" accept="{{ function_exists('imagecreatefrompng') ? 'image/png,image/jpeg' : 'image/jpeg' }}" class="mt-1 block w-full rounded border p-2"><p class="mt-1 text-sm text-slate-500">{{ function_exists('imagecreatefrompng') ? 'PNG or JPEG' : 'JPEG' }}, up to 1 MB. Upload a new image to replace the current logo.@if(!function_exists('imagecreatefrompng')) PNG requires the PHP GD extension for PDF reports.@endif</p>@if($settings->logo_data_uri)<img src="{{ $settings->logo_data_uri }}" alt="Current report logo" class="mt-3 max-h-20 max-w-40 object-contain"><label class="mt-2 block"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label>@endif</div>
        <div><label for="footer_text" class="block font-medium">Footer text</label><textarea id="footer_text" name="footer_text" rows="3" maxlength="500" class="mt-1 w-full rounded border p-2">{{ old('footer_text', $settings->footer_text) }}</textarea></div>
        <button class="rounded bg-indigo-600 px-5 py-2 text-white">Save settings</button>
    </form>
</div>
@endsection
