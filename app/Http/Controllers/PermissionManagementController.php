<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PermissionCatalog;
use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PermissionManagementController extends Controller
{
    public function index()
    {
        return view('permissions.index', [
            'users' => DB::table('users as u')->leftJoin('access_roles as r', 'r.id', '=', 'u.access_role_id')->select('u.id', 'u.name', 'u.email', 'u.role', 'r.name as access_role')->orderBy('u.name')->paginate(30, ['*'], 'users_page'),
            'roles' => DB::table('access_roles')->orderBy('name')->get(),
            'audit' => DB::table('access_audit_log as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')->select('a.*', 'u.name as actor')->orderByDesc('a.id')->limit(50)->get(),
        ]);
    }

    public function createRole() { return view('permissions.role-form', ['item' => null, 'groups' => PermissionCatalog::groups(), 'selected' => []]); }
    public function editRole(int $id)
    {
        $item = DB::table('access_roles')->where('id', $id)->firstOrFail();
        return view('permissions.role-form', ['item' => $item, 'groups' => PermissionCatalog::groups(), 'selected' => json_decode($item->permissions, true) ?: []]);
    }

    public function storeRole(Request $request)
    {
        $data = $this->roleData($request);
        DB::transaction(function () use ($request, $data) {
            $id = DB::table('access_roles')->insertGetId($data + ['is_system' => false, 'created_at' => now(), 'updated_at' => now()]);
            $this->audit($request, 'role.created', 'role', $id, null, $data);
        });
        return redirect()->route('permissions.index')->with('success', 'Role created.');
    }

    public function updateRole(Request $request, int $id)
    {
        $item = DB::table('access_roles')->where('id', $id)->firstOrFail();
        if (!$request->user()->isSuperAdmin() && ($item->is_system || (int) $request->user()->access_role_id === $id)) abort(403, 'You cannot modify a system role or your own role.');
        if (!$request->user()->isSuperAdmin()) {
            foreach (User::where('access_role_id', $id)->get() as $member) $this->guardUser($request, $member);
        }
        $data = $this->roleData($request, $id);
        if (!empty($data['attendance_category']) && $data['attendance_category'] !== $item->attendance_category && \Illuminate\Support\Facades\Schema::hasTable('students')) {
            $people = DB::table('tblRosterPerson')->where('access_role_id', $id);
            if (($data['attendance_category'] === 'Student' && (clone $people)->where('CampusRole', '!=', 'Student')->exists()) || ($data['attendance_category'] !== 'Student' && (clone $people)->where('CampusRole', 'Student')->exists())) {
                throw ValidationException::withMessages(['attendance_category' => 'A role assigned to employees cannot be changed to Student, or vice versa. Reassign those people first.']);
            }
        }
        DB::transaction(function () use ($request, $item, $id, $data) {
            DB::table('access_roles')->where('id', $id)->update($data + ['updated_at' => now()]);
            if (!empty($data['attendance_category']) && $data['attendance_category'] !== $item->attendance_category) {
                DB::table('tblRosterPerson')->where('access_role_id', $id)->update(['CampusRole' => $data['attendance_category'], 'updated_at' => now()]);
            }
            $this->audit($request, 'role.updated', 'role', $id, $item, $data);
        });
        return redirect()->route('permissions.index')->with('success', 'Role updated.');
    }

    public function deleteRole(Request $request, int $id)
    {
        $item = DB::table('access_roles')->where('id', $id)->firstOrFail();
        if ($item->is_system) return back()->with('error', 'System roles cannot be deleted.');
        if (DB::table('users')->where('access_role_id', $id)->exists() || DB::table('tblRosterPerson')->where('access_role_id', $id)->exists()) return back()->with('error', 'Reassign users and employees before deleting this role.');
        DB::transaction(function () use ($request, $item, $id) { DB::table('access_roles')->where('id', $id)->delete(); $this->audit($request, 'role.deleted', 'role', $id, $item, null); });
        return back()->with('success', 'Role deleted.');
    }

    public function editUser(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $this->guardUser($request, $user);
        $roles = DB::table('access_roles')->orderBy('name')->get();
        $overrides = json_decode($user->permission_overrides ?? '{}', true) ?: [];
        $effective = array_filter(PermissionCatalog::keys(), fn ($permission) => $user->hasPermission($permission));
        return view('permissions.user-form', ['target' => $user, 'roles' => $roles, 'groups' => PermissionCatalog::groups(), 'overrides' => $overrides, 'effective' => $effective]);
    }

    public function updateUser(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $this->guardUser($request, $user);
        $data = $request->validate(['access_role_id' => ['nullable', 'exists:access_roles,id'], 'overrides' => ['nullable', 'array'], 'overrides.*' => [Rule::in(['inherit', 'allow', 'deny'])]]);
        $supplied = $data['overrides'] ?? [];
        if (array_diff(array_keys($supplied), PermissionCatalog::keys())) throw ValidationException::withMessages(['overrides' => 'Unknown permission.']);
        $overrides = [];
        foreach ($supplied as $key => $value) if ($value !== 'inherit') $overrides[$key] = $value === 'allow';
        $rolePermissions = empty($data['access_role_id']) ? [] : json_decode(DB::table('access_roles')->where('id', $data['access_role_id'])->value('permissions') ?? '[]', true);
        foreach (PermissionCatalog::keys() as $permission) {
            $effective = $overrides[$permission] ?? in_array($permission, $rolePermissions, true);
            if ($effective && !$request->user()->hasPermission($permission)) throw ValidationException::withMessages(['access_role_id' => 'You cannot grant a permission you do not possess.']);
        }
        $before = ['access_role_id' => $user->access_role_id, 'overrides' => json_decode($user->permission_overrides ?? '{}', true)];
        $after = ['access_role_id' => $data['access_role_id'] ?? null, 'overrides' => $overrides];
        if ($user->RosterPersonID && $after['access_role_id'] && (int) $after['access_role_id'] !== (int) $user->access_role_id && !DB::table('access_roles')->where('id', $after['access_role_id'])->value('attendance_category')) {
            throw ValidationException::withMessages(['access_role_id' => 'Set an attendance category for this role first.']);
        }
        if ($user->RosterPersonID && $after['access_role_id'] && \Illuminate\Support\Facades\Schema::hasTable('students')) {
            $category = DB::table('access_roles')->where('id', $after['access_role_id'])->value('attendance_category');
            $personCategory = DB::table('tblRosterPerson')->where('RosterPersonID', $user->RosterPersonID)->value('CampusRole');
            if ($category && (($category === 'Student') !== ($personCategory === 'Student'))) throw ValidationException::withMessages(['access_role_id' => 'Student and employee identities must be managed separately.']);
        }
        DB::transaction(function () use ($request, $user, $before, $after) {
            DB::table('users')->where('id', $user->id)->update(['access_role_id' => $after['access_role_id'], 'permission_overrides' => json_encode($after['overrides']), 'updated_at' => now()]);
            $category = $after['access_role_id'] ? DB::table('access_roles')->where('id', $after['access_role_id'])->value('attendance_category') : null;
            if ($user->RosterPersonID && $category) DB::table('tblRosterPerson')->where('RosterPersonID', $user->RosterPersonID)->update(['access_role_id' => $after['access_role_id'], 'CampusRole' => $category, 'updated_at' => now()]);
            elseif ($user->RosterPersonID && !$after['access_role_id']) DB::table('tblRosterPerson')->where('RosterPersonID', $user->RosterPersonID)->update(['access_role_id' => null, 'updated_at' => now()]);
            $this->audit($request, 'user.permissions.updated', 'user', $user->id, $before, $after);
        });
        return redirect()->route('permissions.index')->with('success', 'User permissions updated.');
    }

    /** Assign a role without changing the user's individual permission overrides. */
    public function assignRole(Request $request, User $user, ?int $roleId): void
    {
        abort_unless($request->user()->hasPermission('permissions.manage'), 403);
        $this->guardUser($request, $user);
        $overrides = json_decode($user->permission_overrides ?? '{}', true) ?: [];
        $rolePermissions = $roleId ? json_decode(DB::table('access_roles')->where('id', $roleId)->value('permissions') ?? '[]', true) ?: [] : [];
        foreach (PermissionCatalog::keys() as $permission) {
            if (($overrides[$permission] ?? in_array($permission, $rolePermissions, true)) && !$request->user()->hasPermission($permission)) {
                throw ValidationException::withMessages(['AccessRoleID' => 'You cannot grant a permission you do not possess.']);
            }
        }
        $before = ['access_role_id' => $user->access_role_id, 'overrides' => $overrides];
        $after = ['access_role_id' => $roleId, 'overrides' => $overrides];
        DB::table('users')->where('id', $user->id)->update(['access_role_id' => $roleId, 'updated_at' => now()]);
        $this->audit($request, 'user.role.updated', 'user', $user->id, $before, $after);
    }

    /** Remove an explicitly selected employee login without removing the employee. */
    public function deleteEmployeeAccount(Request $request, User $user): void
    {
        abort_unless($request->user()->hasPermission('permissions.manage'), 403);
        $this->removeEmployeeAccount($request, $user);
    }

    /** Employee deletion also removes its ordinary login; privileged accounts remain protected. */
    public function deleteAccountWithEmployee(Request $request, User $user): void
    {
        abort_unless($request->user()->hasPermission('employee.delete'), 403);
        $this->removeEmployeeAccount($request, $user);
    }

    private function removeEmployeeAccount(Request $request, User $user): void
    {
        $this->guardUser($request, $user);
        $hasBackOfficeAccess = $user->role !== 'employee' || $user->access_role_id || collect(json_decode($user->permission_overrides ?? '{}', true) ?: [])->contains(true);
        if ($hasBackOfficeAccess && !$request->user()->isSuperAdmin()) {
            throw ValidationException::withMessages(['remove_account' => 'Only a super admin may remove an account with administrative access.']);
        }
        if ((\Illuminate\Support\Facades\Schema::hasTable('tblCampusAttendanceApproval') && DB::table('tblCampusAttendanceApproval')->where('ApprovedByUserID', $user->id)->exists()) || (\Illuminate\Support\Facades\Schema::hasTable('tblTeacherAttendanceCorrection') && DB::table('tblTeacherAttendanceCorrection')->where('CorrectedByUserID', $user->id)->exists())) {
            throw ValidationException::withMessages(['remove_account' => 'This login is recorded as the author of attendance approvals or corrections and cannot be deleted.']);
        }
        $before = ['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'access_role_id' => $user->access_role_id, 'RosterPersonID' => $user->RosterPersonID];
        $id = $user->id;
        try {
            $user->delete();
        } catch (\Illuminate\Database\QueryException $exception) {
            report($exception);
            throw ValidationException::withMessages(['remove_account' => 'The login account could not be removed because it may be referenced by other records. No changes were saved.']);
        }
        $this->audit($request, 'user.account.deleted', 'user', $id, $before, null);
    }

    private function roleData(Request $request, ?int $id = null): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('access_roles', 'name')->ignore($id)], 'attendance_category' => ['nullable', Rule::in(['Faculty', 'Staff', 'Visitor', 'Student'])], 'permissions' => ['nullable', 'array'], 'permissions.*' => [Rule::in(PermissionCatalog::keys())]]);
        $permissions = array_values(array_unique($data['permissions'] ?? []));
        foreach ($permissions as $permission) if (!$request->user()->hasPermission($permission)) throw ValidationException::withMessages(['permissions' => 'You cannot grant a permission you do not possess.']);
        $result = ['name' => $data['name'], 'permissions' => json_encode($permissions)];
        if (array_key_exists('attendance_category', $data)) $result['attendance_category'] = $data['attendance_category'];
        return $result;
    }

    private function guardUser(Request $request, User $target): void
    {
        if ($request->user()->id === $target->id) abort(403, 'You cannot change your own permissions.');
        if ($target->isSuperAdmin()) abort(403, 'Super-admin access cannot be changed here.');
        if (!$request->user()->isSuperAdmin()) {
            foreach (PermissionCatalog::keys() as $permission) {
                if ($target->hasPermission($permission) && !$request->user()->hasPermission($permission)) abort(403, 'You cannot manage a user with permissions you do not possess.');
            }
        }
    }

    private function audit(Request $request, string $action, string $type, int $id, mixed $before, mixed $after): void
    {
        try {
            DB::table('access_audit_log')->insert(['actor_id' => $request->user()->id, 'actor_name' => $request->user()->name, 'action' => $action, 'target_type' => $type, 'target_id' => $id, 'before_data' => $before === null ? null : json_encode($before), 'after_data' => $after === null ? null : json_encode($after), 'created_at' => now()]);
        } catch (\Throwable $exception) {
            try { \Illuminate\Support\Facades\Log::warning('Legacy permission audit write failed', ['exception_type' => get_class($exception)]); } catch (\Throwable) {}
        }
        ActivityLog::record($request, 'Permissions', 'Permission Change', 'Successful', $action.' · '.$type, (string) $id, $before, $after);
    }
}
