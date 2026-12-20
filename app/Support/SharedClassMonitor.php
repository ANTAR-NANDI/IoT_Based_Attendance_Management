<?php

namespace App\Support;

use Illuminate\Support\Collection;

class SharedClassMonitor
{
    /** Combine matching ordinary class assignments while retaining each teacher's result. */
    public static function classes(Collection $rows): Collection
    {
        return $rows->filter(fn ($row) => in_array($row['AssignmentType'], ['Class Duty', 'Makeup Class', 'Rescheduled Class'], true) && $row['Status'] !== 'Holiday')
            ->unique('RosterAssignmentID')->groupBy(function ($row) {
                if ($row['AssignmentType'] !== 'Class Duty' || empty($row['SubjectID']) || empty($row['RosterLocationID'])) return 'assignment:'.$row['RosterAssignmentID'];
                return json_encode(['class', $row['RosterDate'], $row['StartRaw'], $row['EndRaw'], $row['RosterLocationID'], $row['SubjectID'], $row['DepartmentID'], $row['BatchID'], $row['AcademicSectionID'] ?? null, $row['SubjectGroupID'] ?? null, $row['AcademicSectionName'] ?? null, $row['SubjectGroupName'] ?? null]);
            })->map(function ($members) {
                $taken = $members->first(fn ($row) => in_array($row['Status'], ['Present', 'No Punch-out', 'Proxy'], true));
                $pending = $members->first(fn ($row) => in_array($row['Status'], ['Upcoming', 'Running'], true));
                $primary = $taken ?? $pending ?? $members->first();
                $primary['classMembers'] = $members->values()->all();
                return $primary;
            })->values();
    }
}
