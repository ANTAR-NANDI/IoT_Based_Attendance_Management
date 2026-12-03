<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportBranding
{
    public static function current(): object
    {
        $settings = Schema::hasTable('report_settings') ? DB::table('report_settings')->where('id', 1)->first() : null;
        $settings ??= (object) ['organization_name' => null, 'address' => null, 'footer_text' => null, 'logo_mime' => null, 'logo_base64' => null];
        $settings->logo_data_uri = $settings->logo_base64 && in_array($settings->logo_mime, ['image/png', 'image/jpeg'], true)
            ? 'data:'.$settings->logo_mime.';base64,'.$settings->logo_base64 : null;
        return $settings;
    }
}
