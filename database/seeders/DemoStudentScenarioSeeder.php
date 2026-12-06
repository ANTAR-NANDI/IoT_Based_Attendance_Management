<?php

namespace Database\Seeders;

use App\Support\DailyPunches;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DemoStudentScenarioSeeder extends Seeder
{
    public function run(): void
    {
        $connection = config('database.default');
        $host = config("database.connections.{$connection}.host");
        if (!app()->environment('local', 'testing') || ($connection !== 'sqlite' && !in_array($host, ['127.0.0.1', 'localhost', '::1'], true))) {
            throw new \RuntimeException('This demo seeder can run only on a local or test database.');
        }
        if (!Schema::hasTable('students') || !Schema::hasTable('student_subject_enrollments')) throw new \RuntimeException('Run the student migrations first.');

        $code = 'DEMO-STUDENT';
        if (DB::table('tblDepartment')->where('DepartmentCode', $code)->exists() || DB::table('students')->whereIn('student_id', ['DEMO-50-001', 'DEMO-50-002'])->exists()) {
            throw new \RuntimeException('Demo identifiers already exist. No records were changed.');
        }
        $biometricIds = ['990000000000000001', '990000000000000002'];
        $existing = DB::table('tblRosterPerson')->whereNotNull('ZKUserID')->pluck('ZKUserID')->map(fn ($id) => DailyPunches::biometricKey($id))->filter()->all();
        if (array_intersect($biometricIds, $existing)) throw new \RuntimeException('A demo ZKT ID is already in use. No records were changed.');
        $now = now();
        DB::transaction(function () use ($code, $biometricIds, $now) {
            $department = DB::table('tblDepartment')->insertGetId(['DepartmentCode' => $code, 'DepartmentName' => 'DEMO - Student Enrollment', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $batch50 = DB::table('tblBatch')->insertGetId(['DepartmentID' => $department, 'BatchName' => 'DEMO Batch 50', 'Session' => '2026', 'Semester' => '4', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $batch51 = DB::table('tblBatch')->insertGetId(['DepartmentID' => $department, 'BatchName' => 'DEMO Batch 51', 'Session' => '2026', 'Semester' => '4', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $section50 = DB::table('tblAcademicSection')->insertGetId(['DepartmentID' => $department, 'BatchID' => $batch50, 'AcademicSectionName' => 'DEMO A', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $section51 = DB::table('tblAcademicSection')->insertGetId(['DepartmentID' => $department, 'BatchID' => $batch51, 'AcademicSectionName' => 'DEMO B', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $group50 = DB::table('tblSubjectGroup')->insertGetId(['DepartmentID' => $department, 'BatchID' => $batch50, 'SubjectGroupName' => 'DEMO Group 1', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $group51 = DB::table('tblSubjectGroup')->insertGetId(['DepartmentID' => $department, 'BatchID' => $batch51, 'SubjectGroupName' => 'DEMO Group 2', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
            $course = DB::table('tblSubject')->insertGetId(['Code' => 'DEMO-CSE-401', 'SubjectName' => 'DEMO - Programming', 'DepartmentID' => $department, 'SubjectType' => 'Theory', 'Section' => 'General', 'created_at' => $now, 'updated_at' => $now]);
            $nextCourse = DB::table('tblSubject')->insertGetId(['Code' => 'DEMO-CSE-501', 'SubjectName' => 'DEMO - Databases', 'DepartmentID' => $department, 'SubjectType' => 'Theory', 'Section' => 'General', 'created_at' => $now, 'updated_at' => $now]);
            $studentIds = [];
            foreach (['DEMO Student One', 'DEMO Student Two'] as $i => $name) {
                $person = DB::table('tblRosterPerson')->insertGetId(['PersonName' => $name, 'RoleName' => 'Student', 'CampusRole' => 'Student', 'DepartmentID' => $department, 'DepartmentName' => 'DEMO - Student Enrollment', 'ZKUserID' => $biometricIds[$i], 'RunsRoster' => 0, 'WorkMode' => 'Normal', 'Status' => 1, 'created_at' => $now, 'updated_at' => $now]);
                $studentIds[] = DB::table('students')->insertGetId(['roster_person_id' => $person, 'student_id' => 'DEMO-50-00'.($i + 1), 'department_id' => $department, 'batch_id' => $batch50, 'section_id' => $section50, 'group_id' => $group50, 'created_at' => $now, 'updated_at' => $now]);
            }
            foreach ($studentIds as $id) DB::table('student_subject_enrollments')->insert(['student_id' => $id, 'subject_id' => $course, 'department_id' => $department, 'batch_id' => $batch50, 'section_id' => $section50, 'group_id' => $group50, 'enrollment_type' => 'Regular', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'remarks' => 'DEMO - earlier regular attempt', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('student_subject_enrollments')->insert(['student_id' => $studentIds[0], 'subject_id' => $course, 'department_id' => $department, 'batch_id' => $batch51, 'section_id' => $section51, 'group_id' => $group51, 'enrollment_type' => 'Retake', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'remarks' => 'DEMO - retake with another batch', 'created_at' => $now, 'updated_at' => $now]);
            DB::table('student_subject_enrollments')->insert(['student_id' => $studentIds[0], 'subject_id' => $nextCourse, 'department_id' => $department, 'batch_id' => $batch50, 'section_id' => $section50, 'group_id' => $group50, 'enrollment_type' => 'Regular', 'start_date' => '2026-07-01', 'end_date' => '2026-12-31', 'remarks' => 'DEMO - later regular subject; semester promotion is not yet implemented', 'created_at' => $now, 'updated_at' => $now]);
        });
        $this->command?->info('Created two DEMO students and four DEMO enrollment records. No device punches were added.');
    }
}
