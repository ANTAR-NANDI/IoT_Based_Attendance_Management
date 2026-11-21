<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubjectGroupController extends Controller
{
    public function index(Request $request)
    {
        $items = DB::table('tblSubjectGroup')
            ->when($request->filled('search'), fn ($query) => $query->where('SubjectGroupName', 'like', '%'.$request->search.'%'))
            ->orderByDesc('Status')->orderBy('SubjectGroupName')->paginate(20)->withQueryString();

        return view('academic-catalog.index', ['items' => $items, 'title' => 'Group Management', 'singular' => 'Group', 'nameField' => 'SubjectGroupName', 'createRoute' => 'subject-groups.create', 'editRoute' => 'subject-groups.edit', 'destroyRoute' => 'subject-groups.destroy']);
    }

    public function create()
    {
        return view('academic-catalog.form', ['item' => null, 'title' => 'Add Group', 'nameField' => 'SubjectGroupName', 'nameLabel' => 'Group Name', 'action' => route('subject-groups.store')]);
    }

    public function store(Request $request)
    {
        DB::table('tblSubjectGroup')->insert($this->validateData($request) + ['created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('subject-groups.index')->with('success', 'Group added successfully.');
    }

    public function edit(int $id)
    {
        $item = DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->firstOrFail();
        return view('academic-catalog.form', ['item' => $item, 'title' => 'Edit Group', 'nameField' => 'SubjectGroupName', 'nameLabel' => 'Group Name', 'action' => route('subject-groups.update', $id)]);
    }

    public function update(Request $request, int $id)
    {
        DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->update($this->validateData($request, $id) + ['updated_at' => now()]);
        return redirect()->route('subject-groups.index')->with('success', 'Group updated successfully.');
    }

    public function destroy(int $id)
    {
        DB::table('tblSubjectGroup')->where('SubjectGroupID', $id)->delete();
        return back()->with('success', 'Group removed successfully.');
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'SubjectGroupName' => ['required', 'max:50', Rule::unique('tblSubjectGroup', 'SubjectGroupName')->ignore($id, 'SubjectGroupID')],
            'Status' => ['required', 'boolean'],
        ]);
    }
}
