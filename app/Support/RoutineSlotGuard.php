<?php

namespace App\Support;

use Carbon\Carbon;

class RoutineSlotGuard
{
    /** Check all assignments together so a shared class cannot exceed two teachers. */
    public static function conflicts(array $candidate, iterable $others): bool
    {
        return self::conflictDetails($candidate, $others, 1) !== [];
    }

    /** Return the conflicting bookings and reasons, using the same shared-class rules. */
    public static function conflictDetails(array $candidate, iterable $others, int $limit = PHP_INT_MAX): array
    {
        if (($candidate['Status'] ?? 'Active') !== 'Active') return [];
        [$start, $end] = self::times($candidate);
        $sharedRows = [];
        $conflicts = [];
        foreach ($others as $other) {
            $row = (array) $other;
            if (($row['Status'] ?? 'Active') !== 'Active') continue;
            [$otherStart, $otherEnd] = self::times($row);
            if (!$start->lt($otherEnd) || !$end->gt($otherStart)) continue;
            $sameTeacher = !empty($candidate['RosterPersonID']) && (string) $candidate['RosterPersonID'] === (string) ($row['RosterPersonID'] ?? '');
            $sameRoom = !empty($candidate['RosterLocationID']) && (string) $candidate['RosterLocationID'] === (string) ($row['RosterLocationID'] ?? '');
            if ($sameTeacher) {
                $conflicts[] = ['other' => $row, 'reasons' => $sameRoom ? ['Same faculty', 'Same room'] : ['Same faculty']];
                if (count($conflicts) >= $limit) break;
                continue;
            }
            if (!$sameRoom) continue;
            $sameClass = ($candidate['AssignmentType'] ?? null) === 'Class Duty' && ($row['AssignmentType'] ?? null) === 'Class Duty'
                && !empty($candidate['SubjectID']) && $start->equalTo($otherStart) && $end->equalTo($otherEnd);
            foreach (['SubjectID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID'] as $key) {
                if ((string) ($candidate[$key] ?? '') !== (string) ($row[$key] ?? '')) $sameClass = false;
            }
            if (!$sameClass) {
                $conflicts[] = ['other' => $row, 'reasons' => ['Same room']];
                if (count($conflicts) >= $limit) break;
                continue;
            }
            $sharedRows[] = $row;
            if (count($sharedRows) === 2) {
                foreach ($sharedRows as $sharedRow) {
                    $conflicts[] = ['other' => $sharedRow, 'reasons' => ['More than two faculty in the same class']];
                    if (count($conflicts) >= $limit) break 2;
                }
            } elseif (count($sharedRows) > 2) {
                $conflicts[] = ['other' => $row, 'reasons' => ['More than two faculty in the same class']];
                if (count($conflicts) >= $limit) break;
            }
        }
        return $conflicts;
    }

    private static function times(array $row): array
    {
        $start = Carbon::parse($row['RosterDate'].' '.$row['StartTime']);
        $end = Carbon::parse($row['RosterDate'].' '.$row['EndTime']);
        if (!empty($row['CrossesMidnight'])) $end->addDay();
        return [$start, $end];
    }
}
