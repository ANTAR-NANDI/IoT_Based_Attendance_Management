<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DepartmentSectionController extends Controller
{
    public function index(Request $request)
    {
        $items = DB::table('tblAcademicSection as section')
            ->join('tblDepartment as department', 'department.DepartmentID', '=', 'section.DepartmentID')
            ->leftJoin('tblBatch as batch', 'batch.BatchID', '=', 'section.BatchID')
            ->when($request->filled('search'), fn ($query) => $query->where(fn ($search) => $search
                ->where('section.AcademicSectionName', 'like', '%'.$request->search.'%')
                ->orWhere('department.DepartmentName', 'like', '%'.$request->search.'%')))
            ->orderBy('department.DepartmentName')->orderBy('section.AcademicSectionName')
            ->select('section.*', 'department.DepartmentName', 'batch.BatchName')
            ->paginate(20)->withQueryString();

        return view('department-sections.index', compact('items'));
    }

    public function create()
    {
        return view('department-sections.form', ['item' => null, 'departments' => $this->departments(), 'batches' => $this->batches()]);
    }

    public function store(Request $request)
    {
        DB::table('tblAcademicSection')->insert($this->validateData($request) + ['created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('department-sections.index')->with('success', 'Department section added successfully.');
    }

    public function edit(int $id)
    {
        return view('department-sections.form', [
            'item' => DB::table('tblAcademicSection')->where('AcademicSectionID', $id)->firstOrFail(),
            'departments' => $this->departments(),
            'batches' => $this->batches(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $section = DB::table('tblAcademicSection')->where('AcademicSectionID', $id)->firstOrFail();
        if (((int) $section->DepartmentID !== (int) $request->DepartmentID || (int) $section->BatchID !== (int) $request->BatchID) && DB::table('tblRosterAssignment')->where('AcademicSectionID', $id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['BatchID' => 'A section used by a makeup class cannot be moved to another department or batch.']);
        }
        if (((int) $section->DepartmentID !== (int) $request->DepartmentID || (int) $section->BatchID !== (int) $request->BatchID) && \Illuminate\Support\Facades\Schema::hasTable('students') && DB::table('students')->where('section_id', $id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['BatchID' => 'A section assigned to students cannot be moved to another department or batch.']);
        }
        if (((int) $section->DepartmentID !== (int) $request->DepartmentID || (int) $section->BatchID !== (int) $request->BatchID) && \Illuminate\Support\Facades\Schema::hasTable('student_subject_enrollments') && DB::table('student_subject_enrollments')->where('section_id', $id)->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['BatchID' => 'A section used by enrollments cannot be moved to another department or batch.']);
        DB::table('tblAcademicSection')->where('AcademicSectionID', $id)->update($this->validateData($request, $id) + ['updated_at' => now()]);
        return redirect()->route('department-sections.index')->with('success', 'Department section updated successfully.');
    }

    public function destroy(int $id)
    {
        if (DB::table('tblRosterAssignment')->where('AcademicSectionID', $id)->exists()) return back()->with('error', 'This section is used by a makeup class. Set it inactive instead.');
        if (\Illuminate\Support\Facades\Schema::hasTable('students') && DB::table('students')->where('section_id', $id)->exists()) return back()->with('error', 'This section is assigned to students. Set it inactive instead.');
        if (\Illuminate\Support\Facades\Schema::hasTable('student_subject_enrollments') && DB::table('student_subject_enrollments')->where('section_id', $id)->exists()) return back()->with('error', 'This section is used by student enrollments. Set it inactive instead.');
        DB::table('tblAcademicSection')->where('AcademicSectionID', $id)->delete();
        return back()->with('success', 'Department section removed successfully.');
    }

    private function departments()
    {
        return DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
    }

    private function batches()
    {
        return DB::table('tblBatch')->orderBy('BatchName')->get(['BatchID', 'DepartmentID', 'BatchName', 'Status']);
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'BatchID' => ['required', Rule::exists('tblBatch', 'BatchID')->where('DepartmentID', $request->DepartmentID)],
            'AcademicSectionName' => [
                'required', 'max:50',
                Rule::unique('tblAcademicSection', 'AcademicSectionName')
                    ->where('DepartmentID', $request->DepartmentID)
                    ->where('BatchID', $request->BatchID)
                    ->ignore($id, 'AcademicSectionID'),
            ],
            'Status' => ['required', 'boolean'],
        ]);
    }
}
