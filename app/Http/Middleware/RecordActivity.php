<?php

namespace App\Http\Middleware;

use App\Support\ActivityLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RecordActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName() ?? '';
        $method = $request->method();
        $report = Str::is(['reports.*', 'employee.attendance.report', 'employee.attendance.pdf', 'campus-attendance.report', 'campus-attendance.report.pdf', 'activity.export', 'data-exports.download'], $name);
        $mutation = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        if (!$mutation && !($method === 'GET' && $report && !Str::endsWith($name, '.subjects'))) return $next($request);

        $module = $this->module($name);
        $action = match (true) {
            Str::contains($name, '.import.') && $mutation => 'Upload',
            $name === 'reports.teacher-daily-attendance.corrections.store' => 'Edit',
            Str::endsWith($name, ['.pdf', '.csv']) || in_array($name, ['activity.export', 'data-exports.download'], true) => 'Download',
            !$mutation => 'View',
            $method === 'DELETE' => 'Delete',
            in_array($method, ['PUT', 'PATCH'], true) => 'Update',
            default => 'Add',
        };
        $parameters = $request->route()?->parameters() ?? [];
        $id = null;
        foreach ($parameters as $value) if (is_scalar($value) && ctype_digit((string) $value)) { $id = (string) $value; break; }
        if (Str::is('report-settings.*', $name)) $id = '1';
        $lookupId = $id;
        $target = $this->target($name, $request);
        $before = $mutation ? ActivityLog::snapshot($target, $id) : null;
        try {
            $response = $next($request);
            $newFlash = $request->hasSession() ? $request->session()->get('_flash.new', []) : [];
            $failed = $response->getStatusCode() >= 400 || in_array('error', $newFlash, true) || in_array('errors', $newFlash, true);
            if (!$failed && $request->attributes->has('activity_record_id')) $id = (string) $request->attributes->get('activity_record_id');
            // Permission changes are logged with full before/after data by the permission service.
            if (!Str::is('permissions.*', $name) || $failed) {
                $after = $mutation && !$failed ? ActivityLog::snapshot($target, $lookupId ?: $id) : null;
                if ($mutation && !$failed && $request->attributes->has('activity_after')) $after = $request->attributes->get('activity_after');
                $description = $action.' · '.$name;
                if ($name === 'data-exports.download') $description .= ' · '.(string) $request->route('type');
                ActivityLog::record($request, $module, $action, $failed ? 'Failed' : 'Successful', $description, $id, $before, $after);
            }
            return $response;
        } catch (Throwable $exception) {
            ActivityLog::record($request, $module, $action, 'Failed', $action.' · '.$name, $id, $before);
            throw $exception;
        }
    }

    private function module(string $name): string
    {
        return match (true) {
            Str::is('permissions.*', $name) => 'Permissions',
            Str::is('roster.assignments.*', $name), Str::is('roster.rotation.*', $name) => 'Routine',
            Str::is('roster.people.*', $name) => 'Employee',
            Str::is('students.*', $name) => 'Student',
            Str::is('student-enrollments.*', $name) => 'Student enrollment',
            Str::is('holidays.*', $name) => 'Holiday',
            Str::is('makeup-classes.*', $name) => 'Makeup class',
            Str::is('reports.teacher-daily-attendance.corrections.*', $name), $name === 'campus-attendance.approval' => 'Attendance',
            Str::is('reports.*', $name), Str::is('employee.attendance.*', $name), in_array($name, ['campus-attendance.report', 'campus-attendance.report.pdf'], true) => 'Report',
            Str::is('activity.*', $name) => 'Activity log',
            Str::is('data-exports.*', $name) => 'Data export',
            default => 'System',
        };
    }

    private function target(string $name, Request $request): ?array
    {
        if (in_array($name, ['campus-attendance.approval', 'reports.teacher-daily-attendance.corrections.store'], true)) {
            $date = $request->input('AttendanceDate');
            if (!is_string($date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) return null;
            if ($name === 'campus-attendance.approval') return ['tblCampusAttendanceApproval', 'RosterPersonID', ['CampusAttendanceApprovalID', 'RosterPersonID', 'AttendanceDate', 'IsApproved', 'ApprovedByUserID'], ['AttendanceDate' => $date]];
            return ['tblTeacherAttendanceCorrection', 'RosterPersonID', ['TeacherAttendanceCorrectionID', 'RosterPersonID', 'AttendanceDate', 'OriginalFirstIn', 'OriginalLastOut', 'CorrectedFirstIn', 'CorrectedLastOut', 'CorrectedByUserID'], ['AttendanceDate' => $date], 'TeacherAttendanceCorrectionID'];
        }
        return match (true) {
            Str::is('report-settings.*', $name) => ['report_settings', 'id', ['id', 'organization_name', 'address', 'footer_text', 'logo_mime']],
            Str::is('student-enrollments.*', $name) && !Str::is('student-enrollments.bulk.*', $name) => ['student_subject_enrollments', 'id', ['id', 'student_id', 'subject_id', 'department_id', 'batch_id', 'section_id', 'group_id', 'enrollment_type', 'start_date', 'end_date', 'remarks']],
            Str::is('students.*', $name) && !Str::contains($name, '.import.') => ['students', 'id', ['id', 'roster_person_id', 'student_id', 'department_id', 'batch_id', 'section_id', 'group_id']],
            Str::is('holidays.*', $name) && $name !== 'holidays.weekly-settings.update' => ['tblHolidaySetup', 'id', ['id', 'HolidayName', 'holidaydate', 'type']],
            Str::is('roster.people.*', $name) && !Str::contains($name, '.import.') => ['tblRosterPerson', 'RosterPersonID', ['RosterPersonID', 'PersonName', 'EmployeeCode', 'DepartmentID', 'DesignationID', 'CampusRole', 'WorkMode', 'Status']],
            Str::is('roster.assignments.*', $name), Str::is('makeup-classes.*', $name) => ['tblRosterAssignment', 'RosterAssignmentID', ['RosterAssignmentID', 'RosterDate', 'RosterPersonID', 'ProxyPersonID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID', 'SubjectID', 'RosterLocationID', 'AssignmentType', 'StartTime', 'EndTime', 'Status']],
            default => null,
        };
    }
}
