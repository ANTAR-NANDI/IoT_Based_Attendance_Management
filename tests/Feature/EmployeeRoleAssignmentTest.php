<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeRoleAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->timestamps(); });
        Schema::create('access_roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->text('permissions'); $t->string('attendance_category')->nullable(); $t->boolean('is_system')->default(false); $t->timestamps(); });
        Schema::create('access_audit_log', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('actor_id')->nullable(); $t->string('actor_name'); $t->string('action'); $t->string('target_type'); $t->unsignedBigInteger('target_id'); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->timestamp('created_at'); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at')->nullable(); });
        Schema::create('tblDepartment', function (Blueprint $t) { $t->id('DepartmentID'); $t->string('DepartmentName'); $t->boolean('Status'); });
        Schema::create('tblDesignation', function (Blueprint $t) { $t->id('DesignationID'); $t->string('DesignationName'); $t->boolean('Status'); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->unsignedBigInteger('access_role_id')->nullable(); $t->unsignedBigInteger('SourceTeacherID')->nullable(); $t->string('PersonName'); $t->string('EmployeeCode')->nullable(); $t->string('ShortName')->nullable(); $t->string('ZKUserID')->nullable(); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('DesignationID'); $t->string('DepartmentName'); $t->string('RoleName'); $t->string('CampusRole'); $t->string('WorkMode'); $t->boolean('RunsRoster'); $t->boolean('Status'); $t->timestamps(); });
        Schema::create('tblRosterAssignment', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('ProxyPersonID')->nullable(); });
        Schema::create('tblCampusAttendanceApproval', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('ApprovedByUserID')->nullable(); });
        Schema::create('tblTeacherAttendanceCorrection', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('CorrectedByUserID')->nullable(); });
        Schema::create('tblAttendanceLog', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('EmployeeID'); });
        Schema::create('tblTeacher', function (Blueprint $t) { $t->id('TeacherID'); });
        DB::table('tblDepartment')->insert(['DepartmentID' => 1, 'DepartmentName' => 'CSE', 'Status' => 1]);
        DB::table('tblDesignation')->insert(['DesignationID' => 1, 'DesignationName' => 'Lecturer', 'Status' => 1]);
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 1, 'PersonName' => 'Teacher', 'DepartmentID' => 1, 'DesignationID' => 1, 'DepartmentName' => 'CSE', 'RoleName' => 'Lecturer', 'CampusRole' => 'Faculty', 'WorkMode' => 'Normal', 'RunsRoster' => 0, 'Status' => 1]);
        DB::table('access_roles')->insert([['id' => 1, 'name' => 'Report Viewer', 'attendance_category' => 'Staff', 'permissions' => json_encode(['report.view'])], ['id' => 2, 'name' => 'Powerful', 'attendance_category' => 'Faculty', 'permissions' => json_encode(['permissions.manage'])]]);
    }

    private function personData(array $extra = []): array
    {
        return $extra + ['PersonName' => 'Teacher', 'DepartmentID' => 1, 'DesignationID' => 1, 'CampusRole' => 'Faculty', 'WorkMode' => 'Normal', 'Status' => 1, 'AccountEmail' => 'teacher@example.test'];
    }

    private function actor(array $permissions): User
    {
        return User::forceCreate(['name' => 'Manager', 'email' => uniqid().'@example.test', 'password' => 'password', 'role' => 'employee', 'permission_overrides' => json_encode($permissions)]);
    }

    private function target(): User
    {
        return User::forceCreate(['name' => 'Teacher', 'email' => 'teacher@example.test', 'password' => 'password', 'role' => 'employee', 'RosterPersonID' => 1, 'permission_overrides' => json_encode(['report.download' => false])]);
    }

    public function test_role_selector_lists_database_roles_and_preserves_overrides_with_audit(): void
    {
        $actor = $this->actor(['employee.edit' => true, 'permissions.manage' => true, 'report.view' => true]);
        $target = $this->target();
        $this->actingAs($actor)->get(route('roster.people.edit', 1))->assertOk()->assertSee('Report Viewer')->assertSee('Powerful');
        $this->put(route('roster.people.update', 1), $this->personData(['AccessRoleID' => 1]))->assertRedirect();
        $this->assertSame(1, (int) $target->fresh()->access_role_id);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => 1, 'access_role_id' => 1, 'CampusRole' => 'Staff']);
        $this->assertSame(['report.download' => false], json_decode($target->fresh()->permission_overrides, true));
        $this->assertDatabaseHas('access_audit_log', ['actor_id' => $actor->id, 'action' => 'user.role.updated', 'target_id' => $target->id]);
    }

    public function test_employee_editor_cannot_assign_a_role_without_permission_management(): void
    {
        $actor = $this->actor(['employee.edit' => true]);
        $target = $this->target();
        $this->actingAs($actor)->get(route('roster.people.edit', 1))->assertOk()->assertSee('disabled');
        $this->put(route('roster.people.update', 1), $this->personData(['AccessRoleID' => 1, 'PersonName' => 'Changed']))->assertForbidden();
        $this->assertNull($target->fresh()->access_role_id);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => 1, 'PersonName' => 'Teacher']);
    }

    public function test_manager_cannot_assign_more_powerful_role(): void
    {
        $actor = $this->actor(['employee.edit' => true, 'permissions.manage' => true]);
        $target = $this->target();
        $this->actingAs($actor)->put(route('roster.people.update', 1), $this->personData(['AccessRoleID' => 1]))->assertSessionHasErrors('AccessRoleID');
        $this->assertNull($target->fresh()->access_role_id);
    }

    public function test_new_portal_account_cannot_receive_a_role_without_permission_management(): void
    {
        $actor = $this->actor(['employee.add' => true]);
        $data = $this->personData(['PersonName' => 'New person', 'AccountEmail' => 'new@example.test', 'AccessRoleID' => 1, 'AccountPassword' => 'password123', 'AccountPassword_confirmation' => 'password123']);
        $this->actingAs($actor)->post(route('roster.people.store'), $data)->assertForbidden();
        $this->assertDatabaseMissing('tblRosterPerson', ['PersonName' => 'New person']);
        $this->assertDatabaseMissing('users', ['email' => 'new@example.test']);
    }

    public function test_role_category_can_be_configured_and_updates_assigned_people(): void
    {
        $actor = $this->actor(['permissions.manage' => true, 'report.view' => true]);
        DB::table('tblRosterPerson')->where('RosterPersonID', 1)->update(['access_role_id' => 1, 'CampusRole' => 'Staff']);
        $this->actingAs($actor)->put(route('permissions.roles.update', 1), ['name' => 'Report Viewer', 'permissions' => ['report.view'], 'attendance_category' => 'Faculty'])->assertRedirect();
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => 1, 'CampusRole' => 'Faculty']);
    }

    public function test_email_and_inactive_status_are_saved_and_reloaded_on_edit(): void
    {
        $actor = $this->actor(['employee.edit' => true]);
        $target = $this->target();
        $this->actingAs($actor)->put(route('roster.people.update', 1), $this->personData(['AccountEmail' => 'updated@example.test', 'Status' => 0]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('updated@example.test', $target->fresh()->email);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => 1, 'Status' => 0]);
        $this->get(route('roster.people.edit', 1))->assertOk()->assertSee('value="updated@example.test"', false)->assertSee('<option value="0" selected', false);
    }

    public function test_clearing_email_requires_explicit_login_removal_and_does_not_pretend_to_save(): void
    {
        $actor = $this->actor(['employee.edit' => true, 'permissions.manage' => true]);
        $target = $this->target();
        $this->actingAs($actor)->put(route('roster.people.update', 1), $this->personData(['AccountEmail' => '', 'Status' => 0]))->assertSessionHasErrors('AccountEmail');
        $this->assertSame('teacher@example.test', $target->fresh()->email);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => 1, 'Status' => 1]);
    }

    public function test_authorized_manager_can_remove_login_then_delete_unlinked_employee(): void
    {
        $actor = $this->actor(['employee.edit' => true, 'employee.view' => true, 'employee.delete' => true, 'permissions.manage' => true]);
        $target = $this->target();
        $this->actingAs($actor)->put(route('roster.people.update', 1), $this->personData(['AccountEmail' => '', 'Status' => 0, 'remove_account' => 1]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => 1, 'Status' => 0]);
        $this->assertDatabaseHas('access_audit_log', ['actor_id' => $actor->id, 'action' => 'user.account.deleted', 'target_id' => $target->id]);
        $this->get(route('roster.people.edit', 1))->assertOk()->assertDontSee('teacher@example.test')->assertSee('<option value="0" selected', false);
        $this->delete(route('roster.people.destroy', 1), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('tblRosterPerson', ['RosterPersonID' => 1]);
    }

    public function test_login_removal_requires_permission_and_preserves_approval_authorship(): void
    {
        $actor = $this->actor(['employee.edit' => true]);
        $target = $this->target();
        $this->actingAs($actor)->put(route('roster.people.update', 1), $this->personData(['remove_account' => 1]))->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        DB::table('tblCampusAttendanceApproval')->insert(['RosterPersonID' => 1, 'ApprovedByUserID' => $target->id]);
        $manager = $this->actor(['employee.edit' => true, 'permissions.manage' => true]);
        $this->actingAs($manager)->put(route('roster.people.update', 1), $this->personData(['remove_account' => 1]))->assertSessionHasErrors('remove_account');
        $this->assertDatabaseHas('users', ['id' => $target->id]);
    }
}
