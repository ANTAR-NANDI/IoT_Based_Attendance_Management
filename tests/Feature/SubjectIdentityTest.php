<?php

namespace Tests\Feature;

use App\Http\Controllers\SubjectController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class SubjectIdentityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement('CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, DepartmentID INTEGER, Code TEXT, SubjectSectionID INTEGER)');
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'DepartmentID' => 1, 'Code' => 'CSE-122', 'SubjectSectionID' => null]);
    }

    private function check(array $values, ?int $ignoreId = null): void
    {
        (new ReflectionMethod(SubjectController::class, 'ensureUniqueSection'))->invoke(app(SubjectController::class), Request::create('/', 'POST', $values), $ignoreId);
    }

    public function test_same_code_and_empty_section_are_rejected_across_departments(): void
    {
        $this->expectException(ValidationException::class);
        $this->check(['DepartmentID' => 2, 'Code' => ' cse-122 ']);
    }

    public function test_different_section_and_editing_the_same_subject_are_allowed(): void
    {
        $this->check(['DepartmentID' => 2, 'Code' => 'CSE-122', 'SubjectSectionID' => 2]);
        $this->check(['DepartmentID' => 1, 'Code' => 'CSE-122'], 1);
        $this->assertTrue(true);
    }

    public function test_database_rejects_duplicate_code_and_section_even_without_section(): void
    {
        $migration = require database_path('migrations/2026_12_22_000000_enforce_subject_code_section_uniqueness.php');
        $migration->up();
        DB::table('tblSubject')->insert(['SubjectID' => 2, 'DepartmentID' => 2, 'Code' => 'CSE-122', 'SubjectSectionID' => 1]);
        DB::table('tblSubject')->insert(['SubjectID' => 3, 'DepartmentID' => 2, 'Code' => 'CSE-122', 'SubjectSectionID' => 2]);
        foreach ([null, 1] as $section) {
            try {
                DB::table('tblSubject')->insert(['DepartmentID' => 3, 'Code' => ' cse-122 ', 'SubjectSectionID' => $section]);
                $this->fail('The unique index should reject the duplicate.');
            } catch (\Illuminate\Database\QueryException $e) {
                $this->assertStringContainsString('uq_subject_identity_code_section', $e->getMessage());
            }
        }
        $this->assertSame(3, DB::table('tblSubject')->count());
        $migration->down();
    }

    public function test_migration_stops_without_modifying_existing_duplicates(): void
    {
        DB::table('tblSubject')->insert(['SubjectID' => 2, 'DepartmentID' => 2, 'Code' => ' cse-122 ', 'SubjectSectionID' => null]);
        $migration = require database_path('migrations/2026_12_22_000000_enforce_subject_code_section_uniqueness.php');
        try { $migration->up(); $this->fail('Expected duplicate warning'); }
        catch (\RuntimeException $e) { $this->assertStringContainsString('Duplicate subject code and section', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblSubject')->count());
    }
}
