<?php

namespace Tests\Unit;

use App\Support\SharedClassMonitor;
use PHPUnit\Framework\TestCase;

class SharedClassMonitorTest extends TestCase
{
    private function row(int $id, string $status, array $changes = []): array
    {
        return $changes + ['RosterAssignmentID' => $id, 'AssignmentType' => 'Class Duty', 'Status' => $status, 'RosterDate' => '2026-12-19', 'StartRaw' => '09:00:00', 'EndRaw' => '10:00:00', 'RosterLocationID' => 3, 'SubjectID' => 10, 'DepartmentID' => 1, 'BatchID' => 50, 'AcademicSectionID' => 1, 'SubjectGroupID' => 2, 'PersonName' => 'Teacher '.$id];
    }

    public function test_shared_class_counts_once_when_one_teacher_is_present(): void
    {
        $classes = SharedClassMonitor::classes(collect([$this->row(1, 'Absent'), $this->row(2, 'Present')]));
        $this->assertCount(1, $classes);
        $this->assertSame('Present', $classes[0]['Status']);
        $this->assertCount(2, $classes[0]['classMembers']);
    }

    public function test_shared_class_is_pending_until_all_grace_periods_expire(): void
    {
        $classes = SharedClassMonitor::classes(collect([$this->row(1, 'Absent'), $this->row(2, 'Running')]));
        $this->assertCount(1, $classes);
        $this->assertSame('Running', $classes[0]['Status']);
    }

    public function test_distinct_group_and_holidays_are_not_merged(): void
    {
        $classes = SharedClassMonitor::classes(collect([$this->row(1, 'Absent'), $this->row(2, 'Absent', ['SubjectGroupID' => 3]), $this->row(3, 'Holiday')]));
        $this->assertCount(2, $classes);
    }
}
