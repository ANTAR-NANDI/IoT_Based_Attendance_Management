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

    public function test_shared_class_requires_identical_audience_and_time(): void
    {
        $candidate = $this->row(['RosterPersonID' => 2]);
        $this->assertFalse(RoutineSlotGuard::conflicts($candidate, [$this->row()]));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(['SubjectID' => 2])]));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(['BatchID' => 2])]));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(['StartTime' => '09:30', 'EndTime' => '10:30'])]));
        $this->assertTrue(RoutineSlotGuard::conflicts($candidate, [$this->row(), $this->row(['RosterPersonID' => 3])]));
    }

    public function test_adjacent_slots_are_allowed_and_overnight_overlap_is_blocked(): void
    {
        $candidate = $this->row(['StartTime' => '10:00', 'EndTime' => '11:00']);
        $this->assertFalse(RoutineSlotGuard::conflicts($candidate, [$this->row()]));
        $overnight = $this->row(['RosterDate' => '2026-12-20', 'StartTime' => '23:00', 'EndTime' => '09:30', 'CrossesMidnight' => true]);
        $this->assertTrue(RoutineSlotGuard::conflicts($this->row(['RosterPersonID' => 2]), [$overnight]));
    }

    public function test_details_show_every_teacher_and_room_conflict_and_shared_capacity(): void
    {
        $candidate = $this->row();
        $sameTeacher = $this->row(['RosterLocationID'=>2, 'SubjectID'=>2]);
        $sameRoom = $this->row(['RosterPersonID'=>2, 'SubjectID'=>2]);
        $details = RoutineSlotGuard::conflictDetails($candidate, [$sameTeacher, $sameRoom]);
        $this->assertCount(2, $details);
        $this->assertSame(['Same faculty'], $details[0]['reasons']);
        $this->assertSame(['Same room'], $details[1]['reasons']);
        $shared = RoutineSlotGuard::conflictDetails($candidate, [$this->row(['RosterPersonID'=>2]), $this->row(['RosterPersonID'=>3])]);
        $this->assertCount(2, $shared);
        $this->assertSame(['More than two faculty in the same class'], $shared[0]['reasons']);
    }
}
