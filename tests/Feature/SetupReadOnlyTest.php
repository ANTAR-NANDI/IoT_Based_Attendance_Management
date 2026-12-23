<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureRoutePermission;
use App\Support\SetupReadOnly;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class SetupReadOnlyTest extends TestCase
{
    public function test_add_edit_and_import_are_allowed_for_authorized_users_but_delete_is_blocked(): void
    {
        $modules = ['departments', 'designations', 'sessions', 'batches', 'department-sections', 'subject-sections', 'subject-groups', 'subjects', 'roster.people', 'roster.locations'];
        foreach ($modules as $module) {
            foreach (['create', 'store', 'edit', 'update', 'destroy', 'import.create', 'import.store'] as $action) {
                $name = $module.'.'.$action;
                $registered = app('router')->getRoutes()->getByName($name);
                if (!$registered) continue;
                $this->assertContains('route.permission', $registered->gatherMiddleware(), $name);
                $this->assertSame($action === 'destroy', SetupReadOnly::blocks($name), $name);
                $route = (new Route(['POST'], '/test', fn () => 'unused'))->name($name);
                $request = Request::create('/test', 'POST');
                $request->setRouteResolver(fn () => $route);
                $request->setUserResolver(fn () => new class { public function hasPermission($permission) { return true; } });
                if ($action === 'destroy') {
                    try { app(EnsureRoutePermission::class)->handle($request, fn () => response('allowed')); $this->fail($name.' was allowed'); }
                    catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode(), $name); }
                } else {
                    $response = app(EnsureRoutePermission::class)->handle($request, fn () => response('allowed'));
                    $this->assertSame(200, $response->getStatusCode(), $name);
                }
            }
            $this->assertTrue(SetupReadOnly::isIndex($module.'.index'));
            $this->assertFalse(SetupReadOnly::blocks($module.'.index'));
        }
    }

    public function test_other_pages_and_read_only_templates_remain_available(): void
    {
        foreach (['semesters.create', 'semesters.update', 'roster.assignments.store', 'students.store', 'reports.room-attendance', 'roster.people.statistics', 'departments.import.template'] as $name) {
            $this->assertFalse(SetupReadOnly::blocks($name), $name);
        }
        $this->assertFalse(SetupReadOnly::isIndex('semesters.index'));
    }

    public function test_designation_list_enables_add_and_edit_but_keeps_delete_disabled(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE tblDesignation (DesignationID INTEGER PRIMARY KEY, DesignationName TEXT, Status INTEGER)');
        DB::table('tblDesignation')->insert(['DesignationID' => 1, 'DesignationName' => 'Professor', 'Status' => 1]);
        $user = new User(['name' => 'Admin', 'role' => 'superadmin']);
        $user->id = 1;
        $response = $this->actingAs($user)->get(route('designations.index'));
        $response->assertOk()->assertSee('Professor')->assertSee('Deleting records in this setup module is disabled');
        preg_match('/const rules = (.*?);/s', $response->getContent(), $matches);
        $rules = json_decode($matches[1] ?? '', true, 512, JSON_THROW_ON_ERROR);
        $create = collect($rules)->first(fn ($rule) => $rule['uri'] === 'dashboard/designations/create' && in_array('GET', $rule['methods']));
        $this->assertTrue($create['allowed']);
        $edit = collect($rules)->first(fn ($rule) => $rule['uri'] === 'dashboard/designations/{designation}/edit' && in_array('GET', $rule['methods']));
        $this->assertTrue($edit['allowed']);
        $delete = collect($rules)->first(fn ($rule) => $rule['uri'] === 'dashboard/designations/{designation}' && in_array('DELETE', $rule['methods']));
        $this->assertFalse($delete['allowed']);
        $semester = collect($rules)->first(fn ($rule) => $rule['uri'] === 'dashboard/semesters/create' && in_array('GET', $rule['methods']));
        $this->assertTrue($semester['allowed']);
    }

    public function test_users_without_permission_cannot_add_or_edit(): void
    {
        foreach (['departments.store', 'roster.people.update'] as $name) {
            $route = (new Route(['POST'], '/test', fn () => 'unused'))->name($name);
            $request = Request::create('/test', 'POST');
            $request->setRouteResolver(fn () => $route);
            $request->setUserResolver(fn () => new class { public function hasPermission($permission) { return false; } });
            try { app(EnsureRoutePermission::class)->handle($request, fn () => response('allowed')); $this->fail($name.' was allowed'); }
            catch (HttpException $e) { $this->assertSame(403, $e->getStatusCode()); }
        }
    }
}
