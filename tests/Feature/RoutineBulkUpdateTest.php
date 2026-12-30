<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineBulkUpdateController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoutineBulkUpdateTest extends TestCase
{
    private array $snapshotFields = ['RosterDate', 'RosterPersonID', 'ProxyPersonID', 'SubjectID', 'RosterLocationID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID', 'StartTime', 'EndTime', 'CrossesMidnight', 'Status', 'RosterSeriesID', 'updated_at'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY, DepartmentName TEXT)',
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, EmployeeCode TEXT, CampusRole TEXT, Status INTEGER, SourceTeacherID INTEGER)',
            'CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, Code TEXT, SubjectName TEXT, SubjectSectionID INTEGER, SubjectType TEXT)',
            'CREATE TABLE tblBatch (BatchID INTEGER PRIMARY KEY, BatchName TEXT)',
            'CREATE TABLE tblAcademicSection (AcademicSectionID INTEGER PRIMARY KEY, AcademicSectionName TEXT)',
            'CREATE TABLE tblSubjectGroup (SubjectGroupID INTEGER PRIMARY KEY, SubjectGroupName TEXT)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, LocationName TEXT)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY, RosterDate TEXT, RosterPersonID INTEGER, ProxyPersonID INTEGER, SubjectID INTEGER, RosterLocationID INTEGER, DepartmentID INTEGER, BatchID INTEGER, AcademicSectionID INTEGER, SubjectGroupID INTEGER, StartTime TEXT, EndTime TEXT, CrossesMidnight INTEGER, Status TEXT, AssignmentType TEXT, RosterSeriesID TEXT, SeriesStartDate TEXT, SeriesEndDate TEXT, RepeatMode TEXT, Weekdays TEXT, Remarks TEXT, updated_at TEXT)',
            'CREATE TABLE activity_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, user_name TEXT, module TEXT, action TEXT, status TEXT, description TEXT, record_id TEXT, before_data TEXT, after_data TEXT, ip_address TEXT, created_at TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblDepartment')->insert(['DepartmentID' => 1, 'DepartmentName' => 'CSE']);
        DB::table('tblRosterPerson')->insert([
            ['RosterPersonID' => 1, 'PersonName' => 'Teacher One', 'EmployeeCode' => 'T1', 'CampusRole' => 'Faculty', 'Status' => 1],
            ['RosterPersonID' => 2, 'PersonName' => 'Teacher Busy', 'EmployeeCode' => 'T2', 'CampusRole' => 'Faculty', 'Status' => 1],
            ['RosterPersonID' => 3, 'PersonName' => 'Teacher New', 'EmployeeCode' => 'T3', 'CampusRole' => 'Faculty', 'Status' => 1],
            ['RosterPersonID' => 4, 'PersonName' => 'Inactive', 'EmployeeCode' => 'T4', 'CampusRole' => 'Faculty', 'Status' => 0],
        ]);
        DB::table('tblSubjectSection')->insert(['SubjectSectionID' => 1, 'SubjectSectionName' => 'A']);
        DB::table('tblSubject')->insert([['SubjectID' => 1, 'Code' => 'CSE101', 'SubjectName' => 'Programming', 'SubjectSectionID' => 1, 'SubjectType' => 'Lab'], ['SubjectID' => 2, 'Code' => 'CSE102', 'SubjectName' => 'Theory', 'SubjectSectionID' => 1, 'SubjectType' => 'Theory']]);
        DB::table('tblBatch')->insert(['BatchID' => 1, 'BatchName' => '50']);
        DB::table('tblRosterLocation')->insert([['RosterLocationID' => 1, 'LocationName' => 'Room 101'], ['RosterLocationID' => 2, 'LocationName' => 'Room 102']]);
        foreach ([
            [101, '2026-12-20', 1, 1, 1, '09:00:00', '10:00:00', 'series'],
            [102, '2026-12-27', 1, 1, 1, '09:00:00', '10:00:00', 'series'],
            [103, '2026-12-21', 1, 1, 1, '09:00:00', '10:00:00', 'other'],
            [104, '2026-12-20', 1, 2, 2, '11:00:00', '12:00:00', 'other2'],
            [105, '2026-12-20', 2, 2, 2, '09:00:00', '10:00:00', 'other3'],
        ] as [$id, $date, $person, $subject, $room, $start, $end, $series]) {
            DB::table('tblRosterAssignment')->insert(['RosterAssignmentID' => $id, 'RosterDate' => $date, 'RosterPersonID' => $person, 'SubjectID' => $subject, 'RosterLocationID' => $room, 'DepartmentID' => 1, 'BatchID' => 1, 'StartTime' => $start, 'EndTime' => $end, 'CrossesMidnight' => 0, 'Status' => 'Active', 'AssignmentType' => 'Class Duty', 'RosterSeriesID' => $series, 'RepeatMode' => 'Weekly', 'Remarks' => 'Preserve this', 'updated_at' => '2026-12-01 12:00:00']);
        }
    }

    private function filters(): array
    {
        return ['from_date' => '2026-12-20', 'to_date' => '2026-12-27', 'day' => '0', 'department_id' => 1, 'subject_id' => 1, 'faculty_id' => 1];
    }

    private function selection(array $ids): string
    {
        $items = [];
        $rows = DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', $ids)->get()->keyBy('RosterAssignmentID');
        foreach ($ids as $id) {
            $row = $rows[$id];
            $snapshot = [];
            foreach ($this->snapshotFields as $field) $snapshot[$field] = $row->$field ?? null;
            $items[] = ['id' => $id, 'snapshot' => $snapshot];
        }
        return json_encode($items);
    }

    private function request(array $input = [], string $method = 'PUT', bool $view = true): Request
    {
        $request = Request::create('/', $method, array_replace($this->filters(), $input));
        $request->setUserResolver(fn () => new class($view) { public function __construct(private bool $view) {} public function hasPermission($permission) { return $permission !== 'routine.view' || $this->view; } });
        return $request;
    }

    public function test_filters_find_exact_sundays_and_the_page_displays_ids(): void
    {
        $data = app(RoutineBulkUpdateController::class)->edit($this->request([], 'GET'))->getData();
        $this->assertSame([101, 102], $data['rows']->pluck('RosterAssignmentID')->all());
        $user = new User(['name' => 'Admin', 'role' => 'superadmin']); $user->id = 1;
        $response = $this->actingAs($user)->get(route('roster.assignments.bulk.edit', $this->filters()))->assertOk()->assertSee('Assignment ID')->assertSee('101')->assertSee('102')->assertDontSee('Room 102');
        $html = new \DOMDocument(); @$html->loadHTML($response->getContent());
        $checkbox = (new \DOMXPath($html))->query('//input[contains(@class,"routine-choice")]')->item(0);
        $snapshot = json_decode($checkbox->getAttribute('data-snapshot'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('2026-12-20', $snapshot['RosterDate']);
        $this->assertEquals(1, $snapshot['RosterPersonID']);
    }

    public function test_current_start_and_end_filters_match_independently_to_the_minute(): void
    {
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', 102)->update(['StartTime'=>'09:00:30']);
        $controller = app(RoutineBulkUpdateController::class);
        $matched = $controller->edit($this->request(['filter_start_time'=>'09:00', 'filter_end_time'=>'10:00'], 'GET'))->getData();
        $this->assertSame([101, 102], $matched['rows']->pluck('RosterAssignmentID')->all());
        $this->assertSame('09:00', $matched['filters']['filter_start_time']);
        $this->assertSame('10:00', $matched['filters']['filter_end_time']);
        $user = new User(['name' => 'Admin', 'role' => 'superadmin']); $user->id = 1;
        $this->actingAs($user)->get(route('roster.assignments.bulk.edit', $this->filters() + ['filter_start_time'=>'09:00', 'filter_end_time'=>'10:00']))
            ->assertOk()->assertSee('Current start time')->assertSee('Current end time')
            ->assertSee('name="filter_start_time" value="09:00"', false)->assertSee('name="filter_end_time" value="10:00"', false);
        $this->assertCount(0, $controller->edit($this->request(['filter_start_time'=>'09:00', 'filter_end_time'=>'11:00'], 'GET'))->getData()['rows']);
        $this->assertCount(2, $controller->edit($this->request(['filter_end_time'=>'10:00'], 'GET'))->getData()['rows']);
        $this->assertCount(0, $controller->edit($this->request(['filter_start_time'=>'11:00'], 'GET'))->getData()['rows']);
        $this->expectException(ValidationException::class);
        $controller->edit($this->request(['filter_start_time'=>'25:00'], 'GET'));
    }

    public function test_current_time_filter_is_enforced_on_update(): void
    {
        $controller = app(RoutineBulkUpdateController::class);
        try {
            $controller->update($this->request(['filter_start_time'=>'11:00', 'selected_json'=>$this->selection([101]), 'new_faculty_id'=>3]));
            $this->fail('Expected time filter mismatch');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('no longer matches', $e->getMessage());
        }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>101, 'RosterPersonID'=>1]);
        $controller->update($this->request(['filter_start_time'=>'09:00', 'filter_end_time'=>'10:00', 'selected_json'=>$this->selection([101]), 'new_faculty_id'=>3]));
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>101, 'RosterPersonID'=>3]);
    }

    public function test_only_selected_primary_id_changes_and_other_fields_are_preserved(): void
    {
        $request = $this->request(['selected_json' => $this->selection([101]), 'new_faculty_id' => 3, 'new_start_time' => '13:30', 'new_end_time' => '14:30']);
        app(RoutineBulkUpdateController::class)->update($request);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 101, 'RosterPersonID' => 3, 'StartTime' => '13:30', 'EndTime' => '14:30', 'RosterSeriesID' => 'series', 'Remarks' => 'Preserve this']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 102, 'RosterPersonID' => 1, 'StartTime' => '09:00:00', 'RosterSeriesID' => 'series']);
        $this->assertSame(1, $request->attributes->get('activity_after')['updated_count']);
    }

    public function test_multiple_selected_dates_update_together(): void
    {
        app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101, 102]), 'new_faculty_id' => 3]));
        $this->assertSame(2, DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', [101, 102])->where('RosterPersonID', 3)->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 103, 'RosterPersonID' => 1]);
    }

    public function test_time_only_change_preserves_the_faculty(): void
    {
        app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101]), 'new_start_time' => '13:30', 'new_end_time' => '14:30']));
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 101, 'RosterPersonID' => 1, 'StartTime' => '13:30', 'EndTime' => '14:30']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 102, 'StartTime' => '09:00:00']);
    }

    public function test_time_change_updates_seconds_when_the_displayed_minute_is_the_same(): void
    {
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', 101)->update(['StartTime' => '09:00:30']);
        app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101]), 'new_start_time' => '09:00', 'new_end_time' => '10:00']));
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 101, 'StartTime' => '09:00']);
    }

    public function test_shared_lab_cannot_assign_the_same_new_teacher_to_both_rows(): void
    {
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID' => 106, 'RosterDate' => '2026-12-20', 'RosterPersonID' => 3, 'SubjectID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'CrossesMidnight' => 0, 'Status' => 'Active', 'AssignmentType' => 'Class Duty', 'RosterSeriesID' => 'other-lab', 'updated_at' => '2026-12-01 12:00:00']);
        try { app(RoutineBulkUpdateController::class)->update($this->request(['faculty_id' => '', 'selected_json' => $this->selection([101, 106]), 'new_faculty_id' => 3])); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 101, 'RosterPersonID' => 1]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 106, 'RosterPersonID' => 3]);
    }

    public function test_faculty_in_a_shared_theory_class_can_be_reassigned(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => 'Theory']);
        DB::table('tblRosterPerson')->insert(['RosterPersonID' => 5, 'PersonName' => 'Teacher Five', 'EmployeeCode' => 'T5', 'CampusRole' => 'Faculty', 'Status' => 1]);
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID' => 106, 'RosterDate' => '2026-12-20', 'RosterPersonID' => 3, 'SubjectID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'CrossesMidnight' => 0, 'Status' => 'Active', 'AssignmentType' => 'Class Duty', 'RosterSeriesID' => 'other-class', 'updated_at' => '2026-12-01 12:00:00']);
        app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101]), 'new_faculty_id' => 5]));
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 101, 'RosterPersonID' => 5]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 106, 'RosterPersonID' => 3]);
    }

    public function test_faculty_conflict_rolls_back_all_selected_rows(): void
    {
        try { app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101, 102]), 'new_faculty_id' => 2])); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', [101, 102])->where('RosterPersonID', 1)->count());
    }

    public function test_time_change_cannot_overlap_the_teachers_other_class(): void
    {
        try { app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101, 102]), 'new_start_time' => '11:00', 'new_end_time' => '12:00'])); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->whereIn('RosterAssignmentID', [101, 102])->where('StartTime', '09:00:00')->count());
    }

    public function test_stale_selection_and_unmatched_ids_are_rejected(): void
    {
        $selection = $this->selection([101, 102]);
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', 101)->update(['StartTime' => '09:15:00']);
        try { app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $selection, 'new_faculty_id' => 3])); $this->fail('Expected stale selection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('changed since', $e->getMessage()); }
        try { app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([103]), 'new_faculty_id' => 3])); $this->fail('Expected filter mismatch'); }
        catch (ValidationException $e) { $this->assertStringContainsString('no longer matches', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 102, 'RosterPersonID' => 1]);
    }

    public function test_new_faculty_must_be_active_and_view_permission_is_required(): void
    {
        try { app(RoutineBulkUpdateController::class)->update($this->request(['selected_json' => $this->selection([101]), 'new_faculty_id' => 4])); $this->fail('Expected inactive faculty validation'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('new_faculty_id', $e->errors()); }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RoutineBulkUpdateController::class)->edit($this->request([], 'GET', false));
    }

    public function test_http_route_requires_both_view_and_edit_permissions(): void
    {
        $user = new User(['name' => 'Limited', 'role' => 'employee']); $user->id = 12;
        $user->permission_overrides = json_encode(['routine.view' => true, 'routine.edit' => false]);
        $this->actingAs($user)->get(route('roster.assignments.bulk.edit'))->assertForbidden();
        $user->permission_overrides = json_encode(['routine.view' => false, 'routine.edit' => true]);
        $this->actingAs($user)->get(route('roster.assignments.bulk.edit'))->assertForbidden();
    }

    public function test_http_update_records_ids_and_before_and_after_values_in_activity_log(): void
    {
        $user = new User(['name' => 'Admin', 'role' => 'superadmin']); $user->id = 9;
        $input = array_replace($this->filters(), ['selected_json' => $this->selection([101]), 'new_faculty_id' => 3]);
        $this->actingAs($user)->put(route('roster.assignments.bulk.update'), $input)->assertRedirect();
        $log = DB::table('activity_logs')->where('action', 'Update')->where('module', 'Routine')->first();
        $this->assertNotNull($log);
        $this->assertSame('Successful', $log->status);
        $changes = json_decode($log->after_data, true);
        $this->assertSame(1, $changes['updated_count']);
        $this->assertEquals(101, $changes['changes'][0]['id']);
        $this->assertEquals(1, $changes['changes'][0]['old_faculty_id']);
        $this->assertEquals(3, $changes['changes'][0]['new_faculty_id']);
    }

    public function test_more_than_500_selected_rows_can_update_in_one_request(): void
    {
        $rows = [];
        $start = \Carbon\Carbon::parse('2030-01-06');
        for ($i = 0; $i < 600; $i++) {
            $rows[] = ['RosterAssignmentID' => 1000 + $i, 'RosterDate' => $start->copy()->addWeeks($i)->toDateString(), 'RosterPersonID' => 1, 'SubjectID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'CrossesMidnight' => 0, 'Status' => 'Active', 'AssignmentType' => 'Class Duty', 'RosterSeriesID' => 'large-series', 'RepeatMode' => 'Weekly', 'updated_at' => '2026-12-01 12:00:00'];
        }
        foreach (array_chunk($rows, 100) as $chunk) DB::table('tblRosterAssignment')->insert($chunk);
        $ids = range(1000, 1599);
        $request = $this->request(['from_date' => '2030-01-06', 'to_date' => $start->copy()->addWeeks(599)->toDateString(), 'selected_json' => $this->selection($ids), 'new_faculty_id' => 3]);
        app(RoutineBulkUpdateController::class)->update($request);
        $this->assertSame(600, DB::table('tblRosterAssignment')->whereBetween('RosterAssignmentID', [1000, 1599])->where('RosterPersonID', 3)->count());
        $this->assertSame(600, $request->attributes->get('activity_after')['updated_count']);
    }
}
