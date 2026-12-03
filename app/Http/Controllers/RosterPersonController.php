<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use App\Support\DailyPunches;
use Illuminate\Database\QueryException;

class RosterPersonController extends Controller
{
    public function index(Request $request)
    {
        $people = DB::table('tblRosterPerson as p')->leftJoin('tblDepartment as d', 'p.DepartmentID', '=', 'd.DepartmentID')->leftJoin('tblDesignation as des', 'p.DesignationID', '=', 'des.DesignationID')
            ->when($request->filled('search'), fn ($q) => $q->where(function ($q) use ($request) {
                $q->where('p.PersonName', 'like', "%{$request->search}%")->orWhere('p.ShortName', 'like', "%{$request->search}%")->orWhere('p.EmployeeCode', 'like', "%{$request->search}%")->orWhere('p.ZKUserID', 'like', "%{$request->search}%")->orWhere('des.DesignationName', 'like', "%{$request->search}%");
            }))
            ->select('p.*', 'd.DepartmentName as SelectedDepartment', 'des.DesignationName as SelectedDesignation')->orderBy('p.PersonName')->paginate(20)->withQueryString();

        return view('roster.people.index', compact('people'));
    }

    public function create()
    {
        return view('roster.people.form', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($data, $request) {
            $personId = DB::table('tblRosterPerson')->insertGetId($data + ['created_at' => now(), 'updated_at' => now()]);
            $this->saveEmployeeAccount($request, $personId);
            if ($request->filled('AccountEmail') && !empty($data['access_role_id'])) {
                abort_unless($request->user()->hasPermission('permissions.manage'), 403);
                app(PermissionManagementController::class)->assignRole($request, User::where('RosterPersonID', $personId)->firstOrFail(), (int) $data['access_role_id']);
            }
            $request->attributes->set('activity_record_id', $personId);
        });
        return redirect()->route($request->user()->hasPermission('employee.view') ? 'roster.people.index' : 'roster.people.create')->with('success', 'Roster person added.');
    }

    public function edit(int $id)
    {
        $person = DB::table('tblRosterPerson')->where('RosterPersonID', $id)->firstOrFail();
        return view('roster.people.form', $this->formData($person));
    }

    public function update(Request $request, int $id)
    {
        $person = DB::table('tblRosterPerson')->where('RosterPersonID', $id)->firstOrFail();
        $data = $this->validated($request, $person);
        $hadAccount = User::where('RosterPersonID', $id)->exists();
        DB::transaction(function () use ($data, $request, $id, $person, $hadAccount) {
            DB::table('tblRosterPerson')->where('RosterPersonID', $id)->update($data + ['updated_at' => now()]);
            $this->saveEmployeeAccount($request, $id);
            if (array_key_exists('access_role_id', $data) || (!$hadAccount && $request->filled('AccountEmail') && $person->access_role_id)) {
                $account = User::where('RosterPersonID', $id)->first();
                $roleId = (int) ($data['access_role_id'] ?? $person->access_role_id);
                if ($account && $roleId !== ($account->access_role_id === null ? null : (int) $account->access_role_id)) {
                    app(PermissionManagementController::class)->assignRole($request, $account, $roleId);
                }
            }
        });
        return redirect()->route('roster.people.index')->with('success', 'Roster person updated.');
    }

    public function destroy(Request $request, int $id)
    {
        try {
            $reason = DB::transaction(function () use ($id) {
                $person = DB::table('tblRosterPerson')->where('RosterPersonID', $id)->lockForUpdate()->first();
                abort_unless($person, 404);
                if (!in_array($person->CampusRole, ['Faculty', 'Staff'], true)) {
                    return 'Only faculty and employee records can be deleted here.';
                }
                if (DB::table('users')->where('RosterPersonID', $id)->exists()) {
                    return 'This employee has a linked login account. Keep the record inactive until the account is handled.';
                }
                if (DB::table('tblRosterAssignment')->where(fn ($query) => $query->where('RosterPersonID', $id)->orWhere('ProxyPersonID', $id))->exists()) {
                    return 'This employee is referenced by roster duties. Keep the record inactive to preserve those duties.';
                }
                if (DB::table('tblTeacherAttendanceCorrection')->where('RosterPersonID', $id)->exists() || DB::table('tblCampusAttendanceApproval')->where('RosterPersonID', $id)->exists()) {
                    return 'This employee has attendance corrections or approvals. Keep the record inactive to preserve attendance history.';
                }
                $biometricId = DailyPunches::biometricKey($person->ZKUserID);
                if ($biometricId !== null && DB::table('tblAttendanceLog')->where('EmployeeID', $biometricId)->exists()) {
                    return 'This employee has biometric attendance records. Keep the record inactive to preserve attendance history.';
                }
                if ($person->SourceTeacherID && DB::table('tblTeacher')->where('TeacherID', $person->SourceTeacherID)->exists()) {
                    return 'This employee is linked to a legacy teacher record. Keep the record inactive until that link is reviewed.';
                }
                DB::table('tblRosterPerson')->where('RosterPersonID', $id)->delete();
                return null;
            });
        } catch (QueryException $exception) {
            report($exception);
            return back()->with('error', 'This employee could not be deleted. Check for related records and keep them inactive if necessary.');
        }

        return $reason ? back()->with('error', $reason) : redirect()->route($request->user()->hasPermission('employee.view') ? 'roster.people.index' : 'profile.edit')->with('success', 'Employee permanently deleted.');
    }

