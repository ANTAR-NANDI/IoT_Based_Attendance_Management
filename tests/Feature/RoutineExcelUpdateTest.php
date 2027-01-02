<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineExcelUpdateController;
use App\Http\Controllers\RoutineImportController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoutineExcelUpdateTest extends TestCase
{
    private $admin;
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']); DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY, DepartmentName TEXT)',
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, ShortName TEXT, EmployeeCode TEXT, SourceTeacherID INTEGER, CampusRole TEXT)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, Code TEXT, SubjectName TEXT, SubjectSectionID INTEGER)',
            'CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, LocationName TEXT)',
            'CREATE TABLE tblAcademicSection (AcademicSectionID INTEGER PRIMARY KEY, AcademicSectionName TEXT)',
            'CREATE TABLE tblSubjectGroup (SubjectGroupID INTEGER PRIMARY KEY, SubjectGroupName TEXT)',
            'CREATE TABLE tblRoutine (TeacherID INTEGER, Status INTEGER, DayName TEXT, SemesterStartDate TEXT, SemesterEndDate TEXT, RoutineDate TEXT, StartTime TEXT, EndTime TEXT)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY, MakeupOfRosterAssignmentID INTEGER, RosterDate TEXT, RosterPersonID INTEGER, ProxyPersonID INTEGER, SubjectID INTEGER, RosterLocationID INTEGER, DepartmentID INTEGER, BatchID INTEGER, AcademicSectionID INTEGER, SubjectGroupID INTEGER, StartTime TEXT, EndTime TEXT, CrossesMidnight INTEGER, Status TEXT, AssignmentType TEXT, RosterSeriesID TEXT, Remarks TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblDepartment')->insert(['DepartmentID'=>1,'DepartmentName'=>'CSE']);
        DB::table('tblRosterPerson')->insert([['RosterPersonID'=>1,'PersonName'=>'One','ShortName'=>'O','EmployeeCode'=>'11'],['RosterPersonID'=>2,'PersonName'=>'Two','ShortName'=>'T','EmployeeCode'=>'22']]);
        DB::table('tblSubject')->insert(['SubjectID'=>1,'Code'=>'CSE101']);
        DB::table('tblRosterLocation')->insert(['RosterLocationID'=>1,'LocationName'=>'Room 1']);
        foreach ([1 => ['09:00:00','10:00:00',1], 2 => ['10:00:00','11:00:00',2]] as $id => [$start,$end,$person]) DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>$id,'RosterDate'=>'2026-12-27','RosterPersonID'=>$person,'SubjectID'=>1,'RosterLocationID'=>1,'DepartmentID'=>1,'StartTime'=>$start,'EndTime'=>$end,'CrossesMidnight'=>0,'Status'=>'Active','AssignmentType'=>'Class Duty']);
        $this->admin = new User(['name'=>'Admin','role'=>'superadmin']); $this->admin->id=1;
    }
    private function request(string $method, array $data = [], array $files = []): Request
    {
        $request = Request::create('/', $method, $data, [], $files); $request->setUserResolver(fn () => $this->admin); return $request;
    }
    private function workbook(array $filters = []): array
    {
        $response = app(RoutineExcelUpdateController::class)->download($this->request('GET', array_merge(['department_id'=>1,'from_date'=>'2026-12-27','to_date'=>'2026-12-27'], $filters)));
        ob_start(); $response->sendContent(); $bytes=ob_get_clean(); $path=tempnam(sys_get_temp_dir(),'test-routine-'); file_put_contents($path,$bytes);
        try { return app(RoutineImportController::class)->readRows($path,'xlsx'); } finally { unlink($path); }
    }
    private function upload(array $rows, array $data = []): void
    {
        $path=tempnam(sys_get_temp_dir(),'test-routine-');
        try {
            $method = new \ReflectionMethod(RoutineExcelUpdateController::class,'writeWorkbook'); $method->invoke(app(RoutineExcelUpdateController::class),$path,$rows);
            $file = new UploadedFile($path,'routine.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',null,true);
            app(RoutineExcelUpdateController::class)->upload($this->request('POST', $data, ['routine_file'=>$file]));
        } finally { if (is_file($path)) unlink($path); }
    }

    private function importWeekly(array $rows, array $filters = [], array $rowRemaps = []): void
    {
        $path = tempnam(sys_get_temp_dir(), 'test-weekly-');
        try {
            (new \ReflectionMethod(RoutineExcelUpdateController::class, 'writeWorkbook'))->invoke(app(RoutineExcelUpdateController::class), $path, $rows);
            if ($rowRemaps) {
                $zip = new \ZipArchive(); $this->assertTrue($zip->open($path) === true);
                $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
                foreach ($rowRemaps as $from => $to) {
                    $xml = preg_replace_callback('/<row r="'.$from.'">.*?<\/row>/s', function ($match) use ($from, $to) {
                        $row = str_replace('<row r="'.$from.'">', '<row r="'.$to.'">', $match[0]);
                        return preg_replace_callback('/r="([A-Z]+)'.$from.'"/', fn ($cell) => 'r="'.$cell[1].$to.'"', $row);
                    }, $xml, 1, $count);
                    $this->assertSame(1, $count);
                }
                $zip->addFromString('xl/worksheets/sheet1.xml', $xml); $zip->close();
            }
            $file = new UploadedFile($path, 'routine.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $data = array_merge(['DepartmentID' => 1, 'StartDate' => '2026-12-27', 'EndDate' => '2027-01-10'], $filters);
            app(RoutineImportController::class)->store($this->request('POST', $data, ['routine_file' => $file]));
        } finally { if (is_file($path)) unlink($path); }
    }
    public function test_export_and_transactional_swap_preserve_ids(): void
    {
        $rows=$this->workbook(); $this->assertSame('Sunday',$rows[1][0]); $this->assertSame('Subject ID',$rows[0][5]); $this->assertSame('1',$rows[1][5]); $this->assertSame('1',$rows[1][16]);
        $rows[1][1]='10:00'; $rows[1][2]='11:00'; $rows[2][1]='09:00'; $rows[2][2]='10:00'; $this->upload($rows);
        $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>1,'StartTime'=>'10:00','EndTime'=>'11:00']);
        $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>2,'StartTime'=>'09:00','EndTime'=>'10:00']);
    }
    public function test_conflict_or_stale_workbook_rolls_back_everything(): void
    {
        $rows=$this->workbook(); $rows[1][1]='10:30'; $rows[1][2]='11:30';
        try { $this->upload($rows); $this->fail('Expected conflict'); } catch (ValidationException $e) { $this->assertStringContainsString('conflicts', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>1,'StartTime'=>'09:00:00']);
        $rows=$this->workbook(); DB::table('tblRosterAssignment')->where('RosterAssignmentID',1)->update(['StartTime'=>'08:00:00']);
        try { $this->upload($rows); $this->fail('Expected stale workbook'); } catch (ValidationException $e) { $this->assertStringContainsString('changed since download', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment',['RosterAssignmentID'=>2,'StartTime'=>'10:00:00']);
    }
    public function test_invalid_day_and_protected_columns_are_rejected(): void
    {
        $rows=$this->workbook(); $rows[1][0]='Monday';
        try { $this->upload($rows); $this->fail('Expected invalid day'); } catch (ValidationException $e) { $this->assertStringContainsString('Day must match', $e->getMessage()); }
        $rows=$this->workbook(); $rows[1][5]='99';
        try { $this->upload($rows); $this->fail('Expected protected column failure'); } catch (ValidationException $e) { $this->assertStringContainsString('protected column', $e->getMessage()); }
    }

    public function test_date_and_day_can_be_changed_together(): void
    {
        $rows = $this->workbook();
        $rows[1][0] = 'Monday'; $rows[1][15] = '2026-12-28';
        $this->upload($rows);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 1, 'RosterDate' => '2026-12-28']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 2, 'RosterDate' => '2026-12-27']);
    }

    public function test_previously_downloaded_workbook_remains_usable(): void
    {
        $rows = $this->workbook();
        foreach ($rows as &$row) array_splice($row, 5, 1);
        unset($row);
        $snapshot = new \ReflectionMethod(RoutineExcelUpdateController::class, 'snapshot');
        foreach ([1, 2] as $index) {
            $record = DB::table('tblRosterAssignment')->where('RosterAssignmentID', $rows[$index][15])->first();
            $rows[$index][16] = $snapshot->invoke(app(RoutineExcelUpdateController::class), $record, $rows[$index], true);
        }
        $rows[1][0] = 'Monday'; $rows[1][14] = '2026-12-28';
        $this->upload($rows);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 1, 'RosterDate' => '2026-12-28']);
    }

    public function test_user_without_routine_permissions_is_forbidden(): void
    {
        $this->admin = new User(['name' => 'Restricted', 'role' => 'employee']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RoutineExcelUpdateController::class)->index($this->request('GET'));
    }

    public function test_missing_assignment_reports_the_excel_row_and_id(): void
    {
        $rows = $this->workbook();
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', 1)->delete();
        try { $this->upload($rows); $this->fail('Expected missing routine'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Row 2 (Assignment ID 1)', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 2, 'StartTime' => '10:00:00']);
    }

    public function test_a_workbook_with_more_than_one_thousand_existing_rows_is_accepted(): void
    {
        $rows = [];
        for ($i = 3; $i <= 1003; $i++) $rows[] = ['RosterAssignmentID' => $i, 'RosterDate' => '2026-12-27', 'RosterPersonID' => 1, 'SubjectID' => 1, 'RosterLocationID' => 1, 'DepartmentID' => 1, 'StartTime' => '12:00:00', 'EndTime' => '13:00:00', 'CrossesMidnight' => 0, 'Status' => 'Active', 'AssignmentType' => 'Class Duty'];
        foreach (array_chunk($rows, 100) as $chunk) DB::table('tblRosterAssignment')->insert($chunk);
        $workbook = $this->workbook();
        $this->assertCount(1004, $workbook);
        $this->upload($workbook);
        $this->assertSame(1003, DB::table('tblRosterAssignment')->count());
    }

    public function test_download_filters_faculty_subject_and_sunday(): void
    {
        $rows = $this->workbook(['faculty_id' => 1, 'subject_id' => 1, 'day' => 0]);
        $this->assertCount(2, $rows);
        $this->assertSame('1', $rows[1][16]);
        try { $this->workbook(['day' => 1]); $this->fail('Expected no Monday records'); }
        catch (ValidationException $e) { $this->assertStringContainsString('No class routines', $e->getMessage()); }
    }

    public function test_weekly_export_groups_matching_dates_but_preserves_gaps_and_distinct_audiences(): void
    {
        foreach ([3, 4, 5] as $id) DB::table('tblRosterAssignment')->insert([
            'RosterAssignmentID' => $id, 'RosterDate' => '2027-01-10', 'RosterPersonID' => 1, 'SubjectID' => 1,
            'RosterLocationID' => 1, 'DepartmentID' => 1, 'BatchID' => $id === 5 ? 42 : null,
            'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'CrossesMidnight' => 0,
            'Status' => 'Active', 'AssignmentType' => 'Class Duty',
        ]);
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $this->assertCount(4, $rows);
        $this->assertSame('Day', $rows[0][0]);
        $this->assertSame('1', $rows[1][5]);
        $this->assertSame('2026-12-27', $rows[1][20]);
        $this->assertSame('2027-01-10', $rows[1][21]);
        $this->assertSame('3', $rows[1][22]);
        $this->assertSame('1', $rows[1][23]);
        $this->assertSame('1', $rows[1][24]);
        $this->assertTrue(app(RoutineExcelUpdateController::class)->isWeeklyWorkbook($rows));
        try { $this->upload($rows); $this->fail('Weekly workbook must use the Import Routine page'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Workbook headings do not match', $e->getMessage()); }
    }

    public function test_weekly_export_updates_only_existing_dates_through_original_import(): void
    {
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>3,'RosterDate'=>'2027-01-10','RosterPersonID'=>1,'SubjectID'=>1,'RosterLocationID'=>1,'DepartmentID'=>1,'StartTime'=>'09:00:00','EndTime'=>'10:00:00','CrossesMidnight'=>0,'Status'=>'Active','AssignmentType'=>'Class Duty']);
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $rows[1][1] = '11:30'; $rows[1][2] = '12:30';
        $this->importWeekly($rows);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>1, 'RosterDate'=>'2026-12-27', 'StartTime'=>'11:30']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>3, 'RosterDate'=>'2027-01-10', 'StartTime'=>'11:30']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2, 'StartTime'=>'10:00:00']);
        $this->assertDatabaseMissing('tblRosterAssignment', ['RosterDate'=>'2027-01-03']);
        $this->assertSame(3, DB::table('tblRosterAssignment')->count());
    }

    public function test_weekly_import_uses_assignment_ids_after_routine_or_display_data_changes(): void
    {
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $rows[1][5] = '99'; $rows[1][1] = '11:30'; $rows[1][2] = '12:30';
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', 1)->update(['StartTime'=>'08:00:00']);
        $this->importWeekly($rows);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>1, 'SubjectID'=>1, 'StartTime'=>'11:30', 'EndTime'=>'12:30']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2, 'StartTime'=>'10:00:00']);
    }

    public function test_weekly_import_rejects_wrong_scope_even_when_assignment_id_exists(): void
    {
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        try { $this->importWeekly($rows, ['EndDate' => '2027-01-03']); $this->fail('Expected date range rejection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('2027-01-10', $e->getMessage()); $this->assertStringContainsString('2027-01-03', $e->getMessage()); }
        $wrongDepartment = $rows; $wrongDepartment[1][26] = '4';
        try { $this->importWeekly($wrongDepartment); $this->fail('Expected department rejection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Department ID 4', $e->getMessage()); $this->assertStringContainsString('Department ID 1', $e->getMessage()); }
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', 1)->update(['DepartmentID'=>2]);
        try { $this->importWeekly($rows); $this->fail('Expected assignment scope rejection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Assignment ID 1', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2, 'StartTime'=>'10:00:00']);
    }

    public function test_weekly_import_rolls_back_when_new_time_conflicts(): void
    {
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $rows[1][1] = '10:30'; $rows[1][2] = '11:30';
        try { $this->importWeekly($rows); $this->fail('Expected conflict'); }
        catch (ValidationException $e) { $this->assertStringContainsString('conflicts', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>1, 'StartTime'=>'09:00:00']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2, 'StartTime'=>'10:00:00']);
    }

    public function test_weekly_conflict_reports_the_original_excel_row_not_the_expanded_row(): void
    {
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>3,'RosterDate'=>'2027-01-10','RosterPersonID'=>1,'SubjectID'=>1,'RosterLocationID'=>1,'DepartmentID'=>1,'StartTime'=>'09:00:00','EndTime'=>'10:00:00','CrossesMidnight'=>0,'Status'=>'Active','AssignmentType'=>'Class Duty']);
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $rows[2][1] = '09:30'; $rows[2][2] = '10:30';
        try { $this->importWeekly($rows, [], [3 => 10]); $this->fail('Expected conflict'); }
        catch (ValidationException $e) {
            $this->assertStringContainsString('Excel Row 10 (Assignment ID 2)', $e->getMessage());
            $this->assertStringContainsString('Conflicting routine #1', $e->getMessage());
            $this->assertInstanceOf(\App\Support\RoutineConflictException::class, $e);
            $this->assertSame(10, $e->conflicts[0]['candidate']['_line']);
            $this->assertEquals(2, $e->conflicts[0]['candidate']['RosterAssignmentID']);
            $this->assertEquals(1, $e->conflicts[0]['other']['RosterAssignmentID']);
        }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2, 'StartTime'=>'10:00:00']);
    }

    public function test_conflict_details_button_uses_a_private_expiring_report(): void
    {
        $rows = $this->workbook(['to_date'=>'2027-01-10', 'export_format'=>'weekly']);
        $rows[1][1] = '10:30'; $rows[1][2] = '11:30';
        $cache = Cache::store('array');
        Cache::shouldReceive('store')->with('file')->andReturn($cache);
        $path = tempnam(sys_get_temp_dir(), 'conflict-http-');
        try {
            (new \ReflectionMethod(RoutineExcelUpdateController::class, 'writeWorkbook'))->invoke(app(RoutineExcelUpdateController::class), $path, $rows);
            $file = new UploadedFile($path, 'routine.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->actingAs($this->admin)->from(route('roster.assignments.import.create'))->post(route('roster.assignments.import.store'), [
                'DepartmentID'=>1, 'StartDate'=>'2026-12-27', 'EndDate'=>'2027-01-10', 'routine_file'=>$file,
            ])->assertRedirect()->assertSessionHasErrors('routine_file')->assertSessionHas('routine_conflict_token');
            $token = session('routine_conflict_token');
            $this->get(route('roster.assignments.import.conflicts', $token))->assertOk()->assertSee('Routine import: conflict details')->assertSee('Same room')->assertSee('CSE101')->assertSee('Room 1');
            $other = new User(['name'=>'Other', 'role'=>'superadmin']); $other->id = 2;
            $this->actingAs($other)->get(route('roster.assignments.import.conflicts', $token))->assertNotFound();
            $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>1, 'StartTime'=>'09:00:00']);
        } finally { if (is_file($path)) unlink($path); }
    }

    public function test_weekly_update_requires_edit_permission(): void
    {
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $this->admin = new User(['name' => 'Restricted', 'role' => 'employee']);
        $this->admin->permission_overrides = '{"routine.view":true,"routine.upload":true,"routine.edit":false}';
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->importWeekly($rows);
    }

    public function test_weekly_workbook_updates_through_the_existing_http_import_route(): void
    {
        $rows = $this->workbook(['to_date' => '2027-01-10', 'export_format' => 'weekly']);
        $rows[1][1] = '11:30'; $rows[1][2] = '12:30';
        $path = tempnam(sys_get_temp_dir(), 'test-weekly-http-');
        try {
            (new \ReflectionMethod(RoutineExcelUpdateController::class, 'writeWorkbook'))->invoke(app(RoutineExcelUpdateController::class), $path, $rows);
            $file = new UploadedFile($path, 'routine.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $this->actingAs($this->admin)->post(route('roster.assignments.import.store'), [
                'DepartmentID' => 1, 'StartDate' => '2026-12-27', 'EndDate' => '2027-01-10', 'routine_file' => $file,
            ])->assertRedirect(route('roster.assignments.index', ['from_date' => '2026-12-27', 'to_date' => '2027-01-10']));
            $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 1, 'StartTime' => '11:30']);
        } finally { if (is_file($path)) unlink($path); }
    }

    public function test_excel_page_shows_filters_and_replacement_checkbox(): void
    {
        $this->actingAs($this->admin)->get(route('roster.assignments.excel.index'))
            ->assertOk()->assertSee('Delete and replace selected routines')->assertSee('All subjects')->assertSee('All teachers')->assertSee('All days');
    }

    public function test_dated_replacement_deletes_omitted_rows_and_preserves_selected_ids(): void
    {
        $rows = $this->workbook();
        unset($rows[2]); $rows = array_values($rows);
        $rows[1][1] = '10:00'; $rows[1][2] = '11:00';
        $this->upload($rows, ['replace_existing' => 1, 'department_id' => 1, 'from_date' => '2026-12-27', 'to_date' => '2026-12-27']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => 1, 'StartTime' => '10:00']);
        $this->assertDatabaseMissing('tblRosterAssignment', ['RosterAssignmentID' => 2]);
    }

    public function test_dated_replacement_rejects_out_of_scope_rows(): void
    {
        $rows = $this->workbook();
        try { $this->upload($rows, ['replace_existing' => 1, 'department_id' => 1, 'from_date' => '2026-12-27', 'to_date' => '2026-12-27', 'faculty_id' => 1]); $this->fail('Expected scope rejection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('outside the selected replacement filters', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_dated_replacement_does_not_delete_referenced_omitted_rows(): void
    {
        $rows = $this->workbook(); unset($rows[2]); $rows = array_values($rows);
        DB::statement('CREATE TABLE linked_records (id INTEGER PRIMARY KEY, assignment_id INTEGER REFERENCES tblRosterAssignment(RosterAssignmentID) ON DELETE CASCADE)');
        DB::table('linked_records')->insert(['id' => 1, 'assignment_id' => 2]);
        try { $this->upload($rows, ['replace_existing' => 1, 'department_id' => 1, 'from_date' => '2026-12-27', 'to_date' => '2026-12-27']); $this->fail('Expected reference protection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('referenced by linked_records', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_dated_replacement_conflict_leaves_all_original_rows(): void
    {
        $rows = $this->workbook(); unset($rows[2]); $rows = array_values($rows);
        $rows[1][1] = '11:00'; $rows[1][2] = '12:00';
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>3,'RosterDate'=>'2026-12-27','RosterPersonID'=>2,'SubjectID'=>1,'RosterLocationID'=>1,'DepartmentID'=>2,'StartTime'=>'11:00:00','EndTime'=>'12:00:00','CrossesMidnight'=>0,'Status'=>'Active','AssignmentType'=>'Class Duty']);
        try { $this->upload($rows, ['replace_existing' => 1, 'department_id' => 1, 'from_date' => '2026-12-27', 'to_date' => '2026-12-27']); $this->fail('Expected conflict'); }
        catch (ValidationException $e) { $this->assertStringContainsString('conflicts', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>1, 'StartTime'=>'09:00:00']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2, 'StartTime'=>'10:00:00']);
    }

    public function test_replacement_refuses_to_delete_a_makeup_source_even_without_database_foreign_key(): void
    {
        $rows = $this->workbook(); unset($rows[2]); $rows = array_values($rows);
        DB::table('tblRosterAssignment')->insert(['RosterAssignmentID'=>3,'MakeupOfRosterAssignmentID'=>2,'RosterDate'=>'2026-12-28','RosterPersonID'=>2,'SubjectID'=>1,'RosterLocationID'=>1,'DepartmentID'=>1,'StartTime'=>'11:00:00','EndTime'=>'12:00:00','CrossesMidnight'=>0,'Status'=>'Active','AssignmentType'=>'Makeup Class']);
        try { $this->upload($rows, ['replace_existing' => 1, 'department_id' => 1, 'from_date' => '2026-12-27', 'to_date' => '2026-12-27']); $this->fail('Expected makeup reference protection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('linked to makeup classes', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID'=>2]);
    }
}
