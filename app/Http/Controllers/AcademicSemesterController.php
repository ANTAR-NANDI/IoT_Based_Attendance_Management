<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicSemesterController extends Controller
{
    public function index(Request $request)
    {
        $semesters = DB::table('tblSemester')->when($request->filled('search'), fn ($q) => $q->where('SemesterName', 'like', '%'.$request->search.'%'))->orderByDesc('Status')->orderBy('SortOrder')->orderBy('SemesterName')->paginate(20)->withQueryString();
        return view('academic-catalog.index', ['items' => $semesters, 'title' => 'Semester Management', 'singular' => 'Semester', 'nameField' => 'SemesterName', 'createRoute' => 'semesters.create', 'editRoute' => 'semesters.edit', 'destroyRoute' => 'semesters.destroy', 'showSortOrder' => true]);
    }
    public function create() { return view('academic-catalog.form', ['item' => null, 'title' => 'Add Semester', 'nameField' => 'SemesterName', 'nameLabel' => 'Semester Name', 'action' => route('semesters.store'), 'showSortOrder' => true]); }
    public function store(Request $request) { $data = $this->validateData($request); DB::table('tblSemester')->insert($data + ['created_at' => now(), 'updated_at' => now()]); return redirect()->route('semesters.index')->with('success', 'Semester added successfully.'); }
    public function edit(int $id) { $item = DB::table('tblSemester')->where('SemesterID', $id)->firstOrFail(); return view('academic-catalog.form', ['item' => $item, 'title' => 'Edit Semester', 'nameField' => 'SemesterName', 'nameLabel' => 'Semester Name', 'action' => route('semesters.update', $id), 'showSortOrder' => true]); }
    public function update(Request $request, int $id) { $data = $this->validateData($request, $id); DB::table('tblSemester')->where('SemesterID', $id)->update($data + ['updated_at' => now()]); return redirect()->route('semesters.index')->with('success', 'Semester updated successfully.'); }
    public function destroy(int $id) { DB::table('tblSemester')->where('SemesterID', $id)->delete(); return back()->with('success', 'Semester removed.'); }
    private function validateData(Request $request, ?int $id = null): array { return $request->validate(['SemesterName' => ['required', 'max:50', Rule::unique('tblSemester', 'SemesterName')->ignore($id, 'SemesterID')], 'SortOrder' => ['nullable', 'integer', 'min:0', 'max:999'], 'Status' => ['required', 'boolean']]) + ['SortOrder' => (int) $request->input('SortOrder', 0)]; }
}
