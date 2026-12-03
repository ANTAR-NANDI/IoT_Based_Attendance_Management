<aside class="flex h-full w-64 flex-col border-r border-slate-800/80 bg-slate-950 text-slate-300">
    <div class="flex h-16 shrink-0 items-center border-b border-slate-800/80 px-4"><div class="flex min-w-0 items-center space-x-3"><img src="{{ asset('images/baiust-logo.jpeg') }}" alt="BAIUST logo" class="h-9 w-9 shrink-0 rounded-full object-cover ring-1 ring-[#d9ad2b]"><span class="truncate text-[15px] font-semibold tracking-wide text-white">BAIUST Attendance</span></div></div>
    @php
        $menu = [
            ['route' => 'dashboard', 'label' => 'Dashboard'],
            ['route' => 'permissions.index', 'label' => 'Roles & Permissions'],
            ['route' => 'activity.index', 'label' => 'Activity Log'],
            ['heading' => 'Roster Setup'],
            ['route' => 'departments.index', 'label' => 'Departments'],
            ['route' => 'designations.index', 'label' => 'Designations'],
            ['route' => 'roster.people.index', 'label' => 'Faculties'],
            ['route' => 'roster.people.create', 'label' => 'Add Employee'],
            ['route' => 'roster.people.import.create', 'label' => 'Import Employees'],
            ['heading' => 'Academic Setup'],
            ['route' => 'semesters.index', 'label' => 'Semester Management'],
            ['route' => 'sessions.index', 'label' => 'Session Management'],
            ['route' => 'batches.index', 'label' => 'Batch Management'],
            ['route' => 'department-sections.index', 'label' => 'Department Sections'],
            ['route' => 'subject-sections.index', 'label' => 'Subject Sections'],
            ['route' => 'subject-groups.index', 'label' => 'Group Management'],
            ['route' => 'subjects.index', 'label' => 'Subjects'],
            ['heading' => 'Roster Setup'],
            ['route' => 'roster.locations.index', 'label' => 'Room Setup'],
            // ['route' => 'roster.shifts.index', 'label' => 'Shift Management'],
            ['route' => 'roster.settings.edit', 'label' => 'Attendance Grace Settings'],
            ['route' => 'campus-attendance.settings', 'label' => 'Campus Entry Settings'],
            ['route' => 'roster.assignments.index', 'label' => 'Routine Setup'],
            ['route' => 'roster.assignments.create', 'label' => 'Add Roster Duty'],
            ['route' => 'roster.assignments.import.create', 'label' => 'Import Routine'],
            ['route' => 'makeup-classes.create', 'label' => 'Makeup Class Entry'],
            ['route' => 'makeup-classes.import.create', 'label' => 'Import Makeup Classes'],
            ['route' => 'makeup-classes.index', 'label' => 'Makeup Class View', 'active' => 'makeup-classes.index'],
            ['route' => 'holidays.index', 'label' => 'Holiday Management'],
            ['route' => 'holidays.create', 'label' => 'Add Holiday'],
            // ['route' => 'roster.rotation.create', 'label' => 'Security Guard Rotation'],
            ['heading' => 'Reports'],
            ['route' => 'report-settings.edit', 'label' => 'Report Settings'],
            ['route' => 'reports.makeup-classes', 'label' => 'Makeup Class Report'],
            ['route' => 'reports.first-last-punch', 'label' => 'First/Last Punch Report'],
            ['route' => 'reports.morning-yesterday-out', 'label' => 'Today Morning & Yesterday Out'],
            ['route' => 'reports.roster-attendance', 'label' => 'Roster Attendance Report'],
            ['route' => 'campus-attendance.report', 'label' => 'Daily Campus Attendance'],
            ['route' => 'reports.teacher-daily-attendance', 'label' => 'Teacher Daily Attendance'],
            ['route' => 'reports.room-attendance', 'label' => 'Room-wise Attendance'],
            ['route' => 'reports.teacher-attendance', 'label' => 'Faculty-wise Attendance'],
            ['route' => 'reports.teacher-monthly', 'label' => 'Faculty Monthly Report'],
            ['route' => 'reports.teacher-class-load', 'label' => 'Teacher Class Report'],
            ['route' => 'reports.subject-routine', 'label' => 'Subject-wise Routine Report'],
            ['route' => 'reports.teacher-exceptions', 'label' => 'Teacher Exception Report'],
        ];
        if (Auth::user()->role === 'employee' && Auth::user()->RosterPersonID) {
            array_unshift($menu, ['route' => 'employee.attendance.report', 'label' => 'My Reports', 'active' => 'employee.attendance.report*']);
            array_unshift($menu, ['route' => 'employee.attendance', 'label' => 'My Attendance', 'active' => 'employee.attendance']);
        }
    @endphp
    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-5">
        @foreach($menu as $item)
            @if(isset($item['heading']))
                <div class="px-3 pb-1 pt-3 text-[11px] font-semibold uppercase tracking-wider text-slate-500">{{ $item['heading'] }}</div>
            @else
                @php($requiredPermission = \App\Support\PermissionCatalog::forRoute($item['route']))
                @continue($requiredPermission && !Auth::user()->hasPermission($requiredPermission))
                @php($activePattern = $item['active'] ?? (str_ends_with($item['route'], '.index') ? str_replace('.index', '.*', $item['route']) : $item['route'].'*'))
                <a href="{{ route($item['route']) }}" class="block rounded-lg px-4 py-2.5 text-sm font-medium {{ request()->routeIs($activePattern) ? 'bg-indigo-600/20 text-white' : 'text-slate-400 hover:bg-slate-800/60 hover:text-white' }}">{{ $item['label'] }}</a>
            @endif
        @endforeach
    </nav>
    <div class="shrink-0 border-t border-slate-800/80 p-3">
        <a href="{{ route('profile.edit') }}" class="block rounded-lg px-4 py-2.5 text-sm font-medium {{ request()->routeIs('profile.edit') ? 'bg-indigo-600/20 text-white' : 'text-slate-400 hover:bg-slate-800/60 hover:text-white' }}">My Profile</a>
    </div>
</aside>
