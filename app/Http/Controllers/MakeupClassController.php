<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MakeupClassController extends RosterAssignmentController
{
    protected function query()
    {
        return DB::table('tblRosterAssignment as a')
            ->leftJoin('tblRosterPerson as p', 'p.RosterPersonID', '=', 'a.RosterPersonID')
            ->leftJoin('tblDepartment as d', 'd.DepartmentID', '=', 'a.DepartmentID')
            ->leftJoin('tblBatch as b', 'b.BatchID', '=', 'a.BatchID')
            ->leftJoin('tblAcademicSection as s', 's.AcademicSectionID', '=', 'a.AcademicSectionID')
            ->leftJoin('tblSubjectGroup as g', 'g.SubjectGroupID', '=', 'a.SubjectGroupID')
            ->leftJoin('tblSubject as c', 'c.SubjectID', '=', 'a.SubjectID')
            ->leftJoin('tblRosterLocation as l', 'l.RosterLocationID', '=', 'a.RosterLocationID')
            ->where('a.AssignmentType', 'Makeup Class')
            ->select('a.*', 'p.PersonName', 'd.DepartmentName', 'b.BatchName', 's.AcademicSectionName', 'g.SubjectGroupName', 'c.Code', 'c.SubjectName', 'l.LocationName');
    }

    public function index(Request $request)
    {
        $request->validate(['date' => ['nullable', 'date'], 'search' => ['nullable', 'string', 'max:100'], 'RosterPersonID' => ['nullable', 'integer'], 'DepartmentID' => ['nullable', 'integer'], 'BatchID' => ['nullable', 'integer'], 'AcademicSectionID' => ['nullable', 'integer'], 'SubjectGroupID' => ['nullable', 'integer']]);
        $query = $this->query();
        foreach (['RosterPersonID', 'DepartmentID', 'BatchID', 'AcademicSectionID', 'SubjectGroupID'] as $field) {
            if ($request->filled($field)) $query->where('a.'.$field, $request->input($field));
        }
        if ($request->filled('date')) $query->where('a.RosterDate', $request->date);
        if ($request->filled('search')) $query->where(fn ($q) => $q->where('c.Code', 'like', '%'.$request->search.'%')->orWhere('c.SubjectName', 'like', '%'.$request->search.'%')->orWhere('p.PersonName', 'like', '%'.$request->search.'%'));
        $records = $query->orderByDesc('a.RosterDate')->orderBy('a.StartTime')->paginate(30)->withQueryString();
        return view('makeup-classes.index', $this->options() + compact('records'));
    }

    public function create() { return view('makeup-classes.form', $this->options() + ['item' => null]); }
    public function edit(int $id) { return view('makeup-classes.form', $this->options() + ['item' => $this->query()->where('a.RosterAssignmentID', $id)->firstOrFail()]); }
    public function show(int $id) { return view('makeup-classes.show', ['item' => $this->query()->where('a.RosterAssignmentID', $id)->firstOrFail()]); }

    public function store(Request $request)
    {
        $data = $this->data($request);
        $this->checkConflicts($data);
        $id = DB::table('tblRosterAssignment')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
        $request->attributes->set('activity_record_id', $id);
        return $request->user()->hasPermission('makeup.view')
            ? redirect()->route('makeup-classes.show', $id)->with('success', 'Makeup class added.')
            : redirect()->route('makeup-classes.create')->with('success', 'Makeup class added.');
    }

    public function update(Request $request, int $id)
    {
        $item = $this->query()->where('a.RosterAssignmentID', $id)->firstOrFail();
        $data = $this->data($request);
        if ($item->SubjectGroupID && empty($data['SubjectGroupID']) && !$request->boolean('clear_group')) {
            throw ValidationException::withMessages(['SubjectGroupID' => 'Choose a group or confirm that this class should apply to all groups.']);
        }
        if ($item->MakeupOfRosterAssignmentID) {
            foreach (['RosterPersonID', 'DepartmentID', 'BatchID', 'SubjectID'] as $field) {
                if ((int) $item->$field !== (int) $data[$field]) throw ValidationException::withMessages([$field => 'The teacher and academic details of a linked makeup class must match its original class.']);
            }
        }
        $this->checkConflicts($data, $id);
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->update($data + ['updated_at' => now()]);
        return redirect()->route('makeup-classes.show', $id)->with('success', 'Makeup class updated.');
    }

    public function destroy(int $id)
    {
        $this->query()->where('a.RosterAssignmentID', $id)->firstOrFail();
        DB::table('tblRosterAssignment')->where('RosterAssignmentID', $id)->where('AssignmentType', 'Makeup Class')->delete();
        return redirect()->route('makeup-classes.index')->with('success', 'Makeup class deleted.');
    }

    protected function options(): array
    {
        return [
            'people' => DB::table('tblRosterPerson')->where('Status', 1)->where('CampusRole', 'Faculty')->orderBy('PersonName')->get(),
            'departments' => DB::table('tblDepartment')->orderBy('DepartmentName')->get(),
            'batches' => DB::table('tblBatch')->orderBy('BatchName')->get(),
            'sections' => DB::table('tblAcademicSection')->orderBy('AcademicSectionName')->get(),
            'groups' => DB::table('tblSubjectGroup')->orderBy('SubjectGroupName')->get(),
            'subjects' => DB::table('tblSubject')->orderBy('Code')->get(),
            'locations' => DB::table('tblRosterLocation')->where('Status', 1)->orderBy('LocationName')->get(),
        ];
    }

    protected function data(Request $request): array
    {
        $data = $request->validate([
            'RosterPersonID' => ['required', Rule::exists('tblRosterPerson', 'RosterPersonID')->where('Status', 1)->where('CampusRole', 'Faculty')],
            'RosterDate' => ['required', 'date'],
            'DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'BatchID' => ['required', Rule::exists('tblBatch', 'BatchID')->where('DepartmentID', $request->DepartmentID)->where('Status', 1)],
            'AcademicSectionID' => ['nullable', Rule::exists('tblAcademicSection', 'AcademicSectionID')->where('DepartmentID', $request->DepartmentID)->where('BatchID', $request->BatchID)->where('Status', 1)],
            'SubjectGroupID' => ['nullable', Rule::exists('tblSubjectGroup', 'SubjectGroupID')->where('DepartmentID', $request->DepartmentID)->where('BatchID', $request->BatchID)->where('Status', 1)],
            'SubjectID' => ['required', Rule::exists('tblSubject', 'SubjectID')->where('DepartmentID', $request->DepartmentID)],
            'RosterLocationID' => ['required', Rule::exists('tblRosterLocation', 'RosterLocationID')->where('Status', 1)],
            'StartTime' => ['required', 'date_format:H:i'], 'EndTime' => ['required', 'date_format:H:i', 'after:StartTime'],
            'Status' => ['required', Rule::in(['Active', 'Hold', 'Cancelled'])], 'Remarks' => ['nullable', 'string', 'max:255'],
        ]);
        $device = DB::table('tblRosterLocation as l')->join('tblDevice as d', 'd.DeviceID', '=', 'l.DeviceID')->where('l.RosterLocationID', $data['RosterLocationID'])->where('d.Status', 1)->value('d.DeviceID');
        if (!$device) throw ValidationException::withMessages(['RosterLocationID' => 'Select a room with an active attendance device.']);
        $grace = DB::table('tblRosterSetting')->where('id', 1)->firstOrFail();
        return $data + ['AcademicSectionID' => null, 'SubjectGroupID' => null, 'Remarks' => null, 'AssignmentType' => 'Makeup Class', 'DeviceID' => $device, 'CrossesMidnight' => false, 'EntryEarlyMinutes' => $grace->EntryEarlyMinutes, 'EntryLateMinutes' => $grace->EntryLateMinutes, 'ExitEarlyMinutes' => $grace->ExitEarlyMinutes, 'ExitLateMinutes' => $grace->ExitLateMinutes];
    }

    protected function checkConflicts(array $data, ?int $id = null): void
    {
        if ($this->conflicts($data, $id)) throw ValidationException::withMessages(['RosterPersonID' => 'The teacher has an overlapping duty.']);
        if ($this->roomConflicts($data, $id)) throw ValidationException::withMessages(['RosterLocationID' => 'The room is already booked at this time.']);
    }
}
