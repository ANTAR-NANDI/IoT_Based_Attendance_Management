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
}
