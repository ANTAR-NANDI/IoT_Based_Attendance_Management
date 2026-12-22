<?php

namespace App\Http\Controllers;

use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubjectController extends Controller
{
    public function index(Request $request)
    {
        $query = DB::table('tblSubject as s')
            ->join('tblDepartment as d', 's.DepartmentID', '=', 'd.DepartmentID')
            ->leftJoin('tblSubjectSection as ss', 's.SubjectSectionID', '=', 'ss.SubjectSectionID')
            ->select(
                's.*',
                'd.DepartmentName',
                'ss.SubjectSectionName'
            );

        if ($request->filled('search')) {

            $query->where(function ($q) use ($request) {

                $q->where('s.Code', 'like', "%{$request->search}%")
                    ->orWhere('s.SubjectName', 'like', "%{$request->search}%")
                    ->orWhere('ss.SubjectSectionName', 'like', "%{$request->search}%")
                    ->orWhere('d.DepartmentName', 'like', "%{$request->search}%");
            });
        }

        $subjects = $query
            ->orderByDesc('SubjectID')
            ->paginate(20);

        return view('subjects.index', compact('subjects'));
    }

    /**
     * Create Form
     */
    public function create()
    {
        $departments = DB::table('tblDepartment')
            ->orderBy('DepartmentName')
            ->get();

        $sections = DB::table('tblSubjectSection')->where('Status', 1)->orderBy('SubjectSectionName')->get();
        return view('subjects.create', compact('departments', 'sections'));
    }

    /**
     * Store
     */
    public function store(Request $request)
    {
        $request->validate([
            // A subject can be offered in more than one section (for example,
            // Sec A and Sec B), so its course code is not globally unique.
            'Code' => 'required|max:20',
            'SubjectName' => 'required|max:150',
            'SubjectType' => 'required|string|max:20',
            'SubjectSectionID' => 'nullable|exists:tblSubjectSection,SubjectSectionID',
            'DepartmentID' => 'required'
        ]);
        $this->ensureUniqueSection($request);

        try {

            DB::table('tblSubject')->insert([

                'Code' => $request->Code,
                'SubjectName' => $request->SubjectName,
                'SubjectType' => $request->SubjectType,
                'Section' => $this->sectionName($request),
                'SubjectSectionID' => $request->SubjectSectionID,
                'DepartmentID' => $request->DepartmentID,
                'created_at' => now(),
                'updated_at' => now()

            ]);

            return redirect()
                ->route('subjects.index')
                ->with('success', 'Subject Added Successfully');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'uq_subject_identity_code_section')) {
                throw ValidationException::withMessages(['SubjectSectionID' => 'A subject with this code and section already exists. Select a different section or edit the existing subject.']);
            }
            throw $e;
        } catch (Exception $e) {

            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    /**
     * Edit
     */
    public function edit($id)
    {
        $subject = DB::table('tblSubject')
            ->where('SubjectID', $id)
            ->first();

        if (!$subject) {

            abort(404);
        }

        $departments = DB::table('tblDepartment')
            ->orderBy('DepartmentName')
            ->get();
        $sections = DB::table('tblSubjectSection')->orderByDesc('Status')->orderBy('SubjectSectionName')->get();

        return view('subjects.edit', compact(
            'subject',
            'departments',
            'sections'
        ));
    }

    /**
     * Update
     */
    public function update(Request $request, $id)
    {
        $existing = DB::table('tblSubject')->where('SubjectID', $id)->firstOrFail();
        $request->validate([
            // Keep duplicate course codes valid for separately listed sections.
            'Code' => 'required|max:20',
            'SubjectName' => 'required|max:150',
            'SubjectType' => 'required|string|max:20',
            'SubjectSectionID' => 'nullable|exists:tblSubjectSection,SubjectSectionID',
            'DepartmentID' => 'required'
        ]);
        if ($request->exists('SubjectSectionID')
            && (string) ($request->input('SubjectSectionID') ?? '') !== (string) ($existing->SubjectSectionID ?? '')) {
            throw ValidationException::withMessages(['SubjectSectionID' => 'The subject section cannot be changed when editing a subject.']);
        }
        // Disabled/read-only controls do not submit a value. Use the stored ID
        // for duplicate and enrollment checks, never a value from the client.
        $request->merge(['SubjectSectionID' => $existing->SubjectSectionID]);
        $this->ensureUniqueSection($request, (int) $id);

        if ($existing && \Illuminate\Support\Facades\Schema::hasTable('student_subject_enrollments') && DB::table('student_subject_enrollments')->where('subject_id', $id)->exists()
            && ((int) $existing->DepartmentID !== (int) $request->DepartmentID || trim($existing->Code) !== trim((string) $request->Code) || (int) $existing->SubjectSectionID !== (int) $request->SubjectSectionID)) {
            throw ValidationException::withMessages(['Code' => 'A subject used by student enrollments cannot change its code, department or teaching section.']);
        }

        try {

            DB::table('tblSubject')
                ->where('SubjectID', $id)
                ->update([

                    'Code' => $request->Code,
                    'SubjectName' => $request->SubjectName,
                    'SubjectType' => $request->SubjectType,
                    'DepartmentID' => $request->DepartmentID,
                    'updated_at' => now()

                ]);

            return redirect()
                ->route('subjects.index')
                ->with('success', 'Subject Updated Successfully');
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'uq_subject_identity_code_section')) {
                throw ValidationException::withMessages(['SubjectSectionID' => 'A subject with this code and section already exists. Select a different section or edit the existing subject.']);
            }
            throw $e;
        } catch (Exception $e) {

            return back()
                ->withInput()
                ->with('error', $e->getMessage());
        }
    }

    private function ensureUniqueSection(Request $request, ?int $ignoreId = null): void
    {
        $exists = DB::table('tblSubject')->whereRaw('LOWER(TRIM(Code)) = ?', [mb_strtolower(trim((string) $request->Code), 'UTF-8')])
            ->when($request->filled('SubjectSectionID'), fn ($query) => $query->where('SubjectSectionID', $request->SubjectSectionID), fn ($query) => $query->whereNull('SubjectSectionID'))
            ->when($ignoreId, fn ($query) => $query->where('SubjectID', '!=', $ignoreId))->exists();
        if ($exists) throw ValidationException::withMessages(['SubjectSectionID' => 'A subject with this code and section already exists. Select a different section or edit the existing subject.']);
    }

    private function sectionName(Request $request): string
    {
        return $request->filled('SubjectSectionID')
            ? DB::table('tblSubjectSection')->where('SubjectSectionID', $request->SubjectSectionID)->value('SubjectSectionName')
            : 'General';
    }

    /**
     * Delete
     */
    public function destroy($id)
    {
        try {

            DB::table('tblSubject')
                ->where('SubjectID', $id)
                ->delete();

            return redirect()
                ->route('subjects.index')
                ->with('success', 'Subject Deleted Successfully');
        } catch (Exception $e) {

            return redirect()
                ->route('subjects.index')
                ->with('error', $e->getMessage());
        }
    }
}
