<?php

namespace App\Support;

use Illuminate\Support\Str;

class PermissionCatalog
{
    public static function groups(): array
    {
        return [
            'Dashboard' => ['dashboard.view' => 'View dashboard', 'dashboard.details' => 'View dashboard details'],
            'Routine management' => ['routine.view' => 'View', 'routine.add' => 'Add', 'routine.upload' => 'Upload', 'routine.edit' => 'Edit', 'routine.delete' => 'Delete'],
            'Student management' => ['student.upload' => 'Upload', 'student.view' => 'View', 'student.add' => 'Add', 'student.edit' => 'Edit', 'student.delete' => 'Delete'],
            'Attendance management' => ['attendance.view' => 'View', 'attendance.mark' => 'Mark', 'attendance.edit' => 'Edit', 'attendance.update' => 'Approve / update'],
            'Employee management' => ['employee.view' => 'View', 'employee.add' => 'Add', 'employee.upload' => 'Upload', 'employee.edit' => 'Edit', 'employee.delete' => 'Delete'],
            'Holiday management' => ['holiday.view' => 'View', 'holiday.add' => 'Add', 'holiday.edit' => 'Edit', 'holiday.delete' => 'Delete'],
            'Report management' => ['report.view' => 'View', 'report.download' => 'Download', 'report.export' => 'Export / PDF'],
            'Makeup class management' => ['makeup.view' => 'View', 'makeup.add' => 'Add', 'makeup.edit' => 'Edit', 'makeup.delete' => 'Delete'],
            'Administration' => ['settings.manage' => 'Manage system and academic setup', 'permissions.manage' => 'Manage roles and permissions'],
            'Audit trail' => ['audit.view' => 'View activity logs', 'audit.export' => 'Export activity logs'],
        ];
    }

    public static function keys(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::groups())));
    }

    /** Unmapped administration routes are denied. */
    public static function forRoute(string $name): ?string
    {
        if (Str::is('data-exports.*', $name)) return 'permissions.manage';
        if (Str::is('permissions.*', $name)) return 'permissions.manage';
        if (Str::is('report-settings.*', $name)) return 'settings.manage';
        if ($name === 'activity.index' || $name === 'activity.show') return 'audit.view';
        if ($name === 'activity.export') return 'audit.export';
        if ($name === 'dashboard') return 'dashboard.view';
        if (Str::is('dashboard.*', $name)) return 'dashboard.details';
        if ($name === 'campus-attendance.approval') return 'attendance.update';
        if ($name === 'reports.teacher-daily-attendance.corrections.store') return 'attendance.edit';
        if (Str::is('makeup-classes.import.*', $name)) return 'makeup.add';
        if (Str::is('students.import.*', $name)) return 'student.upload';
        if (Str::is('student-enrollments.*', $name)) return match ($name) {
            'student-enrollments.index' => 'student.view',
            'student-enrollments.create', 'student-enrollments.store', 'student-enrollments.bulk.create', 'student-enrollments.bulk.store' => 'student.add',
            'student-enrollments.edit', 'student-enrollments.update' => 'student.edit',
            default => null,
        };
        if (Str::is('students.*', $name)) return self::resourceAction($name, 'student');
        if (Str::is('*.import.template', $name)) return match (true) {
            Str::is('roster.assignments.*', $name) => 'routine.upload',
            Str::is('roster.people.*', $name) => 'employee.upload',
            default => 'settings.manage',
        };
        if (Str::is('roster.assignments.import.*', $name)) return 'routine.upload';
        if (in_array($name, ['roster.assignments.excel.export', 'roster.assignments.excel.download'], true)) return 'routine.view';
        if (Str::is('roster.assignments.excel.*', $name)) return 'routine.edit';
        if (Str::is('roster.assignments.data-delete.*', $name)) return 'routine.delete';
        if (Str::is('roster.people.import.*', $name)) return 'employee.upload';
        if (in_array($name, ['campus-attendance.report.pdf', 'reports.roster-attendance.pdf', 'reports.teacher-monthly.pdf', 'reports.teacher-class-load.pdf', 'reports.subject-routine.pdf', 'reports.teacher-exceptions.pdf', 'reports.morning-yesterday-out.pdf', 'reports.employee-movement-attendance.pdf', 'reports.first-last-punch.csv', 'reports.first-last-punch.pdf', 'reports.makeup-classes.csv', 'reports.makeup-classes.pdf'], true)) return 'report.download';
        if (in_array($name, ['reports.room-attendance.pdf', 'reports.teacher-attendance.pdf', 'reports.teacher-daily-attendance.pdf'], true)) return 'report.export';
        if (in_array($name, ['campus-attendance.report', 'reports.teacher-daily-attendance', 'reports.employee-movement-attendance', 'reports.morning-yesterday-out', 'reports.first-last-punch'], true)) return 'attendance.view';
        if (in_array($name, ['reports.roster-attendance', 'reports.room-attendance', 'reports.teacher-attendance', 'reports.teacher-monthly', 'reports.teacher-class-load', 'reports.teacher-class-load.subjects', 'reports.subject-routine', 'reports.teacher-exceptions', 'reports.makeup-classes', 'roster.people.statistics'], true)) return 'report.view';
        if (Str::is('makeup-classes.*', $name)) return self::resourceAction($name, 'makeup');
        if (Str::is('holidays.*', $name)) return $name === 'holidays.weekly-settings.update' ? 'holiday.edit' : self::resourceAction($name, 'holiday');
        if (Str::is('roster.people.*', $name)) return self::resourceAction($name, 'employee');
        if (Str::is('roster.assignments.*', $name)) {
            if (Str::is('*.create-multiple', $name) || Str::is('*.store-multiple', $name)) return 'routine.add';
            return self::resourceAction($name, 'routine');
        }
        if (Str::is('roster.rotation.*', $name)) return 'routine.add';
        if (Str::is(['devices.*', 'departments.*', 'designations.*', 'batches.*', 'sessions.*', 'semesters.*', 'department-sections.*', 'subject-sections.*', 'subject-groups.*', 'subjects.*', 'roster.locations.*', 'roster.shifts.*', 'roster.settings.*', 'campus-attendance.settings*', 'attendance-settings.*'], $name)) return 'settings.manage';
        return null;
    }

    private static function resourceAction(string $name, string $module): ?string
    {
        $action = Str::afterLast($name, '.');
        return match ($action) {
            'index', 'show' => $module.'.view',
            'create', 'store' => $module.'.add',
            'edit', 'update' => $module.'.edit',
            'destroy' => $module.'.delete',
            default => null,
        };
    }
}
