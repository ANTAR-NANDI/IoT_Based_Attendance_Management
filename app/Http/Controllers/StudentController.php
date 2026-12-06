<?php

namespace App\Http\Controllers;

use App\Support\DailyPunches;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentController extends Controller
{
    public function index(Request $request)
    {
        $input = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'department' => ['nullable', 'integer'], 'batch' => ['nullable', 'integer']]);
        $students = $this->query()->when(!empty($input['search']), fn ($q) => $q->where(fn ($q) => $q->where('s.student_id', 'like', '%'.$input['search'].'%')->orWhere('p.PersonName', 'like', '%'.$input['search'].'%')->orWhere('p.ZKUserID', 'like', '%'.$input['search'].'%')))
            ->when(!empty($input['department']), fn ($q) => $q->where('s.department_id', $input['department']))
            ->when(!empty($input['batch']), fn ($q) => $q->where('s.batch_id', $input['batch']))
            ->orderBy('p.PersonName')->orderBy('s.id')->paginate(30)->withQueryString();
        return view('students.index', $this->options() + compact('students'));
    }

    public function create() { return view('students.form', $this->options() + ['student' => null]); }
    public function edit(int $id) { return view('students.form', $this->options() + ['student' => $this->query()->where('s.id', $id)->firstOrFail()]); }

    public function store(Request $request)
    {
        $data = $this->validateStudent($request->all());
        $this->assertBiometricAvailable($data['zkt_user_id']);
        $id = DB::transaction(fn () => $this->createStudent($data));
        $request->attributes->set('activity_record_id', $id);
        return redirect()->route($request->user()->hasPermission('student.view') ? 'students.index' : 'students.create')->with('success', 'Student added.');
    }

    public function update(Request $request, int $id)
    {
        $student = $this->query()->where('s.id', $id)->firstOrFail();
        $data = $this->validateStudent($request->all(), $id);
        $previousKey = DailyPunches::biometricKey($student->ZKUserID);
        if ($previousKey !== null && $previousKey !== $data['zkt_user_id'] && DB::table('tblAttendanceLog')->where('EmployeeID', $previousKey)->exists()) {
            throw ValidationException::withMessages(['zkt_user_id' => 'This student already has attendance punches. The ZKT user ID cannot be changed without reviewing the attendance history.']);
        }
        $this->assertBiometricAvailable($data['zkt_user_id'], $student->roster_person_id);
        DB::transaction(function () use ($data, $student, $id) {
            DB::table('tblRosterPerson')->where('RosterPersonID', $student->roster_person_id)->where('CampusRole', 'Student')->update($this->personValues($data) + ['updated_at' => now()]);
            DB::table('students')->where('id', $id)->update($this->studentValues($data) + ['updated_at' => now()]);
        });
        return redirect()->route($request->user()->hasPermission('student.view') ? 'students.index' : 'students.edit', $request->user()->hasPermission('student.view') ? [] : [$id])->with('success', 'Student updated.');
    }

    protected function validateStudent(array $input, ?int $id = null, ?array $lookup = null): array
    {
        foreach (['student_id', 'name', 'zkt_user_id', 'email'] as $field) if (isset($input[$field])) $input[$field] = trim((string) $input[$field]);
        $data = Validator::make($input, [
            'student_id' => array_merge(['required', 'string', 'max:50'], $lookup === null ? [Rule::unique('students', 'student_id')->ignore($id)] : []),
            'name' => ['required', 'string', 'max:150'],
            'zkt_user_id' => ['required', 'string', 'max:50', 'regex:/^[0-9]+$/'],
            'department_id' => array_merge(['required', 'integer'], $lookup === null ? [Rule::exists('tblDepartment', 'DepartmentID')->where('Status', 1)] : []),
            'batch_id' => array_merge(['required', 'integer'], $lookup === null ? [Rule::exists('tblBatch', 'BatchID')->where('DepartmentID', $input['department_id'] ?? null)->where('Status', 1)] : []),
            'section_id' => array_merge(['nullable', 'integer'], $lookup === null ? [Rule::exists('tblAcademicSection', 'AcademicSectionID')->where('DepartmentID', $input['department_id'] ?? null)->where('BatchID', $input['batch_id'] ?? null)->where('Status', 1)] : []),
            'group_id' => array_merge(['nullable', 'integer'], $lookup === null ? [Rule::exists('tblSubjectGroup', 'SubjectGroupID')->where('DepartmentID', $input['department_id'] ?? null)->where('BatchID', $input['batch_id'] ?? null)->where('Status', 1)] : []),
            'email' => ['nullable', 'email', 'max:255'], 'status' => ['required', 'boolean'],
        ])->validate();
        if ($lookup !== null) {
            $department = (int) $data['department_id']; $batch = (int) $data['batch_id'];
            if (!isset($lookup['departments'][$department])) throw ValidationException::withMessages(['department_id' => 'Select an active department.']);
            if (($lookup['batches'][$batch] ?? null) !== $department) throw ValidationException::withMessages(['batch_id' => 'Select an active batch in the chosen department.']);
            foreach (['section_id' => 'sections', 'group_id' => 'groups'] as $field => $list) {
                if (!empty($data[$field]) && ($lookup[$list][(int) $data[$field]] ?? null) !== [$department, $batch]) throw ValidationException::withMessages([$field => 'Select an active item in the chosen department and batch.']);
            }
        }
        $key = DailyPunches::biometricKey($data['zkt_user_id']);
        if ($key === '0' || strlen($key) > 18) throw ValidationException::withMessages(['zkt_user_id' => 'Use a numeric ZKT user ID between 1 and 18 digits.']);
        $data['zkt_user_id'] = $key;
        return $data;
    }

    protected function biometricKeys(): array
    {
        $keys = [];
        foreach (DB::table('tblRosterPerson')->whereNotNull('ZKUserID')->get(['RosterPersonID', 'ZKUserID']) as $person) {
            $key = DailyPunches::biometricKey($person->ZKUserID);
            if ($key !== null) $keys[$key] = $person->RosterPersonID;
        }
        return $keys;
    }

    protected function assertBiometricAvailable(string $key, ?int $ignorePerson = null): void
    {
        foreach (DB::table('tblRosterPerson')->whereNotNull('ZKUserID')->get(['RosterPersonID', 'ZKUserID']) as $person) {
            if ((int) $person->RosterPersonID !== $ignorePerson && DailyPunches::biometricKey($person->ZKUserID) === $key) throw ValidationException::withMessages(['zkt_user_id' => 'This ZKT user ID is already assigned to another student, faculty member or employee.']);
        }
    }

    protected function createStudent(array $data): int
    {
        $personId = DB::table('tblRosterPerson')->insertGetId($this->personValues($data) + ['created_at' => now(), 'updated_at' => now()]);
        return DB::table('students')->insertGetId($this->studentValues($data) + ['roster_person_id' => $personId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function personValues(array $data): array
    {
        return ['PersonName' => $data['name'], 'ZKUserID' => $data['zkt_user_id'], 'CampusRole' => 'Student', 'DepartmentID' => $data['department_id'], 'DepartmentName' => $data['_department_name'] ?? DB::table('tblDepartment')->where('DepartmentID', $data['department_id'])->value('DepartmentName'), 'RoleName' => 'Student', 'RunsRoster' => false, 'WorkMode' => 'Normal', 'Status' => $data['status']];
    }
    private function studentValues(array $data): array
    {
        return ['student_id' => $data['student_id'], 'department_id' => $data['department_id'], 'batch_id' => $data['batch_id'], 'section_id' => $data['section_id'] ?? null, 'group_id' => $data['group_id'] ?? null, 'email' => $data['email'] ?? null];
    }
    private function query()
    {
        return DB::table('students as s')->join('tblRosterPerson as p', 'p.RosterPersonID', '=', 's.roster_person_id')->join('tblDepartment as d', 'd.DepartmentID', '=', 's.department_id')->join('tblBatch as b', 'b.BatchID', '=', 's.batch_id')->leftJoin('tblAcademicSection as sec', 'sec.AcademicSectionID', '=', 's.section_id')->leftJoin('tblSubjectGroup as g', 'g.SubjectGroupID', '=', 's.group_id')->select('s.*', 'p.PersonName', 'p.ZKUserID', 'p.Status', 'd.DepartmentName', 'b.BatchName', 'sec.AcademicSectionName', 'g.SubjectGroupName');
    }
    protected function options(): array
    {
        return ['departments' => DB::table('tblDepartment')->where('Status', 1)->orderBy('DepartmentName')->get(), 'batches' => DB::table('tblBatch')->where('Status', 1)->orderBy('BatchName')->get(), 'sections' => DB::table('tblAcademicSection')->where('Status', 1)->orderBy('AcademicSectionName')->get(), 'groups' => DB::table('tblSubjectGroup')->where('Status', 1)->orderBy('SubjectGroupName')->get()];
    }
}
