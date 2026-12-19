<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ZktHistoryRequest
{
    public static function enqueue(int $personId, mixed $rawId): void
    {
        if (!config('database.zkt_source_connection')) return;
        $key = DailyPunches::biometricKey($rawId);
        if ($key === null || $key === '0' || strlen($key) > 18) return;
        if (!Schema::hasTable('zkt_history_requests')) throw new \RuntimeException('Run the ZKT sync migration before adding faculty.');
        DB::table('zkt_history_requests')->updateOrInsert(['roster_person_id' => $personId], ['zkt_user_id' => $key, 'request_token' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
    }
}
