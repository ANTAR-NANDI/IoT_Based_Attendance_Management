<?php

namespace App\Support;

use Carbon\Carbon;

class RoutineSlotGuard
{
    /** Check all assignments together so a shared lab cannot exceed two teachers. */
    public static function conflicts(array $candidate, iterable $others, ?string $subjectType): bool
    {
        if (($candidate['Status'] ?? 'Active') !== 'Active') return false;
        [$start, $end] = self::times($candidate);
        $shared = 0;
        foreach ($others as $other) {
            $row = (array) $other;
            if (($row['Status'] ?? 'Active') !== 'Active') continue;
            [$otherStart, $otherEnd] = self::times($row);
            if (!$start->lt($otherEnd) || !$end->gt($otherStart)) continue;
            if (!empty($candidate['RosterPersonID']) && (string) $candidate['RosterPersonID'] === (string) ($row['RosterPersonID'] ?? '')) return true;
            if (empty($candidate['RosterLocationID']) || (string) $candidate['RosterLocationID'] !== (string) ($row['RosterLocationID'] ?? '')) continue;
            $sameLab = preg_match('/\blab(?:oratory)?\b/i', (string) $subjectType)
                && ($candidate['AssignmentType'] ?? null) === 'Class Duty' && ($row['AssignmentType'] ?? null) === 'Class Duty'
                && !empty($candidate['SubjectID']) && $start->equalTo($otherStart) && $end->equalTo($otherEnd);
            foreach (['SubjectID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID'] as $key) {
                if ((string) ($candidate[$key] ?? '') !== (string) ($row[$key] ?? '')) $sameLab = false;
            }
            if (!$sameLab || ++$shared > 1) return true;
        }
        return false;
    }

    private static function times(array $row): array
    {
        $start = Carbon::parse($row['RosterDate'].' '.$row['StartTime']);
        $end = Carbon::parse($row['RosterDate'].' '.$row['EndTime']);
        if (!empty($row['CrossesMidnight'])) $end->addDay();
        return [$start, $end];
    }
}
