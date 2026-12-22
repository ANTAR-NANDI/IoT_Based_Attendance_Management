<?php

namespace App\Http\Controllers;

use App\Support\DesignationName;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DesignationController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::table('tblDesignation')
            ->select('tblDesignation.*');

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('tblDesignation.DesignationName', 'like', '%' . $request->search . '%')
                    ->orWhere('tblDesignation.DesignationID', 'like', '%' . $request->search . '%');
            });
        }

        $designations = $query->orderBy('tblDesignation.DesignationID', 'DESC')
            ->paginate(10)
            ->withQueryString();

        return view('designations.index', compact('designations'));
    }

    /**
     * Show Create Form
     */
    public function create()
    {
        return view('designations.create');
    }

    /**
     * Store Employee
     */
    public function store(Request $request)
    {
        if (is_string($request->input('strName'))) $request->merge(['strName' => DesignationName::clean($request->input('strName'))]);
        $request->validate([
            'strName' => 'required|string|max:150',
        ]);
        $this->ensureUniqueName($request->input('strName'));

        try {
            DB::table('tblDesignation')->insert([
                'DesignationName' => $request->strName
            ]);

            return redirect()
                ->route('designations.index')
                ->with('success', 'Designation Added Successfully');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'uq_designation_normalized_name')) throw ValidationException::withMessages(['strName' => 'This designation name already exists.']);
            throw $e;
        } catch (Exception $e) {

            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Show Edit Form
     */
    public function edit($id)
    {
        $designation = DB::table('tblDesignation')
            ->where('DesignationID', $id)
            ->first();

        if (!$designation) {
            abort(404);
        }
        return view('designations.edit', compact(
            'designation'
        ));
    }

    /**
     * Update Employee
     */
    public function update(Request $request, $id)
    {
        if (is_string($request->input('strName'))) $request->merge(['strName' => DesignationName::clean($request->input('strName'))]);
        $request->validate([
            'strName' => 'required|string|max:150'
        ]);
        DB::table('tblDesignation')->where('DesignationID', $id)->firstOrFail();
        $this->ensureUniqueName($request->input('strName'), (int) $id);

        try {

            $designation = DB::table('tblDesignation')
                ->where('DesignationID', $id)
                ->first();

            if (!$designation) {
                return back()->with('error', 'Designation not found');
            }



            DB::table('tblDesignation')
                ->where('DesignationID', $id)
                ->update([
                    'DesignationName' => $request->strName
                ]);

            return redirect()
                ->route('designations.index')
                ->with('success', 'Designation Updated Successfully');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'uq_designation_normalized_name')) throw ValidationException::withMessages(['strName' => 'This designation name already exists.']);
            throw $e;
        } catch (Exception $e) {

            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    private function ensureUniqueName(string $name, ?int $ignoreId = null): void
    {
        $key = DesignationName::key($name);
        $duplicate = DB::table('tblDesignation')->when($ignoreId, fn ($q) => $q->where('DesignationID', '<>', $ignoreId))
            ->pluck('DesignationName')->contains(fn ($existing) => DesignationName::key((string) $existing) === $key);
        if ($duplicate) throw ValidationException::withMessages(['strName' => 'This designation name already exists.']);
    }

    /**
     * Delete Employee
     */
    public function destroy($id)
    {
        try {

            DB::table('tblDesignationOrder')
                ->where('id', $id)
                ->delete();

            return redirect()
                ->route('designations.index')
                ->with('success', 'Designation Deleted Successfully');
        } catch (Exception $e) {

            return redirect()
                ->route('designations.index')
                ->with('error', 'Unable to delete Designation.');
        }
    }
}
