<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineDataDeleteController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
        $this->assertNotNull($data['token']); return $data['token'];
    }
    public function test_preview_and_delete_only_matching_active_or_hold_rows(): void
    {
        $filters=$this->filters(); $controller=app(RoutineDataDeleteController::class);
        $preview=$controller->index($this->request('GET',$filters))->getData();
        $this->assertSame([1],$preview['preview']->pluck('RosterAssignmentID')->all());
        $request=$this->request('POST',$filters+['preview_token'=>$preview['token'],'confirm_delete'=>'1']);
        $controller->destroy($request);
        $this->assertDatabaseMissing('tblRosterAssignment',['RosterAssignmentID'=>1]);
        foreach ([2,3,4,5,6] as $id) $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>$id]);
        $this->assertSame(1,$request->attributes->get('activity_after')['deleted_count']);
    }
    public function test_changed_scope_after_preview_rejects_delete(): void
    {
        $filters=$this->filters(); $token=$this->token($filters);
        DB::table('tblRosterAssignment')->where('RosterAssignmentID',1)->update(['StartTime'=>'09:30:00']);
        try { app(RoutineDataDeleteController::class)->destroy($this->request('POST',$filters+['preview_token'=>$token,'confirm_delete'=>'1'])); $this->fail('Expected stale preview'); }
        catch (ValidationException $e) { $this->assertStringContainsString('কিছু delete হয়নি',$e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>1,'StartTime'=>'09:30:00']);
    }
    public function test_referenced_routine_is_not_deleted(): void
    {
        $filters=$this->filters(); $token=$this->token($filters);
        DB::statement('CREATE TABLE linked_records (id INTEGER PRIMARY KEY, assignment_id INTEGER REFERENCES tblRosterAssignment(RosterAssignmentID) ON DELETE CASCADE)');
        DB::table('linked_records')->insert(['id'=>1,'assignment_id'=>1]);
        try { app(RoutineDataDeleteController::class)->destroy($this->request('POST',$filters+['preview_token'=>$token,'confirm_delete'=>'1'])); $this->fail('Expected reference protection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('referenced by linked_records',$e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>1]);
        $this->assertDatabaseHas('linked_records',['id'=>1]);
    }
    public function test_confirmation_and_permission_are_required(): void
    {
        $filters=$this->filters(); $token=$this->token($filters);
        try { app(RoutineDataDeleteController::class)->destroy($this->request('POST',$filters+['preview_token'=>$token])); $this->fail('Expected confirmation'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('confirm_delete',$e->errors()); }
        $this->user = new User(['name'=>'Restricted','role'=>'employee']); $this->user->permission_overrides = '{"routine.view":true,"routine.delete":false}';
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RoutineDataDeleteController::class)->index($this->request('GET',$filters));
    }
    public function test_filter_cannot_be_changed_after_preview(): void
    {
        $filters=$this->filters(); $token=$this->token($filters); $filters['faculty_id']=2;
        try { app(RoutineDataDeleteController::class)->destroy($this->request('POST',$filters+['preview_token'=>$token,'confirm_delete'=>'1'])); $this->fail('Expected stale preview'); }
        catch (ValidationException $e) { $this->assertStringContainsString('কিছু delete হয়নি',$e->getMessage()); }
        $this->assertSame(6, DB::table('tblRosterAssignment')->count());
    }

    public function test_separate_export_and_delete_pages_render_in_sidebar(): void
    {
        $this->actingAs($this->user)->get(route('roster.assignments.excel.export'))
            ->assertOk()->assertSee('Routine Demo Data Export')->assertSee('Subject')->assertSee('Teacher');
        $this->actingAs($this->user)->get(route('roster.assignments.data-delete.index', $this->filters()))
            ->assertOk()->assertSee('Routine Data Delete')->assertSee('রুটিন delete হবে')->assertSee('নির্বাচিত রুটিন Delete করুন');
        $this->actingAs($this->user)->view('partials.sidebar')
            ->assertSee('Routine Data Export')->assertSee('Routine Data Delete')->assertDontSee('Routine Excel Upload');
    }

    public function test_delete_route_accepts_reviewed_scope(): void
    {
        $filters = $this->filters(); $token = $this->token($filters);
        $this->actingAs($this->user)->delete(route('roster.assignments.data-delete.destroy'), $filters + ['preview_token' => $token, 'confirm_delete' => 1])
            ->assertRedirect(route('roster.assignments.data-delete.index'));
        $this->assertDatabaseMissing('tblRosterAssignment', ['RosterAssignmentID' => 1]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 2]);
    }
}
