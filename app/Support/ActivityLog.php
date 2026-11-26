<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ActivityLog
{
    /** Never persist request bodies, credentials, tokens or arbitrary exception text. */
    public static function record(Request $request, string $module, string $action, string $status, string $description, ?string $recordId = null, mixed $before = null, mixed $after = null, $actor = null): void
    {
        try {
            $actor = $actor ?? $request->user();
            DB::table('activity_logs')->insert([
                'user_id' => $actor?->id, 'user_name' => $actor?->name,
                'module' => $module, 'action' => $action, 'status' => $status,
                'description' => $description, 'record_id' => $recordId,
                'before_data' => $before === null ? null : json_encode($before, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'after_data' => $after === null ? null : json_encode($after, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'ip_address' => $request->ip(), 'created_at' => now(),
            ]);
        } catch (Throwable $exception) {
            try { Log::warning('Activity audit write failed', ['exception_type' => get_class($exception)]); } catch (Throwable) {}
        }
    }

    /** Safe fields only; account credentials and unrelated sensitive fields are never read. */
    public static function snapshot(?array $target, ?string $id): ?array
    {
        if (!$target || !$id || !ctype_digit($id)) return null;
        try {
            [$table, $key, $fields] = $target;
            $query = DB::table($table)->where($key, $id);
            foreach ($target[3] ?? [] as $column => $value) $query->where($column, $value);
            if (!empty($target[4])) $query->orderByDesc($target[4]);
            $row = $query->first($fields);
            return $row ? (array) $row : null;
        } catch (Throwable) { return null; }
    }
}
