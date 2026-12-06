<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubjectGroupController extends Controller
{
    public function index(Request $request)
    {
        $items = DB::table('tblSubjectGroup as g')
            ->leftJoin('tblDepartment as d', 'd.DepartmentID', '=', 'g.DepartmentID')
            ->leftJoin('tblBatch as b', 'b.BatchID', '=', 'g.BatchID')
            ->when($request->filled('search'), fn ($query) => $query->where('g.SubjectGroupName', 'like', '%'.$request->search.'%'))
            ->select('g.*', 'd.DepartmentName', 'b.BatchName')
            ->orderByDesc('g.Status')->orderBy('g.SubjectGroupName')->paginate(20)->withQueryString();

        return view('academic-catalog.index', ['items' => $items, 'title' => 'Group Management', 'singular' => 'Group', 'nameField' => 'SubjectGroupName', 'showGroupScope' => true, 'createRoute' => 'subject-groups.create', 'editRoute' => 'subject-groups.edit', 'destroyRoute' => 'subject-groups.destroy']);
    }

    public function create()
    {
        return view('academic-catalog.form', ['item' => null, 'title' => 'Add Group', 'nameField' => 'SubjectGroupName', 'nameLabel' => 'Group Name', 'action' => route('subject-groups.store')] + $this->scopeOptions());
    }

    public function store(Request $request)
    {
        DB::table('tblSubjectGroup')->insert($this->validateData($request) + ['created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('subject-groups.index')->with('success', 'Group added successfully.');
    }

    public function edit(int $id)
    {
        $item = DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->firstOrFail();
        return view('academic-catalog.form', ['item' => $item, 'title' => 'Edit Group', 'nameField' => 'SubjectGroupName', 'nameLabel' => 'Group Name', 'action' => route('subject-groups.update', $id)] + $this->scopeOptions());
    }

    public function update(Request $request, int $id)
    {
        $group = DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->first();
        abort_unless($group, 404);
        if (((int) $group->DepartmentID !== (int) $request->DepartmentID || (int) $group->BatchID !== (int) $request->BatchID) && DB::table('tblRosterAssignment')->where('SubjectGroupID', $id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['DepartmentID' => 'A group used by routines cannot be moved to another department or batch.']);
        }
        if (((int) $group->DepartmentID !== (int) $request->DepartmentID || (int) $group->BatchID !== (int) $request->BatchID) && \Illuminate\Support\Facades\Schema::hasTable('students') && DB::table('students')->where('group_id', $id)->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['DepartmentID' => 'A group assigned to students cannot be moved to another department or batch.']);
        }
        if (((int) $group->DepartmentID !== (int) $request->DepartmentID || (int) $group->BatchID !== (int) $request->BatchID) && \Illuminate\Support\Facades\Schema::hasTable('student_subject_enrollments') && DB::table('student_subject_enrollments')->where('group_id', $id)->exists()) throw \Illuminate\Validation\ValidationException::withMessages(['DepartmentID' => 'A group used by enrollments cannot be moved to another department or batch.']);
        DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->update($this->validateData($request, $id) + ['updated_at' => now()]);
        return redirect()->route('subject-groups.index')->with('success', 'Group updated successfully.');
    }

    public function destroy(int $id)
    {
        if (DB::table('tblRosterAssignment')->where('SubjectGroupID', $id)->exists()) return back()->with('error', 'This group is used by a routine. Set it inactive instead.');
        if (\Illuminate\Support\Facades\Schema::hasTable('students') && DB::table('students')->where('group_id', $id)->exists()) return back()->with('error', 'This group is assigned to students. Set it inactive instead.');
        if (\Illuminate\Support\Facades\Schema::hasTable('student_subject_enrollments') && DB::table('student_subject_enrollments')->where('group_id', $id)->exists()) return back()->with('error', 'This group is used by student enrollments. Set it inactive instead.');
        DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->delete();
        return back()->with('success', 'Group removed successfully.');
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'BatchID' => ['required', Rule::exists('tblBatch', 'BatchID')->where('DepartmentID', $request->DepartmentID)],
            'SubjectGroupName' => ['required', 'max:50', Rule::unique('tblSubjectGroup', 'SubjectGroupName')->where('DepartmentID', $request->DepartmentID)->where('BatchID', $request->BatchID)->ignore($id, 'SubjectGroupID')],
            'Status' => ['required', 'boolean'],
        ]);
    }

    private function scopeOptions(): array
    {
        return ['groupDepartments' => DB::table('tblDepartment')->orderBy('DepartmentName')->get(), 'groupBatches' => DB::table('tblBatch')->orderBy('BatchName')->get()];
    }
}
