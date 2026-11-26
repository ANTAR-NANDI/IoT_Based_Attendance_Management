<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DailyPunches
{
    public static function biometricKey($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || !ctype_digit($value)) return null;
        return ltrim($value, '0') ?: '0';
    }

    /** Avoid attributing one numeric device ID to more than one person. */
    public static function uniquePeople($people)
    {
        return $people->filter(fn ($person) => self::biometricKey($person->ZKUserID) !== null)
            ->groupBy(fn ($person) => self::biometricKey($person->ZKUserID))
            ->filter(fn ($group) => $group->count() === 1)
            ->map(fn ($group) => $group->first());
    }

    public static function lastOnDate($people, string $date)
    {
        $globallyUnique = self::uniquePeople(DB::table('tblRosterPerson')->get(['RosterPersonID', 'ZKUserID']));
        $keys = self::uniquePeople($people)->keys()->intersect($globallyUnique->keys())->all();
        if (!$keys) return collect();
        $start = Carbon::parse($date)->startOfDay();
        return DB::table('tblAttendanceLog')->whereIn('EmployeeID', $keys)
            ->where('PunchTime', '>=', $start)->where('PunchTime', '<', $start->copy()->addDay())
            ->selectRaw('EmployeeID, MAX(PunchTime) as LastPunch')->groupBy('EmployeeID')->get()
            ->keyBy(fn ($row) => self::biometricKey($row->EmployeeID));
    }
}
