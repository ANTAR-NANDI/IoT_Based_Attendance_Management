<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineDataDeleteController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoutineDataDeleteTest extends TestCase
{
    private User $user;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']); DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY, DepartmentName TEXT)',
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, EmployeeCode TEXT, CampusRole TEXT)',
            'CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, Code TEXT, SubjectName TEXT, SubjectSectionID INTEGER)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, LocationName TEXT)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY, MakeupOfRosterAssignmentID INTEGER, RosterDate TEXT, RosterPersonID INTEGER, SubjectID INTEGER, RosterLocationID INTEGER, DepartmentID INTEGER, StartTime TEXT, EndTime TEXT, Status TEXT, AssignmentType TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblDepartment')->insert([['DepartmentID'=>1,'DepartmentName'=>'CSE'],['DepartmentID'=>2,'DepartmentName'=>'EEE']]);
        DB::table('tblRosterPerson')->insert([['RosterPersonID'=>1,'PersonName'=>'One','EmployeeCode'=>'11','CampusRole'=>'Faculty'],['RosterPersonID'=>2,'PersonName'=>'Two','EmployeeCode'=>'22','CampusRole'=>'Faculty']]);
        DB::table('tblSubject')->insert(['SubjectID'=>1,'Code'=>'CSE101','SubjectName'=>'Course']);
        DB::table('tblRosterLocation')->insert(['RosterLocationID'=>1,'LocationName'=>'Room 1']);
        foreach ([
            [1,'2026-12-27',1,1,'Active','Class Duty',null],
            [2,'2026-12-27',2,1,'Hold','Class Duty',null],
            [3,'2026-12-28',1,1,'Active','Class Duty',null],
            [4,'2026-12-27',1,2,'Active','Class Duty',null],
            [5,'2026-12-27',1,1,'Cancelled','Class Duty',null],
            [6,'2026-12-27',1,1,'Active','Makeup Class',null],
        ] as [$id,$date,$person,$department,$status,$type,$makeup]) DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>$id,'RosterDate'=>$date,'RosterPersonID'=>$person,'SubjectID'=>1,'RosterLocationID'=>1,'DepartmentID'=>$department,'StartTime'=>'09:00:00','EndTime'=>'10:00:00','Status'=>$status,'AssignmentType'=>$type,'MakeupOfRosterAssignmentID'=>$makeup]);
        $this->user = new User(['name'=>'Admin','role'=>'superadmin']); $this->user->id = 1;
    }
    private function request(string $method, array $data): Request
    {
        $request = Request::create('/', $method, $data); $request->setUserResolver(fn () => $this->user); return $request;
    }
    private function filters(): array { return ['department_id'=>1,'from_date'=>'2026-12-27','to_date'=>'2026-12-28','subject_id'=>1,'faculty_id'=>1,'day'=>0]; }
    private function token(array $filters): string
    {
        $data = app(RoutineDataDeleteController::class)->index($this->request('GET', $filters))->getData();
        $this->assertNotNull($data['token']);
        return $data['token'];
    }

    public function test_delete_checkbox_and_button_are_disabled_on_filtered_page(): void
    {
        $data = app(RoutineDataDeleteController::class)->index($this->request('GET', $this->filters()))->getData();
        $this->assertSame([1], $data['preview']->pluck('RosterAssignmentID')->all());
        $this->actingAs($this->user)->get(route('roster.assignments.data-delete.index', $this->filters()))
            ->assertOk()->assertSee('routine delete করার সুবিধা বর্তমানে বন্ধ আছে')
            ->assertSee('disabled type="checkbox" name="confirm_delete"', false)
            ->assertSee('button disabled type="submit"', false);
        $this->assertSame(6, DB::table('tblRosterAssignment')->count());
    }

    public function test_even_confirmed_superadmin_request_cannot_delete(): void
    {
        $filters = $this->filters(); $token = $this->token($filters);
        $this->actingAs($this->user)->delete(route('roster.assignments.data-delete.destroy'), $filters + ['preview_token' => $token, 'confirm_delete' => 1])->assertForbidden();
        foreach ([1, 2, 3, 4, 5, 6] as $id) $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $id]);
    }

    public function test_page_still_requires_routine_permissions(): void
    {
        $this->user = new User(['name' => 'Viewer', 'role' => 'employee']); $this->user->id = 1;
        $this->user->permission_overrides = '{"routine.view":true,"routine.delete":false}';
        $this->actingAs($this->user)->get(route('roster.assignments.data-delete.index', $this->filters()))->assertForbidden();
        $this->actingAs($this->user)->delete(route('roster.assignments.data-delete.destroy'), $this->filters() + ['confirm_delete' => 1])->assertForbidden();
        $this->assertSame(6, DB::table('tblRosterAssignment')->count());
    }
}
