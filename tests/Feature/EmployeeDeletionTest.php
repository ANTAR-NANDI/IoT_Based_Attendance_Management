<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->timestamps(); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName'); $t->string('EmployeeCode')->nullable(); $t->string('ZKUserID')->nullable(); $t->string('CampusRole'); $t->unsignedBigInteger('SourceTeacherID')->nullable(); $t->unsignedBigInteger('DepartmentID')->nullable(); $t->unsignedBigInteger('DesignationID')->nullable(); $t->string('WorkMode')->default('Normal'); $t->boolean('Status')->default(1); });
        Schema::create('tblRosterAssignment', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('ProxyPersonID')->nullable(); });
        Schema::create('tblTeacherAttendanceCorrection', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); });
        Schema::create('tblCampusAttendanceApproval', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); });
        Schema::create('tblAttendanceLog', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('EmployeeID'); });
        Schema::create('tblTeacher', function (Blueprint $t) { $t->id('TeacherID'); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at'); });
    }

    private function actor(array $permissions): User
    {
        return User::forceCreate(['name' => 'HR', 'email' => 'hr@example.test', 'password' => 'password', 'role' => 'employee', 'permission_overrides' => json_encode($permissions)]);
    }

    private function person(array $overrides = []): int
    {
        return DB::table('tblRosterPerson')->insertGetId($overrides + ['PersonName' => 'Employee', 'CampusRole' => 'Staff', 'ZKUserID' => '00123']);
    }

    public function test_authorized_user_can_permanently_delete_an_unlinked_employee_and_audit_is_recorded(): void
    {
        $actor = $this->actor(['employee.delete' => true, 'employee.view' => true]);
        $id = $this->person();
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertRedirect(route('roster.people.index'))->assertSessionHas('success');
        $this->assertDatabaseMissing('tblRosterPerson', ['RosterPersonID' => $id]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $actor->id, 'module' => 'Employee', 'action' => 'Delete', 'status' => 'Successful', 'record_id' => (string) $id]);
    }

    public function test_permission_is_required_for_direct_delete_requests(): void
    {
        $actor = $this->actor(['employee.view' => true]);
        $id = $this->person();
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertForbidden();
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
    }

    public function test_attendance_or_proxy_duties_prevent_deletion(): void
    {
        $actor = $this->actor(['employee.delete' => true]);
        $id = $this->person();
        DB::table('tblAttendanceLog')->insert(['EmployeeID' => 123]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
        DB::table('tblAttendanceLog')->delete();
        DB::table('tblRosterAssignment')->insert(['RosterPersonID' => 999, 'ProxyPersonID' => $id]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
    }

    public function test_linked_accounts_and_attendance_corrections_prevent_deletion(): void
    {
        $actor = $this->actor(['employee.delete' => true]);
        $id = $this->person();
        DB::table('users')->where('id', $actor->id)->update(['RosterPersonID' => $id]);
        $this->actingAs($actor->fresh())->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        DB::table('users')->where('id', $actor->id)->update(['RosterPersonID' => null]);
        DB::table('tblTeacherAttendanceCorrection')->insert(['RosterPersonID' => $id]);
        $this->actingAs($actor->fresh())->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
    }

    public function test_approvals_legacy_teachers_and_student_records_are_protected(): void
    {
        $actor = $this->actor(['employee.delete' => true]);
        $id = $this->person();
        DB::table('tblCampusAttendanceApproval')->insert(['RosterPersonID' => $id]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        DB::table('tblCampusAttendanceApproval')->delete();
        DB::table('tblTeacher')->insert(['TeacherID' => 8]);
        DB::table('tblRosterPerson')->where('RosterPersonID', $id)->update(['SourceTeacherID' => 8]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        DB::table('tblRosterPerson')->where('RosterPersonID', $id)->update(['SourceTeacherID' => null, 'CampusRole' => 'Student']);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
    }
}
