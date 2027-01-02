<?php

namespace Tests\Feature;

use App\Http\Controllers\RoutineImportController;
use App\Support\RoutineConflictException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RoutineImportUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        foreach ([
            'CREATE TABLE tblDepartment (DepartmentID INTEGER PRIMARY KEY)',
            'CREATE TABLE tblRosterPerson (RosterPersonID INTEGER PRIMARY KEY, PersonName TEXT, EmployeeCode TEXT, ZKUserID TEXT, Status INTEGER)',
            'CREATE TABLE tblSubjectSection (SubjectSectionID INTEGER PRIMARY KEY, SubjectSectionName TEXT)',
            'CREATE TABLE tblSubject (SubjectID INTEGER PRIMARY KEY, Code TEXT, SubjectSectionID INTEGER, SubjectType TEXT)',
            'CREATE TABLE tblDevice (DeviceID INTEGER PRIMARY KEY, Status INTEGER)',
            'CREATE TABLE tblRosterLocation (RosterLocationID INTEGER PRIMARY KEY, LocationName TEXT, DeviceID INTEGER, Status INTEGER)',
            'CREATE TABLE tblRosterSetting (id INTEGER PRIMARY KEY, EntryEarlyMinutes INTEGER, EntryLateMinutes INTEGER, ExitEarlyMinutes INTEGER, ExitLateMinutes INTEGER)',
            'CREATE TABLE tblRosterAssignment (RosterAssignmentID INTEGER PRIMARY KEY AUTOINCREMENT, MakeupOfRosterAssignmentID INTEGER, RosterSeriesID TEXT, RosterDate TEXT, SeriesStartDate TEXT, SeriesEndDate TEXT, RepeatMode TEXT, Weekdays TEXT, RosterPersonID INTEGER, ProxyPersonID INTEGER, RosterShiftID INTEGER, RosterLocationID INTEGER, DeviceID INTEGER, AssignmentType TEXT, DepartmentID INTEGER, BatchID INTEGER, SubjectID INTEGER, SubjectGroupID INTEGER, AcademicSectionID INTEGER, StartTime TEXT, EndTime TEXT, CrossesMidnight INTEGER, EntryEarlyMinutes INTEGER, EntryLateMinutes INTEGER, ExitEarlyMinutes INTEGER, ExitLateMinutes INTEGER, Status TEXT, Remarks TEXT, created_at TEXT, updated_at TEXT)',
        ] as $sql) DB::statement($sql);
        DB::table('tblDepartment')->insert(['DepartmentID' => 1]);
        DB::table('tblRosterPerson')->insert([['RosterPersonID' => 1, 'PersonName' => 'Teacher One', 'EmployeeCode' => 'T1', 'ZKUserID' => '123', 'Status' => 1], ['RosterPersonID' => 2, 'PersonName' => 'Teacher Two', 'EmployeeCode' => 'T2', 'ZKUserID' => '456', 'Status' => 1], ['RosterPersonID' => 3, 'PersonName' => 'Teacher Three', 'EmployeeCode' => 'T3', 'ZKUserID' => '789', 'Status' => 1]]);
        DB::table('tblSubjectSection')->insert(['SubjectSectionID' => 1, 'SubjectSectionName' => 'A']);
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'Code' => 'CSE101', 'SubjectSectionID' => 1, 'SubjectType' => 'Lab']);
        DB::table('tblDevice')->insert(['DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 1, 'LocationName' => '101', 'DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterSetting')->insert(['id' => 1, 'EntryEarlyMinutes' => 15, 'EntryLateMinutes' => 15, 'ExitEarlyMinutes' => 10, 'ExitLateMinutes' => 15]);
    }

    private function replaceWeekly(string $lines, array $filters = [], bool $canDelete = true): void
    {
        $csv = "Day,In Time,Out Time,Subject Code,Subject Section,Teacher Code,Room Number,Room ID\n".$lines;
        $file = UploadedFile::fake()->createWithContent('routine.csv', $csv);
        $request = Request::create('/', 'POST', array_merge(['replace_existing' => 1, 'department_id' => 1, 'from_date' => '2026-12-21', 'to_date' => '2026-12-21'], $filters), [], ['routine_file' => $file]);
        $request->setUserResolver(fn () => new class($canDelete) {
            public function __construct(private bool $canDelete) {}
            public function hasPermission($key) { return $key !== 'routine.delete' || $this->canDelete; }
        });
        app(\App\Http\Controllers\RoutineExcelUpdateController::class)->upload($request);
    }

    public function test_filtered_replacement_only_deletes_selected_rows_and_imports_new_routine(): void
    {
        $old = $this->oldAssignment();
        $other = $this->oldAssignment(['RosterPersonID' => 2, 'StartTime' => '14:00:00', 'EndTime' => '15:00:00']);
        $this->replaceWeekly("Monday,10:30,11:30,CSE101,A,T1,101,1\n", ['faculty_id' => 1, 'subject_id' => 1, 'day' => 1]);
        $this->assertDatabaseMissing('tblRosterAssignment', ['RosterAssignmentID' => $old]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $other, 'StartTime' => '14:00:00']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '10:30']);
    }

    public function test_replacement_conflict_rolls_back_deleted_routines(): void
    {
        $old = $this->oldAssignment();
        $other = $this->oldAssignment(['DepartmentID' => 2, 'RosterPersonID' => 2, 'StartTime' => '10:30:00', 'EndTime' => '11:30:00']);
        try { $this->replaceWeekly("Monday,10:30,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected conflict'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $old, 'StartTime' => '09:00:00']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $other, 'StartTime' => '10:30:00']);
    }

    public function test_replacement_refuses_to_delete_referenced_routine_even_with_cascade(): void
    {
        $old = $this->oldAssignment();
        DB::statement('CREATE TABLE linked_records (id INTEGER PRIMARY KEY, assignment_id INTEGER REFERENCES tblRosterAssignment(RosterAssignmentID) ON DELETE CASCADE)');
        DB::table('linked_records')->insert(['id' => 1, 'assignment_id' => $old]);
        try { $this->replaceWeekly("Monday,10:30,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected reference protection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('referenced by linked_records', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $old]);
        $this->assertDatabaseHas('linked_records', ['id' => 1, 'assignment_id' => $old]);
    }

    public function test_replacement_rejects_rows_outside_filter_and_requires_delete_permission(): void
    {
        $old = $this->oldAssignment();
        try { $this->replaceWeekly("Monday,10:30,11:30,CSE101,A,T2,101,1\n", ['faculty_id' => 1]); $this->fail('Expected filter rejection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('does not match', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $old]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->replaceWeekly("Monday,10:30,11:30,CSE101,A,T1,101,1\n", [], false);
    }

    public function test_replacement_rejects_weekday_not_in_range_before_deleting(): void
    {
        $old = $this->oldAssignment();
        try { $this->replaceWeekly("Tuesday,10:30,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected weekday rejection'); }
        catch (ValidationException $e) { $this->assertStringContainsString('does not occur in the selected date range', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $old]);
    }

    private function oldAssignment(array $changes = []): int
    {
        return DB::table('tblRosterAssignment')->insertGetId(array_replace(['RosterSeriesID' => 'old-series', 'RosterDate' => '2026-12-21', 'RosterPersonID' => 1, 'ProxyPersonID' => 2, 'RosterLocationID' => 1, 'DeviceID' => 1, 'AssignmentType' => 'Class Duty', 'DepartmentID' => 1, 'SubjectID' => 1, 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'Status' => 'Active', 'Remarks' => 'old'], $changes));
    }

    private function import(string $lines, bool $canEdit = true, string $startDate = '2026-12-21', string $endDate = '2026-12-21'): void
    {
        $csv = "Day,In Time,Out Time,Subject Code,Subject Section,Teacher Code,Room Number,Room ID\n".$lines;
        $file = UploadedFile::fake()->createWithContent('routine.csv', $csv);
        $request = Request::create('/', 'POST', ['DepartmentID' => 1, 'StartDate' => $startDate, 'EndDate' => $endDate], [], ['routine_file' => $file]);
        $request->setUserResolver(fn () => new class($canEdit) {
            public function __construct(private bool $canEdit) {}
            public function hasPermission($key) { return $key !== 'routine.edit' || $this->canEdit; }
        });
        app(RoutineImportController::class)->store($request);
    }

    public function test_different_time_creates_new_classes_without_moving_existing_class(): void
    {
        $id = $this->oldAssignment();
        $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T2,101,1\n");
        $this->assertSame(3, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterAssignmentID' => $id, 'RosterPersonID' => 1, 'StartTime' => '09:00:00', 'EndTime' => '10:00:00', 'ProxyPersonID' => 2, 'RosterSeriesID' => 'old-series', 'Remarks' => 'old']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '10:30', 'RosterLocationID' => 1]);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 2, 'StartTime' => '10:30', 'RosterLocationID' => 1]);
    }

    public function test_reimport_does_not_create_duplicates(): void
    {
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n");
        $id = DB::table('tblRosterAssignment')->value('RosterAssignmentID');
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n");
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
        $this->assertSame($id, DB::table('tblRosterAssignment')->value('RosterAssignmentID'));
    }

    public function test_ambiguous_existing_matches_abort_the_whole_import(): void
    {
        $this->oldAssignment();
        $this->oldAssignment();
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\n"); $this->fail('Expected ambiguity'); }
        catch (ValidationException $e) { $this->assertStringContainsString('multiple existing classes', $e->getMessage()); }
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00:00']);
    }

    public function test_exact_reimport_is_unchanged_and_does_not_require_edit_permission(): void
    {
        $this->oldAssignment();
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n", false);
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00:00', 'Remarks' => 'old']);
    }

    public function test_existing_different_batch_is_not_overwritten(): void
    {
        $this->oldAssignment(['BatchID' => 55]);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n"); $this->fail('Expected conflicting audience'); }
        catch (ValidationException $e) { $this->assertStringContainsString('different department, batch, section or group', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['BatchID' => 55, 'StartTime' => '09:00:00']);
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_new_class_can_be_imported_without_edit_permission(): void
    {
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n", false);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00']);
    }

    public function test_same_teacher_subject_room_on_same_day_at_distinct_times_is_allowed_and_idempotent(): void
    {
        $lines = "Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T1,101,1\n";
        $this->import($lines);
        $this->import($lines);
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '10:30']);
    }

    public function test_update_cannot_collide_with_another_batch(): void
    {
        $this->oldAssignment();
        $this->oldAssignment(['BatchID' => 55, 'StartTime' => '10:30:00', 'EndTime' => '11:30:00']);
        try { $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected conflicting audience'); }
        catch (ValidationException $e) { $this->assertStringContainsString('different department, batch, section or group', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['BatchID' => null, 'StartTime' => '09:00:00']);
    }

    public function test_same_teacher_subject_and_time_in_two_rooms_is_rejected(): void
    {
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 2, 'LocationName' => '102', 'DeviceID' => 1, 'Status' => 1]);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T1,102,2\n"); $this->fail('Expected conflicting rows'); }
        catch (ValidationException $e) { $this->assertStringContainsString('repeated at the same time', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_teachers_can_share_the_same_lab_slot(): void
    {
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_teachers_can_share_the_same_theory_class(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => 'Theory']);
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_teachers_can_share_when_subject_type_is_empty(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => null]);
        $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_teacher_sunday_class_imports_for_the_users_date_range_even_if_theory(): void
    {
        DB::table('tblSubject')->where('SubjectID', 1)->update(['SubjectType' => 'Theory']);
        $this->import("Sunday,13:00,15:00,CSE101,A,T1,101,1\nSunday,13:00,15:00,CSE101,A,T2,101,1\n", true, '2026-10-04', '2027-02-10');
        $this->assertSame(38, DB::table('tblRosterAssignment')->count());
        $this->assertSame(2, DB::table('tblRosterAssignment')->where('RosterDate', '2026-10-04')->count());
    }

    public function test_third_lab_teacher_is_rejected(): void
    {
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T2,101,1\nMonday,09:00,10:00,CSE101,A,T3,101,1\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_conflicting_existing_room_is_rejected(): void
    {
        $this->oldAssignment();
        DB::table('tblSubject')->insert(['SubjectID' => 2, 'Code' => 'CSE102', 'SubjectSectionID' => 1, 'SubjectType' => 'Lab']);
        try { $this->import("Monday,09:30,10:30,CSE102,A,T2,101,1\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_import_collects_conflicts_across_dates_and_workbook_rows_without_saving(): void
    {
        $this->oldAssignment();
        $this->oldAssignment(['RosterDate'=>'2026-12-28']);
        DB::table('tblSubject')->insert(['SubjectID'=>2, 'Code'=>'CSE102', 'SubjectSectionID'=>1, 'SubjectType'=>'Lab']);
        try {
            $this->import("Monday,09:15,09:45,CSE102,A,T2,101,1\nMonday,09:30,10:30,CSE102,A,T3,101,1\n", true, '2026-12-21', '2026-12-28');
            $this->fail('Expected conflicts');
        } catch (RoutineConflictException $e) {
            $this->assertGreaterThanOrEqual(8, $e->totalConflicts);
            $this->assertSame(['2026-12-21', '2026-12-28'], collect($e->conflicts)->pluck('candidate.RosterDate')->unique()->sort()->values()->all());
            $this->assertContains(2, array_column(array_column($e->conflicts, 'candidate'), '_line'));
            $this->assertContains(3, array_column(array_column($e->conflicts, 'candidate'), '_line'));
            $this->assertTrue(collect($e->conflicts)->contains(fn ($item) => in_array('Same room', $item['reasons'], true) && !empty($item['other']['RosterAssignmentID'])));
            $this->assertTrue(collect($e->conflicts)->contains(fn ($item) => !empty($item['other']['_line'])));
        }
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
    }

    public function test_standard_import_flashes_a_private_conflict_report_token(): void
    {
        $this->oldAssignment();
        DB::table('tblSubject')->insert(['SubjectID'=>2, 'Code'=>'CSE102', 'SubjectSectionID'=>1, 'SubjectType'=>'Lab']);
        $cache = Cache::store('array');
        Cache::shouldReceive('store')->with('file')->andReturn($cache);
        $file = UploadedFile::fake()->createWithContent('routine.csv', "Day,In Time,Out Time,Subject Code,Subject Section,Teacher Code,Room Number,Room ID\nMonday,09:15,09:45,CSE102,A,T2,101,1\n");
        $request = Request::create('/', 'POST', ['DepartmentID'=>1, 'StartDate'=>'2026-12-21', 'EndDate'=>'2026-12-21'], [], ['routine_file'=>$file]);
        $actor = new User(['name'=>'Admin', 'role'=>'superadmin']); $actor->id = 11;
        $request->setUserResolver(fn () => $actor);
        $request->setLaravelSession($this->app['session.store']);
        try { app(RoutineImportController::class)->store($request); $this->fail('Expected conflict'); }
        catch (RoutineConflictException $e) {
            $token = $request->session()->get('routine_conflict_token');
            $this->assertNotEmpty($token);
            $report = $cache->get('routine-import-conflicts:'.$token);
            $this->assertSame('11', $report['user_id']);
            $this->assertSame($e->totalConflicts, $report['total']);
        }
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_different_time_does_not_silently_move_existing_lab_teachers(): void
    {
        $this->oldAssignment();
        $this->oldAssignment(['RosterPersonID' => 2, 'ProxyPersonID' => null, 'RosterSeriesID' => 'other-series']);
        $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\nMonday,10:30,11:30,CSE101,A,T2,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->where('StartTime', '10:30')->count());
        $this->assertSame(2, DB::table('tblRosterAssignment')->where('StartTime', '09:00:00')->count());
    }

    public function test_existing_class_room_is_not_overridden_by_import(): void
    {
        $this->oldAssignment();
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 2, 'LocationName' => '102', 'DeviceID' => 1, 'Status' => 1]);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,102,2\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'RosterLocationID' => 1, 'StartTime' => '09:00:00']);
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_overlapping_times_for_same_teacher_are_rejected_atomically(): void
    {
        try { $this->import("Monday,09:00,10:30,CSE101,A,T1,101,1\nMonday,10:00,11:30,CSE101,A,T1,101,1\n"); $this->fail('Expected locked slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_classes_with_one_existing_match_work_in_either_order(): void
    {
        $this->oldAssignment();
        $this->import("Monday,10:30,11:30,CSE101,A,T1,101,1\nMonday,09:00,10:00,CSE101,A,T1,101,1\n");
        $this->assertSame(2, DB::table('tblRosterAssignment')->count());
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '09:00:00', 'Remarks' => 'old']);
        $this->assertDatabaseHas('tblRosterAssignment', ['RosterPersonID' => 1, 'StartTime' => '10:30']);
    }

    public function test_overlapping_seconds_are_not_treated_as_an_exact_match(): void
    {
        $this->oldAssignment(['StartTime' => '09:00:30']);
        try { $this->import("Monday,09:00,10:00,CSE101,A,T1,101,1\n"); $this->fail('Expected overlapping slot'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertDatabaseHas('tblRosterAssignment', ['StartTime' => '09:00:30']);
        $this->assertSame(1, DB::table('tblRosterAssignment')->count());
    }

    public function test_two_non_overlapping_shared_labs_import_throughout_the_requested_date_range(): void
    {
        $lines = "Tuesday,09:00,12:00,CSE101,A,T1,101,1\nTuesday,09:00,12:00,CSE101,A,T2,101,1\nTuesday,12:01,15:00,CSE101,A,T1,101,1\nTuesday,12:01,15:00,CSE101,A,T3,101,1\n";
        $this->import($lines, true, '2026-10-04', '2027-02-10');
        $this->assertSame(76, DB::table('tblRosterAssignment')->count());
        $this->import($lines, true, '2026-10-04', '2027-02-10');
        $this->assertSame(76, DB::table('tblRosterAssignment')->count());
        $this->assertSame(4, DB::table('tblRosterAssignment')->where('RosterDate', '2026-10-06')->count());
    }

    public function test_different_subjects_in_the_same_room_and_time_remain_a_conflict(): void
    {
        DB::table('tblSubject')->insert(['SubjectID' => 2, 'Code' => 'CSE102', 'SubjectSectionID' => 1, 'SubjectType' => 'Lab']);
        try { $this->import("Monday,09:00,12:00,CSE101,A,T1,101,1\nMonday,09:00,12:00,CSE102,A,T2,101,1\n"); $this->fail('Expected room conflict'); }
        catch (ValidationException $e) { $this->assertStringContainsString('Time slot is locked', $e->getMessage()); }
        $this->assertSame(0, DB::table('tblRosterAssignment')->count());
    }
}
