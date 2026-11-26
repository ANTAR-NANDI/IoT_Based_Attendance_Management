<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->rememberToken(); $t->timestamps(); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at'); });
        Schema::create('tblHolidaySetup', function (Blueprint $t) { $t->id(); $t->string('HolidayName'); $t->date('holidaydate'); $t->string('type'); });
        Schema::create('tblTeacherAttendanceCorrection', function (Blueprint $t) { $t->bigIncrements('TeacherAttendanceCorrectionID'); $t->unsignedBigInteger('RosterPersonID'); $t->date('AttendanceDate'); $t->time('OriginalFirstIn')->nullable(); $t->time('OriginalLastOut')->nullable(); $t->time('CorrectedFirstIn')->nullable(); $t->time('CorrectedLastOut')->nullable(); $t->unsignedBigInteger('CorrectedByUserID'); });
        Route::middleware(['web', 'auth', 'activity', 'route.permission'])->put('/audit-test/{holiday}', function ($holiday) { DB::table('tblHolidaySetup')->where('id', $holiday)->update(['HolidayName' => 'New name']); return response('ok'); })->name('holidays.update');
        Route::middleware(['web', 'auth', 'activity', 'route.permission'])->delete('/audit-test/{holiday}', fn () => response('ok'))->name('holidays.destroy');
        Route::middleware(['web', 'auth', 'activity', 'route.permission'])->post('/audit-correction/{personId}', function (\Illuminate\Http\Request $request, $personId) { $id = DB::table('tblTeacherAttendanceCorrection')->insertGetId(['RosterPersonID' => $personId, 'AttendanceDate' => $request->AttendanceDate, 'CorrectedFirstIn' => '09:05', 'CorrectedByUserID' => $request->user()->id]); $request->attributes->set('activity_record_id', $id); return response('ok'); })->name('reports.teacher-daily-attendance.corrections.store');
    }

    private function employee(array $overrides = []): User
    {
        return User::forceCreate(['name' => 'Audit Person', 'email' => 'audit@example.test', 'password' => 'correct-password', 'role' => 'employee', 'permission_overrides' => json_encode($overrides)]);
    }

    public function test_changes_are_recorded_with_safe_before_and_after_values_and_denials(): void
    {
        $user = $this->employee(['holiday.edit' => true]);
        $id = DB::table('tblHolidaySetup')->insertGetId(['HolidayName' => 'Old name', 'holidaydate' => '2026-11-26', 'type' => 'national']);
        $this->actingAs($user)->put('/audit-test/'.$id, ['password' => 'secret-value'])->assertOk();
        $this->actingAs($user)->delete('/audit-test/'.$id)->assertForbidden();
        $record = DB::table('activity_logs')->where('action', 'Update')->first();
        $this->assertSame('Old name', json_decode($record->before_data, true)['HolidayName']);
        $this->assertSame('New name', json_decode($record->after_data, true)['HolidayName']);
        $this->assertSame((string) $id, $record->record_id);
        $this->assertStringNotContainsString('secret-value', json_encode($record));
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Delete', 'status' => 'Failed']);
    }

    public function test_successful_and_failed_login_and_logout_are_logged_without_passwords(): void
    {
        $user = $this->employee();
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])->assertRedirect();
        $this->post('/login', ['email' => $user->email, 'password' => 'correct-password'])->assertRedirect();
        $this->post('/logout')->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Login', 'status' => 'Failed']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Login', 'status' => 'Successful']);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'Logout', 'status' => 'Successful']);
        $this->assertStringNotContainsString('password', json_encode(DB::table('activity_logs')->get()->toArray()));
    }

    public function test_attendance_correction_records_the_actual_correction_id(): void
    {
        $user = $this->employee(['attendance.edit' => true]);
        $this->actingAs($user)->post('/audit-correction/42', ['AttendanceDate' => '2026-11-26'])->assertOk();
        $entry = DB::table('activity_logs')->where('module', 'Attendance')->first();
        $this->assertSame('1', $entry->record_id);
        $this->assertSame(42, (int) json_decode($entry->after_data, true)['RosterPersonID']);
        $this->assertSame('09:05', json_decode($entry->after_data, true)['CorrectedFirstIn']);
    }

    public function test_log_access_is_denied_without_permission(): void
    {
        $user = $this->employee();
        $this->actingAs($user)->get('/dashboard/activity-log')->assertForbidden();
        $this->actingAs($user)->get('/dashboard/activity-log/export')->assertForbidden();
    }

    public function test_logging_failure_does_not_block_the_operation(): void
    {
        $user = $this->employee(['holiday.edit' => true]);
        $id = DB::table('tblHolidaySetup')->insertGetId(['HolidayName' => 'Old', 'holidaydate' => '2026-11-26', 'type' => 'national']);
        Schema::drop('activity_logs');
        $this->actingAs($user)->put('/audit-test/'.$id)->assertOk();
        $this->assertDatabaseHas('tblHolidaySetup', ['id' => $id, 'HolidayName' => 'New name']);
    }

    public function test_authorized_user_can_filter_and_export_logs_safely(): void
    {
        $user = $this->employee(['audit.view' => true, 'audit.export' => true]);
        DB::table('activity_logs')->insert([
            ['user_id' => $user->id, 'user_name' => '=Formula', 'module' => 'Holiday', 'action' => 'Update', 'status' => 'Successful', 'description' => 'Changed', 'created_at' => '2026-11-26 10:00:00'],
            ['user_id' => 99, 'user_name' => 'Other', 'module' => 'Routine', 'action' => 'Update', 'status' => 'Successful', 'description' => 'Other', 'created_at' => '2026-11-26 10:00:00'],
        ]);
        $this->actingAs($user)->get('/dashboard/activity-log?user='.$user->id.'&module=Holiday&date=2026-11-26')->assertOk()->assertSee('=Formula')->assertDontSee('Other');
        $csv = $this->actingAs($user)->get('/dashboard/activity-log/export?module=Holiday')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=Formula", $csv);
    }

    public function test_migration_imports_permission_history_and_grants_system_admin_log_access(): void
    {
        Schema::drop('activity_logs');
        Schema::create('access_roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->text('permissions'); $t->boolean('is_system'); $t->timestamps(); });
        Schema::create('access_audit_log', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('actor_id')->nullable(); $t->string('actor_name'); $t->string('action'); $t->string('target_type'); $t->unsignedBigInteger('target_id'); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->timestamp('created_at'); });
        DB::table('access_roles')->insert(['name' => 'Renamed admin', 'permissions' => json_encode(['report.view']), 'is_system' => true]);
        DB::table('access_audit_log')->insert(['actor_id' => 7, 'actor_name' => 'Admin', 'action' => 'role.updated', 'target_type' => 'role', 'target_id' => 3, 'created_at' => '2026-11-26 10:00:00']);
        $migration = require database_path('migrations/2026_11_26_000004_create_activity_logs.php');
        $migration->up();
        $this->assertDatabaseHas('activity_logs', ['user_id' => 7, 'module' => 'Permissions', 'record_id' => '3']);
        $this->assertContains('audit.view', json_decode(DB::table('access_roles')->value('permissions'), true));
        $this->assertContains('audit.export', json_decode(DB::table('access_roles')->value('permissions'), true));
    }
}
