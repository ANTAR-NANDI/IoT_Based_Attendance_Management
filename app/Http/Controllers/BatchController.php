<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BatchController extends Controller
{
    /**
     * Display Batch List
     */
    public function index(Request $request)
    {
        $query = DB::table('tblBatch as b')
            ->leftJoin('tblDepartment as d', 'b.DepartmentID', '=', 'd.DepartmentID')
            ->select('b.*', 'd.DepartmentName');

        $request->validate(['department_id' => ['nullable', 'exists:tblDepartment,DepartmentID']]);
        if ($request->filled('department_id')) $query->where('b.DepartmentID', $request->department_id);

        if ($request->filled('search')) {

            $query->where(function ($q) use ($request) {

                $q->where('b.BatchName', 'like', "%{$request->search}%")
                    ->orWhere('d.DepartmentName', 'like', "%{$request->search}%");
            });
        }

        $batches = $query
            ->orderByDesc('b.BatchID')
            ->paginate(20)->withQueryString();

        $departments = DB::table('tblDepartment')->orderBy('DepartmentName')->get(['DepartmentID', 'DepartmentName']);
        return view('batches.index', compact('batches', 'departments'));
    }

    /**
     * Show Create Form
     */
    public function create()
    {
        return view('batches.create', $this->formData());
    }

    /**
     * Store Batch
     */
    public function store(Request $request)
    {
        $request->merge(['BatchName' => trim((string) $request->input('BatchName'))]);
        $request->validate([

            'BatchName' => ['required', 'string', 'max:100', Rule::unique('tblBatch', 'BatchName')->where('DepartmentID', $request->DepartmentID)],

            'DepartmentID' => 'required|exists:tblDepartment,DepartmentID',

        ]);

        try {

            DB::table('tblBatch')->insert([

                'BatchName' => $request->BatchName,

                'DepartmentID' => $request->DepartmentID,

                // These legacy columns are retained for compatibility with existing data.
                // Sessions and semesters are managed independently, not by a batch.
                'Session' => '',
                'Semester' => '',
                'Status' => 1,

                'created_at' => now(),

                'updated_at' => now(),

            ]);

            return redirect()
                ->route('batches.index')
                ->with('success', 'Batch Added Successfully');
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
        $batch = DB::table('tblBatch')
            ->where('BatchID', $id)
            ->first();

        if (!$batch) {

            abort(404);
        }

        return view('batches.edit', $this->formData($batch));
    }

    /**
     * Update Batch
     */
    public function update(Request $request, $id)
    {
        $batch = DB::table('tblBatch')->where('BatchID', $id)->first();
        abort_unless($batch, 404);
        $request->merge(['BatchName' => trim((string) $request->input('BatchName'))]);
        $request->validate([

            'BatchName' => ['required', 'string', 'max:100', Rule::unique('tblBatch', 'BatchName')->where('DepartmentID', $request->DepartmentID)->ignore($id, 'BatchID')],

            'DepartmentID' => 'required|exists:tblDepartment,DepartmentID',

        ]);

        if ($batch->DepartmentID !== null && (int) $batch->DepartmentID !== (int) $request->DepartmentID) {
            throw ValidationException::withMessages(['DepartmentID' => 'An existing batch cannot be moved to another department. Create a separate batch instead.']);
        }

        try {

            DB::table('tblBatch')
                ->where('BatchID', $id)
                ->update([

                    'BatchName' => $request->BatchName,

                    'DepartmentID' => $request->DepartmentID,

                    'updated_at' => now(),

                ]);

            return redirect()
                ->route('batches.index')
                ->with('success', 'Batch Updated Successfully');
        } catch (Exception $e) {

            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Delete Batch
     */
    public function destroy($id)
    {
        try {

            DB::table('tblBatch')
                ->where('BatchID', $id)
                ->delete();

            return redirect()
                ->route('batches.index')
                ->with('success', 'Batch Deleted Successfully');
        } catch (Exception $e) {

            return redirect()
                ->route('batches.index')
                ->with('error', $e->getMessage());
        }
    }

    private function formData($batch = null): array
    {
        return [
            'batch' => $batch,
            'departments' => DB::table('tblDepartment')
                ->where(fn ($query) => $query->where('Status', 1)->orWhere('DepartmentID', $batch?->DepartmentID))
                ->orderBy('DepartmentName')
                ->get(),
        ];
    }
}
