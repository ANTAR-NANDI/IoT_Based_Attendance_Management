<?php

namespace Tests\Feature;

use App\Http\Controllers\DesignationController;
use App\Http\Controllers\DesignationImportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class DesignationUniquenessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE tblDesignation (DesignationID INTEGER PRIMARY KEY, DesignationName TEXT, Status INTEGER DEFAULT 1)');
        DB::table('tblDesignation')->insert(['DesignationID' => 1, 'DesignationName' => 'Associate Professor', 'Status' => 0]);
    }

    public function test_form_rejects_same_name_even_if_case_spacing_or_status_differs(): void
    {
        $request = Request::create('/', 'POST', ['strName' => ' associate   PROFESSOR ']);
        try { app(DesignationController::class)->store($request); $this->fail('Expected duplicate error'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('strName', $e->errors()); }
        $this->assertSame(1, DB::table('tblDesignation')->count());
    }

    public function test_edit_same_record_is_allowed_but_duplicate_of_another_is_blocked(): void
    {
        app(DesignationController::class)->update(Request::create('/', 'PUT', ['strName' => ' Associate   Professor ']), 1);
        $this->assertDatabaseHas('tblDesignation', ['DesignationID' => 1, 'DesignationName' => 'Associate Professor']);
        DB::table('tblDesignation')->insert(['DesignationID' => 2, 'DesignationName' => 'Lecturer']);
        try { app(DesignationController::class)->update(Request::create('/', 'PUT', ['strName' => 'associate professor']), 2); $this->fail('Expected duplicate error'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('strName', $e->errors()); }
    }

    public function test_excel_import_uses_the_same_name_comparison(): void
    {
        $method = new ReflectionMethod(DesignationImportController::class, 'resolveRows');
        $this->expectExceptionMessage('already exists');
        $method->invoke(app(DesignationImportController::class), [1 => ['Designation Name'], 2 => ['ASSOCIATE   PROFESSOR']]);
    }

    public function test_unique_index_rejects_existing_variations_and_keeps_other_names(): void
    {
        $migration = require database_path('migrations/2026_12_22_000100_enforce_designation_name_uniqueness.php');
        $migration->up();
        DB::table('tblDesignation')->insert(['DesignationName' => 'Professor']);
        try { DB::table('tblDesignation')->insert(['DesignationName' => ' associate professor ']); $this->fail('Expected unique index violation'); }
        catch (\Illuminate\Database\QueryException $e) { $this->assertStringContainsString('uq_designation_normalized_name', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblDesignation')->count());
        $migration->down();
    }

    public function test_existing_duplicates_are_not_changed_by_migration(): void
    {
        DB::table('tblDesignation')->insert(['DesignationID' => 2, 'DesignationName' => ' associate professor ']);
        $migration = require database_path('migrations/2026_12_22_000100_enforce_designation_name_uniqueness.php');
        try { $migration->up(); $this->fail('Expected duplicate error'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('Duplicate designation names', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblDesignation')->count());
    }
}
