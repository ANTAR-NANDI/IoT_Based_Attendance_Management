<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\StudentImportTemplate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class StudentManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->timestamps(); });
        Schema::create('tblDepartment', function (Blueprint $t) { $t->id('DepartmentID'); $t->string('DepartmentName'); $t->boolean('Status'); });
        Schema::create('tblBatch', function (Blueprint $t) { $t->id('BatchID'); $t->string('BatchName'); $t->unsignedBigInteger('DepartmentID'); $t->boolean('Status'); });
        Schema::create('tblAcademicSection', function (Blueprint $t) { $t->id('AcademicSectionID'); $t->string('AcademicSectionName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblSubjectGroup', function (Blueprint $t) { $t->id('SubjectGroupID'); $t->string('SubjectGroupName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName'); $t->string('ZKUserID')->nullable()->unique(); $t->string('CampusRole'); $t->unsignedBigInteger('DepartmentID')->nullable(); $t->string('DepartmentName')->nullable(); $t->string('RoleName'); $t->boolean('RunsRoster')->default(false); $t->string('WorkMode')->default('Normal'); $t->boolean('Status'); $t->timestamps(); });
        Schema::create('tblAttendanceLog', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('EmployeeID'); $t->dateTime('PunchTime'); });
        Schema::create('students', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('roster_person_id')->unique(); $t->string('student_id')->unique(); $t->unsignedBigInteger('department_id'); $t->unsignedBigInteger('batch_id'); $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('group_id')->nullable(); $t->string('email')->nullable(); $t->timestamps(); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at')->nullable(); });
        DB::table('tblDepartment')->insert([['DepartmentID' => 1, 'DepartmentName' => 'CSE', 'Status' => 1], ['DepartmentID' => 2, 'DepartmentName' => 'EEE', 'Status' => 1]]);
        DB::table('tblBatch')->insert([['BatchID' => 1, 'DepartmentID' => 1, 'BatchName' => 'B1', 'Status' => 1], ['BatchID' => 2, 'DepartmentID' => 2, 'BatchName' => 'B2', 'Status' => 1]]);
        DB::table('tblAcademicSection')->insert(['AcademicSectionID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'AcademicSectionName' => 'A', 'Status' => 1]);
        DB::table('tblSubjectGroup')->insert(['SubjectGroupID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'SubjectGroupName' => 'G1', 'Status' => 1]);
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 10, 'PersonName' => 'Teacher', 'ZKUserID' => '00123', 'CampusRole' => 'Faculty', 'RoleName' => 'Teacher', 'Status' => 1]);
    }
    private function actor(array $permissions): User { return User::forceCreate(['name' => 'Admin', 'email' => uniqid().'@test.local', 'password' => 'password', 'role' => 'employee', 'permission_overrides' => json_encode($permissions)]); }
    private function data(array $overrides = []): array { return $overrides + ['student_id' => 'S001', 'name' => 'Student One', 'zkt_user_id' => '999', 'department_id' => 1, 'batch_id' => 1, 'section_id' => 1, 'group_id' => 1, 'email' => 'student@example.test', 'status' => 1]; }

    public function test_add_and_edit_student_preserves_a_distinct_zkt_identity(): void
    {
        $actor = $this->actor(['student.add' => true, 'student.view' => true, 'student.edit' => true]);
        $this->actingAs($actor)->post(route('students.store'), $this->data())->assertRedirect(route('students.index'));
        $student = DB::table('students')->first();
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $student->roster_person_id, 'CampusRole' => 'Student', 'ZKUserID' => '999']);
        $this->get(route('students.index'))->assertOk()->assertSee('Student One');
        $this->put(route('students.update', $student->id), $this->data(['name' => 'Student Updated', 'status' => 0]))->assertRedirect();
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $student->roster_person_id, 'PersonName' => 'Student Updated', 'Status' => 0]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $actor->id, 'module' => 'Student', 'status' => 'Successful']);
    }

    public function test_rejects_biometric_collisions_and_wrong_batch_scope(): void
    {
        $actor = $this->actor(['student.add' => true]);
        $this->actingAs($actor)->post(route('students.store'), $this->data(['zkt_user_id' => '123']))->assertSessionHasErrors('zkt_user_id');
        $this->post(route('students.store'), $this->data(['batch_id' => 2]))->assertSessionHasErrors('batch_id');
        $this->assertDatabaseCount('students', 0);
    }

    public function test_student_identity_is_matched_separately_and_cannot_be_changed_after_punches(): void
    {
        $actor = $this->actor(['student.add' => true, 'student.edit' => true]);
        $this->actingAs($actor)->post(route('students.store'), $this->data())->assertSessionHasNoErrors();
        $student = DB::table('students')->first();
        DB::table('tblAttendanceLog')->insert([['EmployeeID' => 999, 'PunchTime' => '2026-12-05 08:00:00'], ['EmployeeID' => 123, 'PunchTime' => '2026-12-05 09:00:00']]);
        $people = DB::table('tblRosterPerson')->get(['RosterPersonID', 'ZKUserID', 'CampusRole']);
        $unique = \App\Support\DailyPunches::uniquePeople($people);
        $this->assertSame('Student', $unique->get('999')->CampusRole);
        $this->assertSame('Faculty', $unique->get('123')->CampusRole);
        $this->assertNotNull(\App\Support\DailyPunches::lastOnDate($people, '2026-12-05')->get('999'));
        $this->put(route('students.update', $student->id), $this->data(['zkt_user_id' => '1000']))->assertSessionHasErrors('zkt_user_id');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $student->roster_person_id, 'ZKUserID' => '999']);
    }

    public function test_csv_import_is_atomic_and_enforces_student_permissions(): void
    {
        $actor = $this->actor(['student.upload' => true]);
        $header = implode(',', StudentImportTemplate::HEADERS)."\n";
        $bad = $header."S1,A,1000,1,1,1,1,,Active\nS2,B,00123,1,1,,, ,Active\n";
        $this->actingAs($actor)->post(route('students.import.store'), ['student_file' => UploadedFile::fake()->createWithContent('students.csv', $bad)])->assertSessionHasErrors('student_file');
        $this->assertDatabaseCount('students', 0);
        $good = $header."S1,A,1000,1,1,1,1,,Active\nS2,B,1001,1,1,,,,Inactive\n";
        $this->post(route('students.import.store'), ['student_file' => UploadedFile::fake()->createWithContent('students.csv', $good)])->assertSessionHas('success');
        $this->assertDatabaseCount('students', 2);
        $this->assertDatabaseHas('tblRosterPerson', ['ZKUserID' => '1001', 'CampusRole' => 'Student', 'Status' => 0]);
        $this->assertDatabaseHas('activity_logs', ['module' => 'Student', 'action' => 'Upload', 'status' => 'Successful']);
        $this->get(route('students.index'))->assertForbidden();
        $this->post(route('students.store'), $this->data())->assertForbidden();
    }

    public function test_template_has_reference_dropdowns_and_xlsx_imports(): void
    {
        $actor = $this->actor(['student.upload' => true]);
        $options = ['departments' => DB::table('tblDepartment')->get(), 'batches' => DB::table('tblBatch')->get(), 'sections' => DB::table('tblAcademicSection')->get(), 'groups' => DB::table('tblSubjectGroup')->get()];
        $path = tempnam(sys_get_temp_dir(), 'student-test-');
        try {
            app(StudentImportTemplate::class)->write($path, $options);
            $zip = new ZipArchive(); $this->assertTrue($zip->open($path) === true);
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('StudentDepartments', $sheet);
            $row = '<row r="2"><c r="A2" t="inlineStr"><is><t>S001</t></is></c><c r="B2" t="inlineStr"><is><t>Student One</t></is></c><c r="C2" t="inlineStr"><is><t>999</t></is></c><c r="D2" t="inlineStr"><is><t>1 | CSE</t></is></c><c r="E2" t="inlineStr"><is><t>1 | B1 (DepartmentID: 1)</t></is></c></row>';
            $zip->addFromString('xl/worksheets/sheet1.xml', str_replace('</sheetData>', $row.'</sheetData>', $sheet)); $zip->close();
            $this->actingAs($actor)->post(route('students.import.store'), ['student_file' => UploadedFile::fake()->createWithContent('students.xlsx', file_get_contents($path))])->assertSessionHas('success');
            $this->assertDatabaseHas('students', ['student_id' => 'S001', 'department_id' => 1, 'batch_id' => 1]);
        } finally { if ($path && is_file($path)) unlink($path); }
    }

    public function test_import_accepts_three_thousand_students(): void
    {
        $actor = $this->actor(['student.upload' => true]);
        $csv = implode(',', StudentImportTemplate::HEADERS)."\n";
        for ($i = 1; $i <= 3000; $i++) $csv .= 'S'.$i.',Student '.$i.','.($i + 10000).",1,1,,,,Active\n";
        $this->actingAs($actor)->post(route('students.import.store'), ['student_file' => UploadedFile::fake()->createWithContent('students.csv', $csv)])->assertSessionHas('success');
        $this->assertDatabaseCount('students', 3000);
        $this->assertSame(3000, DB::table('tblRosterPerson')->where('CampusRole', 'Student')->count());
    }
}
