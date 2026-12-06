<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Carbon\Carbon;

class EmployeeDeletionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-08 00:00:00', 'Asia/Dhaka'));
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->timestamps(); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName'); $t->string('EmployeeCode')->nullable(); $t->string('ZKUserID')->nullable(); $t->string('CampusRole'); $t->unsignedBigInteger('SourceTeacherID')->nullable(); $t->unsignedBigInteger('DepartmentID')->nullable(); $t->unsignedBigInteger('DesignationID')->nullable(); $t->string('WorkMode')->default('Normal'); $t->boolean('Status')->default(1); });
        Schema::create('tblRosterAssignment', function (Blueprint $t) { $t->id('RosterAssignmentID'); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('ProxyPersonID')->nullable(); $t->unsignedBigInteger('MakeupOfRosterAssignmentID')->nullable(); });
        Schema::create('tblTeacherAttendanceCorrection', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('CorrectedByUserID')->nullable(); });
        Schema::create('tblCampusAttendanceApproval', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('ApprovedByUserID')->nullable(); });
        Schema::create('tblAttendanceLog', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('EmployeeID'); });
        Schema::create('iclock_transaction', function (Blueprint $t) { $t->id(); $t->string('emp_code'); });
        Schema::create('tblTeacher', function (Blueprint $t) { $t->id('TeacherID'); });
        Schema::create('tblRoutine', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('TeacherID'); $t->unsignedBigInteger('ProxyTeacherID')->nullable(); });
        Schema::create('access_audit_log', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('actor_id')->nullable(); $t->string('actor_name'); $t->string('action'); $t->string('target_type'); $t->unsignedBigInteger('target_id'); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->timestamp('created_at'); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at'); });
    }

    protected function tearDown(): void { Carbon::setTestNow(); parent::tearDown(); }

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
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertRedirect(route('roster.people.index'))->assertSessionHas('success');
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

    public function test_confirmation_is_required_and_other_persons_proxy_duty_is_preserved(): void
    {
        $actor = $this->actor(['employee.delete' => true]);
        $id = $this->person();
        DB::table('tblAttendanceLog')->insert(['EmployeeID' => 123]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
        DB::table('tblRosterAssignment')->insert(['RosterPersonID' => 999, 'ProxyPersonID' => $id]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 999, 'ProxyPersonID' => null]);
    }

    public function test_linked_accounts_and_attendance_corrections_prevent_deletion(): void
    {
        $actor = $this->actor(['employee.delete' => true]);
        $id = $this->person();
        DB::table('users')->where('id', $actor->id)->update(['RosterPersonID' => $id]);
        $this->actingAs($actor->fresh())->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        DB::table('users')->where('id', $actor->id)->update(['RosterPersonID' => null]);
        DB::table('tblTeacherAttendanceCorrection')->insert(['RosterPersonID' => $id]);
        $this->actingAs($actor->fresh())->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('tblTeacherAttendanceCorrection', ['RosterPersonID' => $id]);
    }

    public function test_approvals_legacy_teachers_and_student_records_are_protected(): void
    {
        $actor = $this->actor(['employee.delete' => true]);
        $id = $this->person();
        DB::table('tblCampusAttendanceApproval')->insert(['RosterPersonID' => $id]);
        DB::table('tblTeacher')->insert(['TeacherID' => 8]);
        DB::table('tblRosterPerson')->where('RosterPersonID', $id)->update(['SourceTeacherID' => 8]);
        DB::table('tblRoutine')->insert([['TeacherID' => 8, 'ProxyTeacherID' => null], ['TeacherID' => 9, 'ProxyTeacherID' => 8]]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('tblCampusAttendanceApproval', ['RosterPersonID' => $id]);
        $this->assertDatabaseMissing('tblTeacher', ['TeacherID' => 8]);
        $this->assertDatabaseMissing('tblRoutine', ['TeacherID' => 8]);
        $this->assertDatabaseHas('tblRoutine', ['TeacherID' => 9, 'ProxyTeacherID' => null]);
        $student = $this->person(['ZKUserID' => '456', 'CampusRole' => 'Student']);
        $this->delete(route('roster.people.destroy', $student), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $student]);
    }

    public function test_temporary_confirmed_deletion_removes_only_that_persons_punches_from_both_tables(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-07 23:59:59', 'Asia/Dhaka'));
        $actor = $this->actor(['employee.delete' => true, 'employee.view' => true]);
        $id = $this->person();
        DB::table('tblAttendanceLog')->insert([['EmployeeID' => 123], ['EmployeeID' => 456]]);
        DB::table('iclock_transaction')->insert([['emp_code' => '123'], ['emp_code' => '000123'], ['emp_code' => '456']]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('tblRosterPerson', ['RosterPersonID' => $id]);
        $this->assertDatabaseMissing('tblAttendanceLog', ['EmployeeID' => 123]);
        $this->assertDatabaseMissing('iclock_transaction', ['emp_code' => '000123']);
        $this->assertDatabaseHas('tblAttendanceLog', ['EmployeeID' => 456]);
        $this->assertDatabaseHas('iclock_transaction', ['emp_code' => '456']);
        $entry = DB::table('activity_logs')->where('module', 'Employee')->where('action', 'Delete')->where('status', 'Successful')->first();
        $after = json_decode($entry->after_data, true);
        $this->assertSame(1, $after['attendance_punches_deleted']);
        $this->assertSame(2, $after['zkt_punches_deleted']);
        $this->assertTrue($after['employee_deleted']);
    }

    public function test_temporary_deletion_requires_confirmation_and_rejects_shared_zkt_ids(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 12:00:00', 'Asia/Dhaka'));
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        DB::table('iclock_transaction')->insert(['emp_code' => '123']);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('iclock_transaction', ['emp_code' => '123']);
        $this->person(['ZKUserID' => '123', 'CampusRole' => 'Student']);
        $this->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
        $this->assertDatabaseHas('iclock_transaction', ['emp_code' => '123']);
    }

    public function test_referenced_zkt_punch_prevents_deletion_without_cascading(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 12:00:00', 'Asia/Dhaka'));
        Schema::create('payroll_punch_references', function (Blueprint $t) { $t->id(); $t->foreignId('transaction_id')->constrained('iclock_transaction')->cascadeOnDelete(); });
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        DB::table('iclock_transaction')->insert(['id' => 7, 'emp_code' => '123']);
        DB::table('tblAttendanceLog')->insert(['EmployeeID' => 123]);
        DB::table('payroll_punch_references')->insert(['transaction_id' => 7]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
        $this->assertDatabaseHas('tblAttendanceLog', ['EmployeeID' => 123]);
        $this->assertDatabaseHas('iclock_transaction', ['id' => 7]);
        $this->assertDatabaseHas('payroll_punch_references', ['transaction_id' => 7]);
    }

    public function test_temporary_deletion_remains_enabled_after_december_eighth_until_manually_reverted(): void
    {
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        DB::table('iclock_transaction')->insert(['emp_code' => '123']);
        DB::table('tblAttendanceLog')->insert(['EmployeeID' => 123]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('tblRosterPerson', ['RosterPersonID' => $id]);
        $this->assertDatabaseMissing('tblAttendanceLog', ['EmployeeID' => 123]);
        $this->assertDatabaseMissing('iclock_transaction', ['emp_code' => '123']);
    }

    public function test_zkt_payroll_reference_without_foreign_key_is_also_protected(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-06 12:00:00', 'Asia/Dhaka'));
        Schema::create('att_payloadeffectpunch', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('trans_id'); });
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        DB::table('iclock_transaction')->insert(['id' => 7, 'emp_code' => '123']);
        DB::table('att_payloadeffectpunch')->insert(['trans_id' => 7]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        $this->assertDatabaseHas('iclock_transaction', ['id' => 7]);
        $this->assertDatabaseHas('att_payloadeffectpunch', ['trans_id' => 7]);
    }

    public function test_employee_login_own_records_and_punches_are_deleted_but_other_records_and_audit_are_preserved(): void
    {
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        $login = User::forceCreate(['name' => 'Employee Login', 'email' => 'employee@example.test', 'password' => 'password', 'role' => 'employee', 'RosterPersonID' => $id]);
        DB::table('tblRosterAssignment')->insert([['RosterPersonID' => $id, 'ProxyPersonID' => null], ['RosterPersonID' => 999, 'ProxyPersonID' => $id], ['RosterPersonID' => 998, 'ProxyPersonID' => null]]);
        DB::table('tblCampusAttendanceApproval')->insert([['RosterPersonID' => $id], ['RosterPersonID' => 999]]);
        DB::table('tblTeacherAttendanceCorrection')->insert([['RosterPersonID' => $id], ['RosterPersonID' => 999]]);
        DB::table('tblAttendanceLog')->insert([['EmployeeID' => 123], ['EmployeeID' => 456]]);
        DB::table('iclock_transaction')->insert([['emp_code' => '123'], ['emp_code' => '456']]);
        DB::table('activity_logs')->insert(['user_id' => $login->id, 'user_name' => 'Employee Login', 'module' => 'Report', 'action' => 'View', 'status' => 'Successful', 'description' => 'Previous activity', 'created_at' => now()]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $login->id]);
        $this->assertDatabaseMissing('tblRosterPerson', ['RosterPersonID' => $id]);
        $this->assertDatabaseMissing('tblRosterAssignment', ['RosterPersonID' => $id]);
        $this->assertDatabaseMissing('tblCampusAttendanceApproval', ['RosterPersonID' => $id]);
        $this->assertDatabaseMissing('tblTeacherAttendanceCorrection', ['RosterPersonID' => $id]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 999, 'ProxyPersonID' => null]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 998]);
        $this->assertDatabaseHas('tblCampusAttendanceApproval', ['RosterPersonID' => 999]);
        $this->assertDatabaseHas('tblTeacherAttendanceCorrection', ['RosterPersonID' => 999]);
        $this->assertDatabaseHas('tblAttendanceLog', ['EmployeeID' => 456]);
        $this->assertDatabaseHas('iclock_transaction', ['emp_code' => '456']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $login->id, 'description' => 'Previous activity']);
        $this->assertDatabaseHas('access_audit_log', ['actor_id' => $actor->id, 'action' => 'user.account.deleted', 'target_id' => $login->id]);
    }

    public function test_shared_corrections_and_proxy_rosters_block_deletion_and_roll_back_own_data(): void
    {
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        $login = User::forceCreate(['name' => 'Employee', 'email' => 'employee@example.test', 'password' => 'password', 'role' => 'employee', 'RosterPersonID' => $id]);
        DB::table('tblAttendanceLog')->insert(['EmployeeID' => 123]);
        DB::table('tblTeacherAttendanceCorrection')->insert(['RosterPersonID' => 999, 'CorrectedByUserID' => $login->id]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHasErrors('remove_account');
        $this->assertDatabaseHas('users', ['id' => $login->id]);
        $this->assertDatabaseHas('tblAttendanceLog', ['EmployeeID' => 123]);
        $this->assertDatabaseHas('tblTeacherAttendanceCorrection', ['RosterPersonID' => 999, 'CorrectedByUserID' => $login->id]);
        DB::table('tblTeacherAttendanceCorrection')->delete();
        DB::table('tblRosterAssignment')->insert(['RosterPersonID' => $id, 'ProxyPersonID' => 999]);
        $this->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => $id, 'ProxyPersonID' => 999]);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
    }

    public function test_unknown_cascading_user_reference_blocks_deletion_to_preserve_shared_records(): void
    {
        Schema::create('shared_user_records', function (Blueprint $t) { $t->id(); $t->foreignId('user_id')->constrained('users')->cascadeOnDelete(); });
        $actor = $this->actor(['employee.delete' => true]); $id = $this->person();
        $login = User::forceCreate(['name' => 'Employee', 'email' => 'employee@example.test', 'password' => 'password', 'role' => 'employee', 'RosterPersonID' => $id]);
        DB::table('shared_user_records')->insert(['user_id' => $login->id]);
        DB::table('tblAttendanceLog')->insert(['EmployeeID' => 123]);
        $this->actingAs($actor)->delete(route('roster.people.destroy', $id), ['confirm_punch_deletion' => 1])->assertSessionHas('error');
        $this->assertDatabaseHas('shared_user_records', ['user_id' => $login->id]);
        $this->assertDatabaseHas('users', ['id' => $login->id]);
        $this->assertDatabaseHas('tblAttendanceLog', ['EmployeeID' => 123]);
        $this->assertDatabaseHas('tblRosterPerson', ['RosterPersonID' => $id]);
    }
}
