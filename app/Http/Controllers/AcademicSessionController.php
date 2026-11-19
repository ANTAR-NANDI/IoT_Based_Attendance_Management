<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AcademicSessionController extends Controller
{
    public function index(Request $request)
    {
        $sessions = DB::table('tblSession')->when($request->filled('search'), fn ($q) => $q->where('SessionName', 'like', '%'.$request->search.'%'))->orderByDesc('Status')->orderByDesc('SessionID')->paginate(20)->withQueryString();
        return view('academic-catalog.index', ['items' => $sessions, 'title' => 'Session Management', 'singular' => 'Session', 'nameField' => 'SessionName', 'createRoute' => 'sessions.create', 'editRoute' => 'sessions.edit', 'destroyRoute' => 'sessions.destroy']);
    }
    public function create() { return view('academic-catalog.form', ['item' => null, 'title' => 'Add Session', 'nameField' => 'SessionName', 'nameLabel' => 'Session Name', 'action' => route('sessions.store')]); }
    public function store(Request $request) { $data = $this->validateData($request); DB::table('tblSession')->insert($data + ['created_at' => now(), 'updated_at' => now()]); return redirect()->route('sessions.index')->with('success', 'Session added successfully.'); }
    public function edit(int $id) { $item = DB::table('tblSession')->where('SessionID', $id)->firstOrFail(); return view('academic-catalog.form', ['item' => $item, 'title' => 'Edit Session', 'nameField' => 'SessionName', 'nameLabel' => 'Session Name', 'action' => route('sessions.update', $id)]); }
    public function update(Request $request, int $id) { $data = $this->validateData($request, $id); DB::table('tblSession')->where('SessionID', $id)->update($data + ['updated_at' => now()]); return redirect()->route('sessions.index')->with('success', 'Session updated successfully.'); }
    public function destroy(int $id) { DB::table('tblSession')->where('SessionID', $id)->delete(); return back()->with('success', 'Session removed.'); }
    private function validateData(Request $request, ?int $id = null): array { return $request->validate(['SessionName' => ['required', 'max:50', Rule::unique('tblSession', 'SessionName')->ignore($id, 'SessionID')], 'Status' => ['required', 'boolean']]); }
}
