<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\MakeupImportTemplate;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use ZipArchive;

class MakeupClassImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('email'); $t->string('password'); $t->string('role'); $t->unsignedBigInteger('RosterPersonID')->nullable(); $t->unsignedBigInteger('access_role_id')->nullable(); $t->text('permission_overrides')->nullable(); $t->timestamps(); });
        Schema::create('tblRosterPerson', function (Blueprint $t) { $t->id('RosterPersonID'); $t->string('PersonName'); $t->string('EmployeeCode')->nullable(); $t->string('CampusRole'); $t->boolean('Status'); $t->unsignedBigInteger('SourceTeacherID')->nullable(); });
        Schema::create('tblDepartment', function (Blueprint $t) { $t->id('DepartmentID'); $t->string('DepartmentName'); });
        Schema::create('tblBatch', function (Blueprint $t) { $t->id('BatchID'); $t->string('BatchName'); $t->unsignedBigInteger('DepartmentID'); $t->boolean('Status'); });
        Schema::create('tblAcademicSection', function (Blueprint $t) { $t->id('AcademicSectionID'); $t->string('AcademicSectionName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblSubjectGroup', function (Blueprint $t) { $t->id('SubjectGroupID'); $t->string('SubjectGroupName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->boolean('Status'); });
        Schema::create('tblSubjectSection', function (Blueprint $t) { $t->id('SubjectSectionID'); $t->string('SubjectSectionName'); });
        Schema::create('tblSubject', function (Blueprint $t) { $t->id('SubjectID'); $t->string('Code'); $t->string('SubjectName'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('SubjectSectionID')->nullable(); });
        Schema::create('tblDevice', function (Blueprint $t) { $t->id('DeviceID'); $t->boolean('Status'); });
        Schema::create('tblRosterLocation', function (Blueprint $t) { $t->id('RosterLocationID'); $t->string('LocationName'); $t->unsignedBigInteger('DeviceID')->nullable(); $t->boolean('Status'); });
        Schema::create('tblRosterSetting', function (Blueprint $t) { $t->id(); $t->integer('EntryEarlyMinutes'); $t->integer('EntryLateMinutes'); $t->integer('ExitEarlyMinutes'); $t->integer('ExitLateMinutes'); });
        Schema::create('tblRosterAssignment', function (Blueprint $t) { $t->id('RosterAssignmentID'); $t->date('RosterDate'); $t->unsignedBigInteger('RosterPersonID'); $t->unsignedBigInteger('DepartmentID'); $t->unsignedBigInteger('BatchID'); $t->unsignedBigInteger('SubjectID'); $t->unsignedBigInteger('AcademicSectionID')->nullable(); $t->unsignedBigInteger('SubjectGroupID')->nullable(); $t->unsignedBigInteger('RosterLocationID'); $t->unsignedBigInteger('DeviceID'); $t->string('AssignmentType'); $t->time('StartTime'); $t->time('EndTime'); $t->boolean('CrossesMidnight'); $t->integer('EntryEarlyMinutes'); $t->integer('EntryLateMinutes'); $t->integer('ExitEarlyMinutes'); $t->integer('ExitLateMinutes'); $t->string('Status'); $t->string('Remarks')->nullable(); $t->timestamps(); });
        Schema::create('activity_logs', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->string('user_name')->nullable(); $t->string('module'); $t->string('action'); $t->string('status'); $t->string('description'); $t->string('record_id')->nullable(); $t->text('before_data')->nullable(); $t->text('after_data')->nullable(); $t->string('ip_address')->nullable(); $t->timestamp('created_at'); });
        DB::table('tblRosterPerson')->insert([['RosterPersonID' => 1, 'PersonName' => 'Teacher One', 'EmployeeCode' => '00123', 'CampusRole' => 'Faculty', 'Status' => 1], ['RosterPersonID' => 2, 'PersonName' => 'Teacher Two', 'EmployeeCode' => 'T-2', 'CampusRole' => 'Faculty', 'Status' => 1]]);
        DB::table('tblDepartment')->insert(['DepartmentID' => 1, 'DepartmentName' => 'CSE']);
        DB::table('tblBatch')->insert(['BatchID' => 1, 'BatchName' => 'Batch 1', 'DepartmentID' => 1, 'Status' => 1]);
        DB::table('tblAcademicSection')->insert(['AcademicSectionID' => 1, 'AcademicSectionName' => 'A', 'DepartmentID' => 1, 'BatchID' => 1, 'Status' => 1]);
        DB::table('tblSubjectGroup')->insert(['SubjectGroupID' => 1, 'SubjectGroupName' => 'G1', 'DepartmentID' => 1, 'BatchID' => 1, 'Status' => 1]);
        DB::table('tblSubjectSection')->insert(['SubjectSectionID' => 1, 'SubjectSectionName' => 'A']);
        DB::table('tblSubject')->insert(['SubjectID' => 1, 'Code' => 'CSE101', 'SubjectName' => 'Programming', 'DepartmentID' => 1, 'SubjectSectionID' => 1]);
        DB::table('tblDevice')->insert(['DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterLocation')->insert(['RosterLocationID' => 1, 'LocationName' => 'Room 1', 'DeviceID' => 1, 'Status' => 1]);
        DB::table('tblRosterSetting')->insert(['id' => 1, 'EntryEarlyMinutes' => 15, 'EntryLateMinutes' => 10, 'ExitEarlyMinutes' => 10, 'ExitLateMinutes' => 15]);
    }

    private function actor(array $permissions): User
    {
        return User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'employee', 'permission_overrides' => json_encode($permissions)]);
    }

    private function upload(string $content): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('makeup.csv', $content);
    }

    private function header(): string
    {
        return implode(',', MakeupImportTemplate::HEADERS)."\n";
    }

    public function test_csv_import_saves_each_class_with_scoped_section_and_group(): void
    {
        $actor = $this->actor(['makeup.add' => true]);
        $csv = $this->header()."2026-11-30,00123,1,1,1,1,1,09:00,10:00,1,First\n2026-11-30,T-2,1,1,1,,,10:00,11:00,1,Second\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($csv)])->assertRedirect(route('makeup-classes.import.create'))->assertSessionHas('success');
        $this->assertDatabaseCount('tblRosterAssignment', 2);
        $this->assertDatabaseHas('tblRosterAssignment', ['AssignmentType' => 'Makeup Class', 'RosterPersonID' => 1, 'AcademicSectionID' => 1, 'SubjectGroupID' => 1, 'DeviceID' => 1]);
        $this->assertDatabaseHas('activity_logs', ['user_id' => $actor->id, 'module' => 'Makeup class', 'action' => 'Upload', 'status' => 'Successful']);
    }

    public function test_invalid_scope_or_overlap_rolls_back_the_entire_import(): void
    {
        $actor = $this->actor(['makeup.add' => true]);
        $invalid = $this->header()."2026-11-30,00123,1,1,1,1,1,09:00,10:00,1,\n2026-11-30,T-2,1,1,1,,99,10:00,11:00,1,\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($invalid)])->assertSessionHasErrors('makeup_file');
        $this->assertDatabaseCount('tblRosterAssignment', 0);
        $overlap = $this->header()."2026-11-30,00123,1,1,1,,,09:00,10:00,1,\n2026-11-30,T-2,1,1,1,,,09:30,10:30,1,\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($overlap)])->assertSessionHasErrors('makeup_file');
        $this->assertDatabaseCount('tblRosterAssignment', 0);
    }

    public function test_upload_requires_makeup_add_permission(): void
    {
        $actor = $this->actor(['makeup.view' => true]);
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($this->header())])->assertForbidden();
        $this->actingAs($actor)->get(route('makeup-classes.import.template'))->assertForbidden();
    }

    public function test_existing_class_conflict_preserves_existing_data_and_rejects_the_whole_file(): void
    {
        $actor = $this->actor(['makeup.add' => true]);
        $existing = $this->header()."2026-11-30,00123,1,1,1,,,09:00,10:00,1,Existing\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($existing)])->assertSessionHas('success');

        $new = $this->header()."2026-11-30,T-2,1,1,1,,,10:00,11:00,1,Valid\n2026-11-30,T-2,1,1,1,,,09:30,10:00,1,Conflict\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($new)])->assertSessionHasErrors('makeup_file');
        $this->assertDatabaseCount('tblRosterAssignment', 1);
        $this->assertDatabaseHas('tblRosterAssignment', ['Remarks' => 'Existing']);
    }

    public function test_makeup_report_filters_and_exports_only_matching_classes(): void
    {
        $actor = $this->actor(['makeup.add' => true, 'report.view' => true, 'report.download' => true]);
        $csv = $this->header()."2026-11-30,00123,1,1,1,1,1,09:00,10:00,1,=formula\n2026-12-01,T-2,1,1,1,,,10:00,11:00,1,Other\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($csv)])->assertSessionHas('success');
        $filters = ['from_date' => '2026-11-30', 'to_date' => '2026-11-30', 'RosterPersonID' => 1, 'DepartmentID' => 1, 'BatchID' => 1, 'SubjectGroupID' => 1];
        $this->get(route('reports.makeup-classes', $filters))->assertOk()->assertSee('Teacher One')->assertSee('=formula')->assertDontSee('Other');
        $download = $this->get(route('reports.makeup-classes.csv', $filters))->assertOk()->streamedContent();
        $this->assertStringContainsString('Teacher One', $download);
        $this->assertStringContainsString("'=formula", $download);
        $this->assertStringNotContainsString('Other', $download);
        $this->get(route('reports.makeup-classes', ['to_date' => '2026-11-30']))->assertOk();
    }

    public function test_makeup_report_download_requires_download_permission(): void
    {
        $actor = $this->actor(['report.view' => true]);
        $this->actingAs($actor)->get(route('reports.makeup-classes'))->assertOk();
        $this->get(route('reports.makeup-classes.csv'))->assertForbidden();
        $this->get(route('reports.makeup-classes.pdf'))->assertForbidden();
    }

    public function test_makeup_pdf_uses_the_same_subject_and_room_filters_as_the_page(): void
    {
        $actor = $this->actor(['makeup.add' => true, 'report.view' => true, 'report.download' => true]);
        $csv = $this->header()."2026-11-30,00123,1,1,1,1,1,09:00,10:00,1,Selected\n2026-12-01,T-2,1,1,1,,,10:00,11:00,1,Other\n";
        $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $this->upload($csv)])->assertSessionHas('success');
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
        $pdf->shouldReceive('download')->once()->with('makeup-class-report.pdf')->andReturn(response('pdf'));
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadView')->once()->withArgs(function ($view, $data) {
            $this->assertSame('reports.makeup-classes-pdf', $view);
            $this->assertCount(1, $data['records']);
            $this->assertSame('Selected', $data['records']->first()->Remarks);
            return true;
        })->andReturn($pdf);
        $filters = ['RosterPersonID'=>1, 'DepartmentID'=>1, 'SubjectID'=>1, 'RosterLocationID'=>1];
        $this->get(route('reports.makeup-classes', $filters))->assertOk()->assertSee('Selected')->assertDontSee('Other');
        $this->get(route('reports.makeup-classes.pdf', $filters))->assertOk()->assertSee('pdf');
    }

    public function test_roster_report_and_pdf_identify_regular_and_makeup_classes(): void
    {
        $this->actingAs($this->actor(['report.view' => true]));
        $base = ['RosterDate' => '2026-11-30', 'PersonName' => 'Teacher One', 'RoleName' => 'Faculty', 'SubjectName' => 'Programming', 'SubjectCode' => 'CSE101', 'AcademicDepartmentName' => 'CSE', 'BatchName' => 'Batch 1', 'AcademicSession' => '2026', 'AcademicSemester' => '1', 'ActualPerson' => null, 'ProxyPersonName' => null, 'LocationName' => 'Room 1', 'DeviceName' => 'Device', 'Start' => '09:00 AM', 'End' => '10:00 AM', 'CheckIn' => null, 'CheckOut' => null, 'Status' => 'Absent', 'LateMinutes' => null, 'EarlyOutMinutes' => null, 'ShortMinutes' => 60];
        $rows = collect([$base + ['AssignmentType' => 'Class Duty'], $base + ['AssignmentType' => 'Makeup Class'], $base + ['AssignmentType' => 'Exam Duty']]);
        $data = ['rows' => $rows, 'summary' => collect(), 'fromDate' => '2026-11-30', 'toDate' => '2026-11-30', 'people' => collect(), 'personIds' => collect([1]), 'selectedPeople' => collect(), 'errors' => new \Illuminate\Support\ViewErrorBag()];
        foreach (['roster.reports.index', 'roster.reports.pdf'] as $view) {
            $html = view($view, $data)->render();
            $this->assertStringContainsString('Class type', $html);
            $this->assertStringContainsString('General Routine', $html);
            $this->assertStringContainsString('Makeup Class', $html);
            $this->assertStringContainsString('Exam Duty', $html);
        }
        $this->assertSame('Rescheduled Class', \App\Support\ClassTypeLabel::forAssignment('Rescheduled Class'));
    }

    public function test_room_report_and_pdf_show_grace_adjusted_status_without_punch_times(): void
    {
        $this->actingAs($this->actor(['report.view' => true, 'report.export' => true]));
        $row = ['RosterDate' => '2026-11-30', 'PersonName' => 'Teacher One', 'RoleName' => 'Faculty', 'SubjectName' => 'Programming', 'SubjectCode' => 'CSE101', 'SubjectSection' => '', 'AcademicDepartmentName' => 'CSE', 'BatchName' => null, 'AcademicSession' => null, 'AcademicSemester' => null, 'ActualPerson' => 'Teacher One', 'LocationName' => 'Room 1', 'Start' => '09:00 AM', 'End' => '10:00 AM', 'CheckIn' => '09:05 AM', 'CheckOut' => '09:45 AM', 'Status' => 'Present', 'LateMinutes' => null, 'EarlyOutMinutes' => 4.5, 'LateByMinutes' => 5, 'EarlyByMinutes' => 14.5, 'ShortMinutes' => 20, 'AssignmentType' => 'Class Duty'];
        $location = (object) ['RosterLocationID' => 1, 'LocationName' => 'Room 1', 'Status' => 1];
        foreach ([['Present', 4.5], ['Present', null], ['Absent', null]] as [$status, $early]) {
            $row['Status'] = $status;
            $row['EarlyOutMinutes'] = $early;
            $matrix = collect([['Date' => '2026-11-30', 'Start' => '09:00 AM', 'End' => '10:00 AM', 'rooms' => [1 => [$row]]]]);
            $data = ['matrix' => $matrix, 'selectedLocations' => collect([$location]), 'locations' => collect([$location]), 'locationIds' => collect([1]), 'fromDate' => '2026-11-30', 'toDate' => '2026-11-30', 'title' => 'Room attendance', 'subtitle' => 'Period', 'errors' => new \Illuminate\Support\ViewErrorBag()];
            foreach (['roster.reports.location', 'roster.reports.room-matrix-pdf'] as $view) {
                $html = view($view, $data)->render();
                $this->assertStringNotContainsString('In: 09:05', $html);
                $this->assertStringNotContainsString('Out: 09:45', $html);
                $this->assertStringNotContainsString('min short', $html);
                if ($early !== null) {
                    $this->assertStringContainsString('<strong>Present</strong>', $html);
                    $this->assertStringNotContainsString('Late By:', $html);
                    $this->assertStringContainsString('Early Out: 4.50 min', $html);
                } else {
                    $this->assertStringContainsString('<strong>'.$status.'</strong>', $html);
                    $this->assertStringNotContainsString('Late By:', $html);
                }
            }
        }
        $row['Status'] = 'Present';
        $row['LateMinutes'] = 2.5;
        $html = view('roster.reports.room-attendance-status', ['row' => $row])->render();
        $this->assertStringContainsString('Late By: 2.50 min', $html);
    }

    public function test_roster_form_allows_no_employee_and_shows_pdf_export(): void
    {
        $this->actingAs($this->actor(['report.view'=>true, 'report.download'=>true]));
        $html = view('roster.reports.index', ['rows'=>collect(), 'summary'=>collect(), 'fromDate'=>'2026-11-30', 'toDate'=>'2026-11-30', 'people'=>collect(), 'personIds'=>collect(), 'errors'=>new \Illuminate\Support\ViewErrorBag()])->render();
        $document = new \DOMDocument(); @$document->loadHTML($html);
        $select = (new \DOMXPath($document))->query('//*[@id="roster-employees"]')->item(0);
        $this->assertFalse($select->hasAttribute('required'));
        $this->assertStringContainsString('Export PDF', $html);
        $this->assertStringContainsString('Leave empty for all faculty and employees', $html);
    }

    public function test_generated_excel_template_and_excel_date_time_values_import(): void
    {
        $actor = $this->actor(['makeup.add' => true]);
        $path = tempnam(sys_get_temp_dir(), 'makeup-test-');
        try {
            app(MakeupImportTemplate::class)->write($path);
            $zip = new ZipArchive();
            $this->assertTrue($zip->open($path) === true);
            $this->assertStringContainsString('Teacher One', $zip->getFromName('xl/worksheets/sheet2.xml'));
            $this->assertStringContainsString('00123 | Teacher One', $zip->getFromName('xl/worksheets/sheet2.xml'));
            $this->assertStringContainsString('1 | CSE', $zip->getFromName('xl/worksheets/sheet3.xml'));
            $this->assertStringContainsString('DepartmentChoices', $zip->getFromName('xl/workbook.xml'));
            $header = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('sqref="D2:D1001"', $header);
            $this->assertStringContainsString('<formula1>DepartmentChoices</formula1>', $header);
            $this->assertStringContainsString('MATCH(D2,', $header);
            $serial = (int) Carbon::parse('1899-12-30', 'UTC')->diffInDays(Carbon::parse('2026-11-30', 'UTC'));
            // The selected values work even when Excel has not saved formula caches.
            $row = '<row r="7"><c r="A7"><v>'.$serial.'</v></c><c r="B7" t="inlineStr"><is><t>00123 | Teacher One</t></is></c><c r="D7" t="inlineStr"><is><t>1 | CSE</t></is></c><c r="F7" t="inlineStr"><is><t>1 | Batch 1 — 1</t></is></c><c r="H7" t="inlineStr"><is><t>1 | CSE101 — Programming — A — 1</t></is></c><c r="N7"><v>0.375</v></c><c r="O7"><v>0.4166666666666667</v></c><c r="P7" t="inlineStr"><is><t>1 | Room 1</t></is></c></row>';
            $zip->addFromString('xl/worksheets/sheet1.xml', preg_replace('/<row r="7">.*?<\/row>/', $row, $header, 1));
            $zip->close();
            $file = UploadedFile::fake()->createWithContent('makeup.xlsx', file_get_contents($path));
            $this->actingAs($actor)->post(route('makeup-classes.import.store'), ['makeup_file' => $file])->assertSessionHas('success');
            $this->assertDatabaseHas('tblRosterAssignment', ['RosterDate' => '2026-11-30', 'StartTime' => '09:00', 'EndTime' => '10:00', 'RosterPersonID' => 1]);
        } finally { if ($path && is_file($path)) unlink($path); }
    }
}
