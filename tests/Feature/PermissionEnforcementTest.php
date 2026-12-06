<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PermissionCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PermissionEnforcementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('email'); $table->string('password'); $table->string('role'); $table->unsignedBigInteger('RosterPersonID')->nullable(); $table->unsignedBigInteger('access_role_id')->nullable(); $table->text('permission_overrides')->nullable(); $table->timestamps();
        });
        Schema::create('access_roles', function (Blueprint $table) { $table->id(); $table->string('name'); $table->text('permissions'); $table->boolean('is_system')->default(false); $table->timestamps(); });
        Schema::create('access_audit_log', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('actor_id')->nullable(); $table->string('actor_name'); $table->string('action'); $table->string('target_type'); $table->unsignedBigInteger('target_id'); $table->text('before_data')->nullable(); $table->text('after_data')->nullable(); $table->timestamp('created_at')->nullable(); });
        Schema::create('activity_logs', function (Blueprint $table) { $table->id(); $table->unsignedBigInteger('user_id')->nullable(); $table->string('user_name')->nullable(); $table->string('module'); $table->string('action'); $table->string('status'); $table->string('description'); $table->string('record_id')->nullable(); $table->text('before_data')->nullable(); $table->text('after_data')->nullable(); $table->string('ip_address')->nullable(); $table->timestamp('created_at')->nullable(); });
        Route::middleware(['web', 'auth', 'route.permission'])->get('/permission-test-report', fn () => 'allowed')->name('reports.teacher-monthly');
        Route::middleware(['web', 'auth', 'route.permission'])->post('/permission-test-unknown', fn () => 'allowed')->name('unknown.permission-test');
    }

    private function user(array $attributes = []): User
    {
        return User::forceCreate($attributes + ['name' => 'Test', 'email' => uniqid().'@test.local', 'password' => bcrypt('password'), 'role' => 'employee']);
    }

    public function test_role_grants_and_individual_denies_are_enforced_on_direct_requests(): void
    {
        $roleId = DB::table('access_roles')->insertGetId(['name' => 'Viewer', 'permissions' => json_encode(['report.view'])]);
        $user = $this->user(['access_role_id' => $roleId]);
        $this->actingAs($user)->get('/permission-test-report')->assertOk();
        $this->actingAs($user)->get('/dashboard/roster/assignments')->assertForbidden();
        $this->actingAs($user)->delete('/dashboard/holidays/1')->assertForbidden();
        $this->actingAs($user)->post('/dashboard/makeup-classes')->assertForbidden();
        DB::table('users')->where('id', $user->id)->update(['permission_overrides' => json_encode(['report.view' => false])]);
        $this->actingAs($user->fresh())->get('/permission-test-report')->assertForbidden();
        $this->actingAs($user->fresh())->post('/permission-test-unknown')->assertForbidden();
    }

    public function test_individual_allow_and_unknown_permissions_follow_secure_defaults(): void
    {
        $user = $this->user(['permission_overrides' => json_encode(['report.view' => true])]);
        $this->actingAs($user)->get('/permission-test-report')->assertOk();
        $this->assertFalse($user->hasPermission('not-a-permission'));
        $this->actingAs($this->user())->get('/permission-test-report')->assertForbidden();
    }

    public function test_sidebar_only_lists_sections_the_user_can_open(): void
    {
        $user = $this->user(['permission_overrides' => json_encode(['report.view' => true])]);
        $this->actingAs($user);
        $html = view('partials.sidebar')->render();
        $this->assertStringContainsString('Faculty-wise Attendance', $html);
        $this->assertStringNotContainsString('Holiday Management', $html);
        $this->assertStringNotContainsString('Roles &amp; Permissions', $html);
        $this->assertStringContainsString('<details class="sidebar-module"', $html);
        $this->assertStringNotContainsString('Student Management', $html);
    }

    public function test_sidebar_opens_section_for_current_report(): void
    {
        $user = $this->user(['permission_overrides' => json_encode(['report.view' => true])]);
        $this->actingAs($user);
        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('reports.teacher-monthly'));
        $html = view('partials.sidebar')->render();
        $this->assertMatchesRegularExpression('/<details class="sidebar-module"\s+open\s*>\s*<summary[^>]*>.*?Reports/s', $html);
    }

    public function test_sidebar_highlights_only_the_current_enrollment_page(): void
    {
        $user = $this->user(['permission_overrides' => json_encode(['student.view' => true, 'student.add' => true])]);
        $this->actingAs($user);
        request()->setRouteResolver(fn () => Route::getRoutes()->getByName('student-enrollments.create'));
        $html = view('partials.sidebar')->render();
        $this->assertSame(1, substr_count($html, 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/<a[^>]+aria-current="page"[^>]*>.*?Enroll Student<\/span>/s', $html);
    }

    public function test_report_settings_are_restricted_and_branding_is_rendered_in_pdf(): void
    {
        (require database_path('migrations/2026_12_03_000000_create_report_settings_table.php'))->up();
        $viewer = $this->user(['permission_overrides' => json_encode(['report.view' => true])]);
        $this->actingAs($viewer)->get(route('report-settings.edit'))->assertForbidden();
        $this->actingAs($viewer)->put(route('report-settings.update'), ['organization_name' => 'Unauthorized'])->assertForbidden();

        $admin = $this->user(['permission_overrides' => json_encode(['settings.manage' => true])]);
        $logo = \Illuminate\Http\UploadedFile::fake()->createWithContent('logo.jpg', file_get_contents(public_path('images/baiust-logo.jpeg')));
        $this->actingAs($admin)->put(route('report-settings.update'), ['organization_name' => 'Test University', 'address' => "Campus Road\nDhaka", 'footer_text' => 'Prepared by HR', 'logo' => $logo])->assertRedirect(route('report-settings.edit'));
        $this->assertDatabaseHas('report_settings', ['id' => 1, 'organization_name' => 'Test University', 'logo_mime' => 'image/jpeg']);
        $html = view('roster.reports.pdf', ['rows' => collect(), 'summary' => collect(), 'fromDate' => '2026-12-01', 'toDate' => '2026-12-03', 'selectedPeople' => collect()])->render();
        $this->assertStringContainsString('Test University', $html);
        $this->assertStringContainsString('Campus Road', $html);
        $this->assertStringContainsString('Prepared by HR', $html);
        $this->assertStringContainsString('data:image/jpeg;base64,', $html);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('roster.reports.pdf', ['rows' => collect(), 'summary' => collect(), 'fromDate' => '2026-12-01', 'toDate' => '2026-12-03', 'selectedPeople' => collect()])->output();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'Update', 'status' => 'Successful']);

        $this->actingAs($admin)->put(route('report-settings.update'), ['organization_name' => 'Updated University', 'remove_logo' => 1])->assertRedirect();
        $this->assertDatabaseHas('report_settings', ['id' => 1, 'organization_name' => 'Updated University', 'logo_base64' => null]);
    }

    public function test_permission_manager_cannot_grant_a_permission_they_do_not_possess(): void
    {
        $manager = $this->user(['permission_overrides' => json_encode(['permissions.manage' => true])]);
        $target = $this->user();
        $this->actingAs($manager)->put(route('permissions.users.update', $target->id), ['overrides' => ['settings.manage' => 'allow']])->assertSessionHasErrors('access_role_id');
        $this->assertNull($target->fresh()->permission_overrides);
        $this->actingAs($manager)->put(route('permissions.users.update', $manager->id), [])->assertForbidden();
        $super = $this->user(['role' => 'superadmin']);
        $this->actingAs($manager)->put(route('permissions.users.update', $super->id), [])->assertForbidden();
    }

    public function test_managers_cannot_edit_their_own_role_or_assign_a_more_powerful_role(): void
    {
        $managerRole = DB::table('access_roles')->insertGetId(['name' => 'Manager', 'permissions' => json_encode(['permissions.manage'])]);
        $powerRole = DB::table('access_roles')->insertGetId(['name' => 'Power', 'permissions' => json_encode(['settings.manage'])]);
        $manager = $this->user(['access_role_id' => $managerRole]);
        $target = $this->user();
        $this->actingAs($manager)->put(route('permissions.roles.update', $managerRole), ['name' => 'Manager', 'permissions' => ['permissions.manage']])->assertForbidden();
        $this->actingAs($manager)->put(route('permissions.users.update', $target->id), ['access_role_id' => $powerRole])->assertSessionHasErrors('access_role_id');
        $this->assertNull($target->fresh()->access_role_id);
    }

    public function test_super_admin_and_user_changes_are_audited(): void
    {
        $admin = $this->user(['role' => 'superadmin']);
        $target = $this->user();
        $this->assertTrue($admin->hasPermission('permissions.manage'));
        $this->actingAs($admin)->put(route('permissions.users.update', $target->id), ['overrides' => ['report.view' => 'allow']])->assertRedirect(route('permissions.index'));
        $this->assertTrue($target->fresh()->hasPermission('report.view'));
        $this->assertDatabaseHas('access_audit_log', ['actor_id' => $admin->id, 'target_id' => $target->id, 'action' => 'user.permissions.updated']);
        $this->assertNull(PermissionCatalog::forRoute('unmapped.route'));
        $this->assertNull(PermissionCatalog::forRoute('reports.future-report.delete'));
        $this->assertNull(PermissionCatalog::forRoute('reports.future-report.pdf'));
    }

    public function test_role_creation_and_permission_updates_are_audited(): void
    {
        $admin = $this->user(['role' => 'superadmin']);
        $this->actingAs($admin)->post(route('permissions.roles.store'), ['name' => 'Report Viewer', 'permissions' => ['report.view']])->assertRedirect(route('permissions.index'));
        $role = DB::table('access_roles')->where('name', 'Report Viewer')->first();
        $this->assertDatabaseHas('access_audit_log', ['actor_id' => $admin->id, 'target_id' => $role->id, 'action' => 'role.created']);
        $this->actingAs($admin)->put(route('permissions.roles.update', $role->id), ['name' => 'Report Viewer', 'permissions' => ['report.view', 'report.export']])->assertRedirect(route('permissions.index'));
        $this->assertDatabaseHas('access_audit_log', ['actor_id' => $admin->id, 'target_id' => $role->id, 'action' => 'role.updated']);
        $this->assertContains('report.export', json_decode(DB::table('access_roles')->where('id', $role->id)->value('permissions'), true));
    }

    public function test_permission_change_survives_legacy_audit_table_failure(): void
    {
        $admin = $this->user(['role' => 'superadmin']);
        $target = $this->user();
        Schema::drop('access_audit_log');
        $this->actingAs($admin)->put(route('permissions.users.update', $target->id), ['overrides' => ['report.view' => 'allow']])->assertRedirect(route('permissions.index'));
        $this->assertTrue($target->fresh()->hasPermission('report.view'));
        $this->assertDatabaseHas('activity_logs', ['user_id' => $admin->id, 'action' => 'Permission Change', 'status' => 'Successful']);
    }

    public function test_every_protected_route_has_an_explicit_permission(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (in_array('route.permission', $route->gatherMiddleware(), true) && $route->getName() !== 'unknown.permission-test') {
                $this->assertNotNull(PermissionCatalog::forRoute($route->getName() ?? ''), 'Missing permission mapping: '.($route->getName() ?? $route->uri()));
            }
        }
    }

    public function test_migration_preserves_legacy_admin_access_and_leaves_employees_restricted(): void
    {
        Schema::drop('activity_logs');
        Schema::drop('access_audit_log');
        Schema::drop('access_roles');
        Schema::drop('users');
        Schema::create('users', function (Blueprint $table) { $table->id(); $table->string('role'); });
        DB::table('users')->insert([['role' => 'admin'], ['role' => 'employee'], ['role' => 'superadmin']]);
        $migration = require database_path('migrations/2026_11_26_000003_create_permission_management.php');
        $migration->up();
        $this->assertNotNull(DB::table('users')->where('role', 'admin')->value('access_role_id'));
        $this->assertNull(DB::table('users')->where('role', 'employee')->value('access_role_id'));
        $this->assertContains('permissions.manage', json_decode(DB::table('access_roles')->where('name', 'Admin')->value('permissions'), true));
    }
}
