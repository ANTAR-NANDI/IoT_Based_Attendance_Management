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
            ->when($request->filled('search'), fn ($query) => $query->where(fn ($search) => $search
                ->where('section.AcademicSectionName', 'like', '%'.$request->search.'%')
                ->orWhere('department.DepartmentName', 'like', '%'.$request->search.'%')))
            ->orderBy('department.DepartmentName')->orderBy('section.AcademicSectionName')
            ->select('section.*', 'department.DepartmentName')
            ->paginate(20)->withQueryString();

        return view('department-sections.index', compact('items'));
    }

    public function create()
    {
        return view('department-sections.form', ['item' => null, 'departments' => $this->departments()]);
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
        ]);
    }

    public function update(Request $request, int $id)
    {
        DB::table('tblAcademicSection')->where('AcademicSectionID', $id)->update($this->validateData($request, $id) + ['updated_at' => now()]);
        return redirect()->route('department-sections.index')->with('success', 'Department section updated successfully.');
    }

    public function destroy(int $id)
    {
        DB::table('tblAcademicSection')->where('AcademicSectionID', $id)->delete();
        return back()->with('success', 'Department section removed successfully.');
    }

    private function departments()
    {
        return DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'AcademicSectionName' => [
                'required', 'max:50',
                Rule::unique('tblAcademicSection', 'AcademicSectionName')
                    ->where('DepartmentID', $request->DepartmentID)
                    ->ignore($id, 'AcademicSectionID'),
            ],
            'Status' => ['required', 'boolean'],
        ]);
    }
}