    private function validated(Request $request, $person = null): array
    {
        $account = $person ? User::where('RosterPersonID', $person->RosterPersonID)->first() : null;
        $data = $request->validate([
            'EmployeeCode' => ['nullable', 'max:50', Rule::unique('tblRosterPerson', 'EmployeeCode')->ignore($person?->RosterPersonID, 'RosterPersonID')],
            'PersonName' => ['required', 'max:150'],
            'ShortName' => ['nullable', 'max:30'],
            'DepartmentID' => ['required', 'exists:tblDepartment,DepartmentID'],
            'DesignationID' => ['required', 'exists:tblDesignation,DesignationID'],
            'ZKUserID' => ['nullable', 'max:50', Rule::unique('tblRosterPerson', 'ZKUserID')->ignore($person?->RosterPersonID, 'RosterPersonID')],
            'WorkMode' => ['required', Rule::in(['Normal', 'Roster', 'Both'])],
            'Status' => ['required', 'boolean'],
            'AccountEmail' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($account?->id)],
            'AccountPassword' => [$account ? 'nullable' : 'required_with:AccountEmail', 'nullable', 'string', 'min:8', 'confirmed'],
            'AccessRoleID' => [$person ? 'sometimes' : 'required', 'nullable', 'integer', 'exists:access_roles,id'],
        ]);

        $personRoleId = $person?->access_role_id;
        if (array_key_exists('AccessRoleID', $data) && $data['AccessRoleID'] !== null) {
            $role = DB::table('access_roles')->where('id', $data['AccessRoleID'])->first();
            if (!$role->attendance_category) throw \Illuminate\Validation\ValidationException::withMessages(['AccessRoleID' => 'Set an attendance category for this role in Roles & Permissions first.']);
            $changed = !$person || (int) $personRoleId !== (int) $role->id;
            if ($account && $changed && !$request->user()->hasPermission('permissions.manage')) abort(403);
            $data['CampusRole'] = $changed ? $role->attendance_category : $person->CampusRole;
            if ($changed) $data['access_role_id'] = $role->id;
        } elseif ($person) {
            $data['CampusRole'] = $person->CampusRole;
        } else {
            throw \Illuminate\Validation\ValidationException::withMessages(['AccessRoleID' => 'Select a role.']);
        }

        if ($account && ($request->filled('AccountPassword') || ($request->filled('AccountEmail') && $request->input('AccountEmail') !== $account->email))) {
            $hasBackOfficeAccess = $account->role !== 'employee' || $account->access_role_id || collect(json_decode($account->permission_overrides ?? '{}', true) ?: [])->contains(true);
            if ($hasBackOfficeAccess && (!$request->user()->isSuperAdmin() || $account->isSuperAdmin())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['AccountEmail' => 'Only a super admin may change credentials for an account with administrative access.']);
            }
        }

        // Account credentials are stored in the users table, never on the
        // roster-person record. Keeping them out of this payload also avoids
        // inserting an unhashed password into the roster table.
        return Arr::except($data, ['AccountEmail', 'AccountPassword', 'AccountPassword_confirmation', 'AccessRoleID'])
            + $this->names($request)
            + ['RunsRoster' => $request->WorkMode !== 'Normal'];
    }

    private function saveEmployeeAccount(Request $request, int $personId): void
    {
        $email = $request->input('AccountEmail');
        $account = User::where('RosterPersonID', $personId)->first();
        if (!$email) return;
        $person = DB::table('tblRosterPerson')->where('RosterPersonID', $personId)->first();
        // Updating a person's details must not silently change an existing
        // account's role. New accounts still receive the restricted default.
        $attributes = ['name' => $person->PersonName, 'email' => $email, 'RosterPersonID' => $personId];
        if (!$account) $attributes['role'] = 'employee';
        if ($request->filled('AccountPassword')) $attributes['password'] = Hash::make($request->input('AccountPassword'));
        if ($account) $account->forceFill($attributes)->save();
        else User::create($attributes);
    }

    private function formData($person = null): array
    {
        $account = $person ? User::where('RosterPersonID', $person->RosterPersonID)->first() : null;
        $canAssignRole = !$account || (auth()->user()->hasPermission('permissions.manage') && auth()->id() !== $account->id && !$account->isSuperAdmin());
        return ['person' => $person, 'account' => $account, 'canAssignRole' => $canAssignRole, 'accessRoles' => DB::table('access_roles')->orderBy('name')->get(['id', 'name', 'attendance_category']), 'departments' => DB::table('tblDepartment')->where('Status', 1)->orderBy('DepartmentName')->get(), 'designations' => DB::table('tblDesignation')->where('Status', 1)->orderBy('DesignationName')->get()];
    }
    private function names(Request $request): array { return ['RoleName' => DB::table('tblDesignation')->where('DesignationID', $request->DesignationID)->value('DesignationName'), 'DepartmentName' => DB::table('tblDepartment')->where('DepartmentID', $request->DepartmentID)->value('DepartmentName')]; }
}
