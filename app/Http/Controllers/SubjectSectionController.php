<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SubjectSectionController extends Controller
{
    public function index(Request $request)
    {
        $items = DB::table('tblSubjectSection')
            ->when($request->filled('search'), fn ($query) => $query->where('SubjectSectionName', 'like', '%'.$request->search.'%'))
            ->orderByDesc('Status')->orderBy('SubjectSectionName')->paginate(20)->withQueryString();
        return view('academic-catalog.index', ['items' => $items, 'title' => 'Subject Section Management', 'singular' => 'Subject Section', 'nameField' => 'SubjectSectionName', 'createRoute' => 'subject-sections.create', 'editRoute' => 'subject-sections.edit', 'destroyRoute' => 'subject-sections.destroy']);
    }

    public function create()
    {
        return view('academic-catalog.form', ['item' => null, 'title' => 'Add Subject Section', 'nameField' => 'SubjectSectionName', 'nameLabel' => 'Teaching Section Name', 'action' => route('subject-sections.store')]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        DB::table('tblSubjectSection')->insert($data + ['created_at' => now(), 'updated_at' => now()]);
        return redirect()->route('subject-sections.index')->with('success', 'Subject section added successfully.');
    }

    public function edit(int $id)
    {
        $item = DB::table('tblSubjectSection')->where('SubjectSectionID', $id)->firstOrFail();
        return view('academic-catalog.form', ['item' => $item, 'title' => 'Edit Subject Section', 'nameField' => 'SubjectSectionName', 'nameLabel' => 'Teaching Section Name', 'action' => route('subject-sections.update', $id)]);
    }

    public function update(Request $request, int $id)
    {
        $data = $this->validateData($request, $id);
        DB::transaction(function () use ($data, $id) {
            DB::table('tblSubjectSection')->where('SubjectSectionID', $id)->update($data + ['updated_at' => now()]);
            DB::table('tblSubject')->where('SubjectSectionID', $id)->update(['Section' => $data['SubjectSectionName'], 'updated_at' => now()]);
        });
        return redirect()->route('subject-sections.index')->with('success', 'Subject section updated successfully.');
    }

    public function destroy(int $id)
    {
        if (DB::table('tblSubject')->where('SubjectSectionID', $id)->exists()) return back()->with('error', 'This subject section is used by subjects. Set it inactive instead.');
        DB::table('tblSubjectSection')->where('SubjectSectionID', $id)->delete();
        return back()->with('success', 'Subject section removed.');
    }

    private function validateData(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'SubjectSectionName' => ['required', 'max:50', Rule::unique('tblSubjectSection', 'SubjectSectionName')->ignore($id, 'SubjectSectionID')],
            'Status' => ['required', 'boolean'],
        ]);
    }
}
