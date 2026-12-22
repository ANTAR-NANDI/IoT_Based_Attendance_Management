<?php

namespace Tests\Unit;

use App\Support\RoutineSlotGuard;
use PHPUnit\Framework\TestCase;

class RoutineSlotGuardTest extends TestCase
{
    private function row(array $changes = []): array
    {
        return array_replace(['RosterDate' => '2026-12-21', 'RosterPersonID' => 1, 'RosterLocationID' => 1, 'SubjectID' => 1, 'DepartmentID' => 1, 'BatchID' => null, 'AcademicSectionID' => null, 'SubjectGroupID' => null, 'AssignmentType' => 'Class Duty', 'Status' => 'Active', 'StartTime' => '09:00', 'EndTime' => '10:00', 'CrossesMidnight' => false], $changes);
    }

    public function test_lab_exception_requires_identical_audience_and_time(): void
    {
        $candidate = $this->row(['RosterPersonID' => 2]);
        $this->assertFalse(RoutineSlotGuard::conflicts($candidate, [$this->row()], 'Lab'));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row()], 'Theory'));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(['BatchID' => 2])], 'Lab'));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(['StartTime' => '09:30', 'EndTime' => '10:30'])], 'Lab'));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(), $this->row(['RosterPersonID' => 3])], 'Lab'));
    }

    public function test_adjacent_slots_are_allowed_and_overnight_overlap_is_blocked(): void
    {
        $candidate = $this->row(['StartTime' => '10:00', 'EndTime' => '11:00']);
        $this->assertFalse(RoutineSlotGuard::conflicts($candidate, [$this->row()], 'Theory'));
        $overnight = $this->row(['RosterDate' => '2026-12-20', 'StartTime' => '23:00', 'EndTime' => '09:30', 'CrossesMidnight' => true]);
        $this->assertTrue(RoutineSlotGuard::conflicts($this->row(['RosterPersonID' => 2]), [$overnight], 'Lab'));
    }
}
