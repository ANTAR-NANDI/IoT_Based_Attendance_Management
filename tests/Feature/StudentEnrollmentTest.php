<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentEnrollmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']); DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->timestamps(); });
        Schema::create('tblDepartment', function (Blueprint $t) { $t->id('DepartmentID'); $t->string('DepartmentName'); $t->boolean('Status'); });
        Schema::create('tblBatch', function (Blueprint $t) { $t->id('BatchID'); $t->string('BatchName'); $t->unsignedBigInteger('DepartmentID'); $t->boolean('Status'); });
        Schema::create('tblAcademicSection', function (Blueprint $t) { $t->id('AcademicSectionID'); $t->string('AcademicSectionName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblSubjectGroup', function (Blueprint $t) { $t->id('SubjectGroupID'); $t->string('SubjectGroupName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblSubjectSection', function (Blueprint $t) { $t->id('SubjectSectionID'); $t->string('SubjectSectionName'); });
        Schema::create('tblSubject', function (Blueprint $t) { $t->id('SubjectID'); $t->string('Code'); $t->string('SubjectName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('SubjectSectionID')->nullable(); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName'); $t->boolean('Status'); });
        Schema::create('students', function (Blueprint $t) { $t->id(); $t->string('student_id'); $t->unsignedBigInteger('roster_person_id'); $t->unsignedBigInteger('department_id'); $t->unsignedBigInteger('batch_id'); $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('group_id')->nullable(); });
        Schema::create('student_subject_enrollments', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('student_id'); $t->unsignedBigInteger('subject_id'); $t->unsignedBigInteger('department_id'); $t->unsignedBigInteger('batch_id'); $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('group_id')->nullable(); $t->string('enrollment_type'); $t->date('start_date'); $t->date('end_date')->nullable(); $t->string('remarks')->nullable(); $t->timestamps(); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at'); });
        DB::table('tblDepartment')->insert(['DepartmentID' => 1, 'DepartmentName' => 'CSE', 'Status' => 1]);
        DB::table('tblBatch')->insert([['BatchID' => 1, 'BatchName' => '50', 'DepartmentID' => 1, 'Status' => 1], ['BatchID' => 2, 'BatchName' => '51', 'DepartmentID' => 1, 'Status' => 1]]);
        DB::table('tblAcademicSection')->insert([['AcademicSectionID' => 1, 'AcademicSectionName' => 'A', 'DepartmentID' => 1, 'BatchID' => 1, 'Status' => 1], ['AcademicSectionID' => 2, 'AcademicSectionName' => 'B', 'DepartmentID' => 1, 'BatchID' => 2, 'Status' => 1]]);
        DB::table('tblSubjectGroup')->insert([['SubjectGroupID' => 1, 'SubjectGroupName' => 'G1', 'DepartmentID' => 1, 'BatchID' => 1, 'Status' => 1], ['SubjectGroupID' => 2, 'SubjectGroupName' => 'G2', 'DepartmentID' => 1, 'BatchID' => 2, 'Status' => 1]]);
        DB::table('tblSubjectSection')->insert(['SubjectSectionID' => 1, 'SubjectSectionName' => 'Theory']);
        DB::table('tblSubject')->insert([['SubjectID' => 1, 'Code' => 'CSE101', 'SubjectName' => 'Programming', 'DepartmentID' => 1, 'SubjectSectionID' => 1], ['SubjectID' => 2, 'Code' => 'CSE101', 'SubjectName' => 'Programming', 'DepartmentID' => 1, 'SubjectSectionID' => null], ['SubjectID' => 3, 'Code' => 'CSE102', 'SubjectName' => 'Math', 'DepartmentID' => 1, 'SubjectSectionID' => 1]]);
        DB::table('tblRosterPerson')->insert([['RosterPersonID' => 1, 'PersonName' => 'Student One', 'Status' => 1], ['RosterPersonID' => 2, 'PersonName' => 'Student Two', 'Status' => 1], ['RosterPersonID' => 3, 'PersonName' => 'Inactive', 'Status' => 0]]);
        DB::table('students')->insert([['id' => 1, 'student_id' => 'S1', 'roster_person_id' => 1, 'department_id' => 1, 'batch_id' => 1, 'section_id' => 1, 'group_id' => 1], ['id' => 2, 'student_id' => 'S2', 'roster_person_id' => 2, 'department_id' => 1, 'batch_id' => 1, 'section_id' => 1, 'group_id' => null], ['id' => 3, 'student_id' => 'S3', 'roster_person_id' => 3, 'department_id' => 1, 'batch_id' => 1, 'section_id' => 1, 'group_id' => null]]);
    }
    private function actor(array $permissions): User { return User::forceCreate(['name' => 'Admin', 'email' => uniqid().'@test.local', 'password' => 'password', 'role' => 'employee', 'permission_overrides' => json_encode($permissions)]); }
    private function enrollment(array $overrides = []): array { return $overrides + ['student_id' => 1, 'subject_id' => 1, 'department_id' => 1, 'batch_id' => 1, 'section_id' => 1, 'group_id' => 1, 'enrollment_type' => 'Regular', 'start_date' => '2026-01-01', 'end_date' => '2026-06-30']; }

    public function test_regular_and_retake_attempts_keep_separate_batches_and_dates(): void
    {
        $actor = $this->actor(['student.view' => true, 'student.add' => true, 'student.edit' => true]);
        $this->actingAs($actor)->post(route('student-enrollments.store'), $this->enrollment())->assertSessionHas('success');
        $retake = $this->enrollment(['enrollment_type' => 'Retake', 'subject_id' => 2, 'batch_id' => 2, 'section_id' => 2, 'group_id' => 2, 'start_date' => '2026-07-01', 'end_date' => '2026-12-31']);
        $this->post(route('student-enrollments.store'), $retake)->assertSessionHas('success');
        $this->assertDatabaseCount('student_subject_enrollments', 2);
        $this->assertDatabaseHas('students', ['id' => 1, 'batch_id' => 1]);
        $this->assertDatabaseHas('student_subject_enrollments', ['student_id' => 1, 'batch_id' => 2, 'enrollment_type' => 'Retake']);
        $this->get(route('student-enrollments.index'))->assertOk()->assertSee('Retake')->assertSee('Student One');
        $this->assertDatabaseHas('activity_logs', ['user_id' => $actor->id, 'module' => 'Student enrollment', 'action' => 'Add', 'status' => 'Successful']);
    }

    public function test_overlap_is_rejected_even_for_different_subject_section_records_and_dates_are_inclusive(): void
    {
        $actor = $this->actor(['student.add' => true]);
        $this->actingAs($actor)->post(route('student-enrollments.store'), $this->enrollment())->assertSessionHas('success');
        $this->post(route('student-enrollments.store'), $this->enrollment(['enrollment_type' => 'Retake', 'subject_id' => 2, 'batch_id' => 2, 'section_id' => 2, 'group_id' => 2, 'start_date' => '2026-06-30', 'end_date' => '2026-12-31']))->assertSessionHasErrors('subject_id');
        $this->assertDatabaseCount('student_subject_enrollments', 1);
        $this->post(route('student-enrollments.store'), $this->enrollment(['batch_id' => 2, 'section_id' => 2, 'group_id' => 2, 'start_date' => '2027-01-01', 'end_date' => '2027-06-30']))->assertSessionHasErrors('batch_id');
    }

    public function test_bulk_regular_enrollment_uses_student_placement_and_is_atomic(): void
    {
        $actor = $this->actor(['student.add' => true]);
        $data = ['department_id' => 1, 'batch_id' => 1, 'subject_id' => 3, 'start_date' => '2026-01-01', 'end_date' => '2026-06-30'];
        $this->actingAs($actor)->post(route('student-enrollments.bulk.store'), $data)->assertSessionHas('success');
        $this->assertDatabaseCount('student_subject_enrollments', 2);
        $this->assertDatabaseHas('student_subject_enrollments', ['student_id' => 1, 'group_id' => 1]);
        $this->assertDatabaseHas('student_subject_enrollments', ['student_id' => 2, 'group_id' => null]);
        $this->post(route('student-enrollments.bulk.store'), $data)->assertSessionHasErrors('subject_id');
        $this->assertDatabaseCount('student_subject_enrollments', 2);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Student enrollment', 'action' => 'Add', 'status' => 'Successful']);
    }

    public function test_enrollment_routes_require_corresponding_permissions(): void
    {
        $viewer = $this->actor(['student.view' => true]);
        $this->actingAs($viewer)->get(route('student-enrollments.index'))->assertOk();
        $this->get(route('student-enrollments.create'))->assertForbidden();
        $this->post(route('student-enrollments.bulk.store'), [])->assertForbidden();
    }

    public function test_student_course_list_is_scoped_and_retains_student_filter(): void
    {
        $actor = $this->actor(['student.view' => true, 'student.add' => true]);
        $this->actingAs($actor)->post(route('student-enrollments.bulk.store'), ['department_id' => 1, 'batch_id' => 1, 'subject_id' => 3, 'start_date' => '2026-01-01'])->assertSessionHas('success');
        $this->get(route('student-enrollments.index', ['student_id' => 1]))->assertOk()->assertSee('Enrolled Courses')->assertSee('Student One')->assertSee('CSE102')->assertDontSee('Student Two')->assertSee('name="student_id" value="1"', false)->assertSee(route('student-enrollments.create', ['student_id' => 1]));
    }

    public function test_editing_dates_preserves_attempt_and_rejects_overlaps(): void
    {
        $actor = $this->actor(['student.add' => true, 'student.edit' => true]);
        $this->actingAs($actor)->get(route('student-enrollments.create'))->assertOk()->assertSee('Enroll Student in Subject');
        $this->get(route('student-enrollments.bulk.create'))->assertOk();
        $this->post(route('student-enrollments.store'), $this->enrollment())->assertSessionHas('success');
        $this->post(route('student-enrollments.store'), $this->enrollment(['enrollment_type' => 'Retake', 'subject_id' => 2, 'batch_id' => 2, 'section_id' => 2, 'group_id' => 2, 'start_date' => '2026-07-01', 'end_date' => '2026-12-31']))->assertSessionHas('success');
        $this->put(route('student-enrollments.update', 1), ['start_date' => '2026-01-01', 'end_date' => '2026-07-01'])->assertSessionHasErrors('subject_id');
        $this->assertDatabaseHas('student_subject_enrollments', ['id' => 1, 'end_date' => '2026-06-30', 'enrollment_type' => 'Regular']);
        $this->put(route('student-enrollments.update', 1), ['start_date' => '2026-01-01', 'end_date' => '2026-06-15', 'remarks' => 'Corrected'])->assertSessionHas('success');
        $this->assertDatabaseHas('student_subject_enrollments', ['id' => 1, 'end_date' => '2026-06-15', 'remarks' => 'Corrected']);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Student enrollment', 'action' => 'Update', 'record_id' => '1', 'status' => 'Successful']);
    }

    public function test_bulk_enrollment_supports_three_thousand_students(): void
    {
        $people = []; $students = [];
        for ($i = 4; $i <= 3001; $i++) {
            $people[] = ['RosterPersonID' => $i, 'PersonName' => 'Student '.$i, 'Status' => 1];
            $students[] = ['id' => $i, 'student_id' => 'S'.$i, 'roster_person_id' => $i, 'department_id' => 1, 'batch_id' => 1, 'section_id' => 1, 'group_id' => null];
        }
        foreach (array_chunk($people, 100) as $chunk) DB::table('tblRosterPerson')->insert($chunk);
        foreach (array_chunk($students, 100) as $chunk) DB::table('students')->insert($chunk);
        $this->actingAs($this->actor(['student.add' => true]))->post(route('student-enrollments.bulk.store'), ['department_id' => 1, 'batch_id' => 1, 'subject_id' => 3, 'start_date' => '2026-01-01', 'end_date' => '2026-06-30'])->assertSessionHas('success');
        $this->assertDatabaseCount('student_subject_enrollments', 3000);
    }
}
