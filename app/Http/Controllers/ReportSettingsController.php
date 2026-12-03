<?php

namespace App\Http\Controllers;

use App\Support\ReportBranding;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportSettingsController extends Controller
{
    public function edit()
    {
        return view('report-settings.edit', ['settings' => ReportBranding::current()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'organization_name' => ['nullable', 'string', 'max:200'],
            'address' => ['nullable', 'string', 'max:500'],
            'footer_text' => ['nullable', 'string', 'max:500'],
            'logo' => ['nullable', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:1024', function ($attribute, $file, $fail) {
                if ($file->getMimeType() === 'image/png' && !function_exists('imagecreatefrompng')) {
                    $fail('PNG logos require the PHP GD extension for PDF reports. Upload a JPEG logo or enable GD.');
                }
            }],
            'remove_logo' => ['nullable', 'boolean'],
        ]);
        $update = ['organization_name' => $data['organization_name'] ?? null, 'address' => $data['address'] ?? null, 'footer_text' => $data['footer_text'] ?? null, 'updated_at' => now()];
        if ($request->hasFile('logo')) {
            $file = $request->file('logo');
            $update['logo_mime'] = $file->getMimeType();
            $update['logo_base64'] = base64_encode(file_get_contents($file->getRealPath()));
        } elseif ($request->boolean('remove_logo')) {
            $update['logo_mime'] = null;
            $update['logo_base64'] = null;
        }
        DB::table('report_settings')->updateOrInsert(['id' => 1], $update);
        $request->attributes->set('activity_record_id', 1);

        return redirect()->route('report-settings.edit')->with('success', 'Report settings saved.');
    }
}
