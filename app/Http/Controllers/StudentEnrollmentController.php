<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentEnrollmentController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'department_id' => ['nullable', 'integer'], 'batch_id' => ['nullable', 'integer'], 'student_id' => ['nullable', 'integer', 'exists:students,id'], 'enrollment_type' => ['nullable', Rule::in(['Regular', 'Retake', 'Recourse'])]]);
        $selectedStudent = !empty($input['student_id']) ? DB::table('students as s')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')->join('tblDepartment as d', 'd.DepartmentID', '=', 's.department_id')->join('tblBatch as b', 'b.BatchID', '=', 's.batch_id')->where('s.id', $input['student_id'])->first(['s.id', 's.student_id', 'p.PersonName', 'd.DepartmentName', 'b.BatchName']) : null;
        $records = DB::table('student_subject_enrollments as e')
            ->join('students as s', 's.id', '=', 'e.student_id')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')
            ->join('tblSubject as sub', 'sub.SubjectID', '=', 'e.subject_id')->leftJoin('tblSubjectSection as ts', 'ts.SubjectSectionID', '=', 'sub.SubjectSectionID')
            ->join('tblDepartment as d', 'd.DepartmentID', '=', 'e.department_id')->join('tblBatch as b', 'b.BatchID', '=', 'e.batch_id')
            ->leftJoin('tblAcademicSection as sec', 'sec.AcademicSectionID', '=', 'e.section_id')->leftJoin('tblSubjectGroup as g', 'g.SubjectGroupID', '=', 'e.group_id')
            ->when(!empty($input['search']), fn ($q) => $q->where(fn ($q) => $q->where('p.PersonName', 'like', '%'.$input['search'].'%')->orWhere('s.student_id', 'like', '%'.$input['search'].'%')->orWhere('sub.Code', 'like', '%'.$input['search'].'%')->orWhere('sub.SubjectName', 'like', '%'.$input['search'].'%')))
            ->when(!empty($input['department_id']), fn ($q) => $q->where('e.department_id', $input['department_id']))
            ->when(!empty($input['batch_id']), fn ($q) => $q->where('e.batch_id', $input['batch_id']))
            ->when(!empty($input['student_id']), fn ($q) => $q->where('e.student_id', $input['student_id']))
            ->when(!empty($input['enrollment_type']), fn ($q) => $q->where('e.enrollment_type', $input['enrollment_type']))
            ->select('e.*', 's.student_id as student_number', 'p.PersonName', 'sub.Code', 'sub.SubjectName', 'ts.SubjectSectionName', 'd.DepartmentName', 'b.BatchName', 'sec.AcademicSectionName', 'g.SubjectGroupName')
            ->orderByDesc('e.start_date')->orderByDesc('e.id')->paginate(30)->withQueryString();
        return view('student-enrollments.index', $this->options() + compact('records', 'selectedStudent'));
    }

    public function create(Request $request) { return view('student-enrollments.form', $this->options() + ['item' => null, 'selectedStudent' => $request->query('student_id')]); }
    public function bulkCreate() { return view('student-enrollments.bulk', $this->options()); }
    public function edit(int $id)
    {
        $item = DB::table('student_subject_enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')->join('tblSubject as sub', 'sub.SubjectID', '=', 'e.subject_id')->select('e.*', 's.student_id as student_number', 'p.PersonName', 'sub.Code', 'sub.SubjectName')->where('e.id', $id)->firstOrFail();
        return view('student-enrollments.form', $this->options() + ['item' => $item, 'selectedStudent' => null]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request, true);
        $id = DB::transaction(function () use ($data) {
            $student = DB::table('students as s')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')->where('s.id', $data['student_id'])->select('s.*', 'p.Status')->lockForUpdate()->firstOrFail();
            if (!$student->Status) throw ValidationException::withMessages(['student_id' => 'Select an active student.']);
            if ($data['enrollment_type'] === 'Regular' && ((int) $student->department_id !== (int) $data['department_id'] || (int) $student->batch_id !== (int) $data['batch_id'] || (int) $student->section_id !== (int) ($data['section_id'] ?? null) || (int) $student->group_id !== (int) ($data['group_id'] ?? null))) {
                throw ValidationException::withMessages(['batch_id' => 'A regular enrollment must use the student’s department, batch, section and group.']);
            }
            $this->assertNoOverlaps([$student->id], $data);
            return DB::table('student_subject_enrollments')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        });
        $request->attributes->set('activity_record_id', $id);
        return redirect()->route($request->user()->hasPermission('student.view') ? 'student-enrollments.index' : 'student-enrollments.create')->with('success', 'Subject enrollment added.');
    }

    public function update(Request $request, int $id)
    {
        $dates = $request->validate(['start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'], 'remarks' => ['nullable', 'string', 'max:255']]);
        DB::transaction(function () use ($id, $dates) {
            $item = DB::table('student_subject_enrollments')->where('id', $id)->firstOrFail();
            DB::table('students')->where('id', $item->student_id)->lockForUpdate()->firstOrFail();
            $this->assertNoOverlaps([$item->student_id], $dates + ['subject_id' => $item->subject_id, 'department_id' => $item->department_id], $id);
            DB::table('student_subject_enrollments')->where('id', $id)->update($dates + ['end_date' => null, 'remarks' => null, 'updated_at' => now()]);
        });
        return redirect()->route(request()->user()->hasPermission('student.view') ? 'student-enrollments.index' : 'student-enrollments.edit', request()->user()->hasPermission('student.view') ? [] : [$id])->with('success', 'Enrollment dates updated.');
    }

    public function bulkStore(Request $request)
    {
        $data = $this->validateData($request, false);
        $count = DB::transaction(function () use ($data) {
            $query = DB::table('students as s')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')->where('p.Status', 1)->where('s.department_id', $data['department_id'])->where('s.batch_id', $data['batch_id']);
            if (!empty($data['section_id'])) $query->where('s.section_id', $data['section_id']);
            if (!empty($data['group_id'])) $query->where('s.group_id', $data['group_id']);
            $students = $query->orderBy('s.id')->select('s.id', 's.section_id', 's.group_id')->lockForUpdate()->get();
            if ($students->isEmpty()) throw ValidationException::withMessages(['batch_id' => 'No active students match the selected filters.']);
            $this->assertNoOverlaps($students->pluck('id')->all(), $data);
            $now = now(); $rows = [];
            foreach ($students as $student) $rows[] = ['student_id' => $student->id, 'subject_id' => $data['subject_id'], 'department_id' => $data['department_id'], 'batch_id' => $data['batch_id'], 'section_id' => $student->section_id, 'group_id' => $student->group_id, 'enrollment_type' => 'Regular', 'start_date' => $data['start_date'], 'end_date' => $data['end_date'] ?? null, 'remarks' => $data['remarks'] ?? null, 'created_at' => $now, 'updated_at' => $now];
            foreach (array_chunk($rows, 250) as $chunk) DB::table('student_subject_enrollments')->insert($chunk);
            return count($rows);
        });
        $request->attributes->set('activity_after', $data + ['student_count' => $count, 'enrollment_type' => 'Regular']);
        return redirect()->route($request->user()->hasPermission('student.view') ? 'student-enrollments.index' : 'student-enrollments.bulk.create')->with('success', $count.' students enrolled.');
    }

    private function validateData(Request $request, bool $single): array
    {
        $rules = [
            'department_id' => ['required', 'integer', Rule::exists('tblDepartment', 'DepartmentID')->where('Status', 1)],
            'batch_id' => ['required', 'integer', Rule::exists('tblBatch', 'BatchID')->where('DepartmentID', $request->department_id)->where('Status', 1)],
            'subject_id' => ['required', 'integer', Rule::exists('tblSubject', 'SubjectID')->where('DepartmentID', $request->department_id)],
            'section_id' => ['nullable', 'integer', Rule::exists('tblAcademicSection', 'AcademicSectionID')->where('DepartmentID', $request->department_id)->where('BatchID', $request->batch_id)->where('Status', 1)],
            'group_id' => ['nullable', 'integer', Rule::exists('tblSubjectGroup', 'SubjectGroupID')->where('DepartmentID', $request->department_id)->where('BatchID', $request->batch_id)->where('Status', 1)],
            'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'], 'remarks' => ['nullable', 'string', 'max:255'],
        ];
        if ($single) { $rules['student_id'] = ['required', 'integer', 'exists:students,id']; $rules['enrollment_type'] = ['required', Rule::in(['Regular', 'Retake', 'Recourse'])]; }
        return $request->validate($rules) + ['section_id' => null, 'group_id' => null, 'end_date' => null, 'remarks' => null];
    }

    private function assertNoOverlaps(array $studentIds, array $data, ?int $ignoreId = null): void
    {
        $subject = DB::table('tblSubject')->where('SubjectID', $data['subject_id'])->first(['Code', 'DepartmentID']);
        if (!$subject) throw ValidationException::withMessages(['subject_id' => 'The subject no longer exists.']);
        foreach (array_chunk($studentIds, 500) as $ids) {
            $overlap = DB::table('student_subject_enrollments as e')->join('tblSubject as sub', 'sub.SubjectID', '=', 'e.subject_id')->join('students as s', 's.id', '=', 'e.student_id')
                ->whereIn('e.student_id', $ids)->where('sub.DepartmentID', $subject->DepartmentID)->whereRaw('LOWER(TRIM(sub.Code)) = ?', [mb_strtolower(trim($subject->Code))])
                ->where(fn ($q) => $q->whereNull('e.end_date')->orWhere('e.end_date', '>=', $data['start_date']))
                ->when(!empty($data['end_date']), fn ($q) => $q->where('e.start_date', '<=', $data['end_date']))
                ->when($ignoreId, fn ($q) => $q->where('e.id', '!=', $ignoreId))->first(['s.student_id']);
            if ($overlap) throw ValidationException::withMessages(['subject_id' => 'Student '.$overlap->student_id.' already has an overlapping enrollment for this course. No new enrollments were saved.']);
        }
    }

    private function options(): array
    {
        return [
            'students' => DB::table('students as s')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')->where('p.Status', 1)->orderBy('p.PersonName')->get(['s.id', 's.student_id', 's.department_id', 's.batch_id', 's.section_id', 's.group_id', 'p.PersonName']),
            'departments' => DB::table('tblDepartment')->where('Status', 1)->orderBy('DepartmentName')->get(), 'batches' => DB::table('tblBatch')->where('Status', 1)->orderBy('BatchName')->get(),
            'sections' => DB::table('tblAcademicSection')->where('Status', 1)->orderBy('AcademicSectionName')->get(), 'groups' => DB::table('tblSubjectGroup')->where('Status', 1)->orderBy('SubjectGroupName')->get(),
            'subjects' => DB::table('tblSubject as s')->leftJoin('tblSubjectSection as ts', 'ts.SubjectSectionID', '=', 's.SubjectSectionID')->orderBy('s.Code')->get(['s.SubjectID', 's.Code', 's.SubjectName', 's.DepartmentID', 'ts.SubjectSectionName']),
        ];
    }
}
