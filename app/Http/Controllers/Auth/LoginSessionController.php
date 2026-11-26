<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use App\Support\ActivityLog;
use App\Models\User;

class LoginSessionController extends Controller
{
    /**
     * Display the custom corporate login view.
     */
    public function create()
    {
        return view('login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);
        // Attempt authentication using the credentials stored in your users table
        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            try { $actor = User::where('email', $credentials['email'])->first(); } catch (\Throwable) { $actor = null; }
            ActivityLog::record($request, 'Authentication', 'Login', 'Failed', 'Failed login attempt', actor: $actor);
            throw ValidationException::withMessages([
                'email' => __('The provided credentials do not match our organizational records.'),
            ]);
        }

        // Regenerate session to protect against session fixation attacks
        $request->session()->regenerate();
        ActivityLog::record($request, 'Authentication', 'Login', 'Successful', 'User logged in');

        if (Auth::user()->hasPermission('dashboard.view')) return redirect()->intended(route('dashboard'));
        if (Auth::user()->role === 'employee' && Auth::user()->RosterPersonID) return redirect()->route('employee.attendance');
        foreach (['permissions.index', 'activity.index', 'roster.assignments.index', 'roster.assignments.create', 'roster.assignments.import.create', 'roster.people.index', 'roster.people.create', 'roster.people.import.create', 'holidays.index', 'holidays.create', 'makeup-classes.index', 'makeup-classes.create', 'campus-attendance.report', 'reports.roster-attendance'] as $name) {
            $permission = \App\Support\PermissionCatalog::forRoute($name);
            if ($permission && Auth::user()->hasPermission($permission)) return redirect()->route($name);
        }
        return redirect()->route('profile.edit');
    }

    /**
     * Destroy an authenticated session (Logout).
     */
    public function destroy(Request $request)
    {
        ActivityLog::record($request, 'Authentication', 'Logout', 'Successful', 'User logged out', actor: $request->user());
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
