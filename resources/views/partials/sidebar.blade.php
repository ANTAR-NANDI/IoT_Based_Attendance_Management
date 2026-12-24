<aside class="flex h-full w-64 flex-col border-r border-slate-800/80 bg-slate-950 text-slate-300">
    <div class="flex h-16 shrink-0 items-center border-b border-slate-800/80 px-4"><div class="flex min-w-0 items-center space-x-3"><img src="{{ asset('images/baiust-logo.jpeg') }}" alt="BAIUST logo" class="h-9 w-9 shrink-0 rounded-full object-cover ring-1 ring-[#d9ad2b]"><span class="truncate text-[15px] font-semibold tracking-wide text-white">BAIUST Attendance</span></div></div>
    @php
        $menu = [
            ['route' => 'dashboard', 'label' => 'Dashboard'],
            ['route' => 'permissions.index', 'label' => 'Roles & Permissions'],
            ['route' => 'activity.index', 'label' => 'Activity Log'],
            ['heading' => 'Faculty Setup'],
            ['route' => 'departments.index', 'label' => 'Departments'],
            ['route' => 'designations.index', 'label' => 'Designations'],
            ['route' => 'roster.people.index', 'label' => 'Faculties'],
            ['route' => 'roster.people.create', 'label' => 'Add Faculty'],
            ['route' => 'roster.people.import.create', 'label' => 'Import Faculties'],
            ['heading' => 'Academic Setup'],
            ['route' => 'semesters.index', 'label' => 'Semester Management'],
            ['route' => 'sessions.index', 'label' => 'Session Management'],
            ['route' => 'batches.index', 'label' => 'Batch Management'],
            ['route' => 'department-sections.index', 'label' => 'Department Sections'],
            ['route' => 'subject-sections.index', 'label' => 'Subject Sections'],
            ['route' => 'subject-groups.index', 'label' => 'Group Management'],
            ['route' => 'subjects.index', 'label' => 'Subjects'],
            ['heading' => 'Student Management'],
            ['route' => 'students.index', 'label' => 'Students'],
            ['route' => 'students.create', 'label' => 'Add Student'],
            ['route' => 'students.import.create', 'label' => 'Import Students'],
            ['route' => 'student-enrollments.index', 'label' => 'Subject Enrollments'],
            ['route' => 'student-enrollments.create', 'label' => 'Enroll Student'],
            ['route' => 'student-enrollments.bulk.create', 'label' => 'Enroll Batch'],
            ['heading' => 'Roster Setup'],
            ['route' => 'roster.locations.index', 'label' => 'Room Setup'],
            // ['route' => 'roster.shifts.index', 'label' => 'Shift Management'],
            ['route' => 'roster.settings.edit', 'label' => 'Attendance Grace Settings'],
            ['route' => 'campus-attendance.settings', 'label' => 'Campus Entry Settings'],
            ['route' => 'roster.assignments.index', 'label' => 'Routine Setup'],
            ['route' => 'roster.assignments.bulk.edit', 'label' => 'Bulk Routine Update'],
            ['route' => 'roster.assignments.excel.export', 'label' => 'Routine Data Export'],
            ['route' => 'roster.assignments.data-delete.index', 'label' => 'Routine Data Delete'],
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
        $sectionColors = [
            'default' => ['heading' => 'text-sky-300', 'dot' => 'bg-sky-400', 'active' => 'bg-sky-500/20 ring-sky-400/30'],
            'Faculty Setup' => ['heading' => 'text-cyan-300', 'dot' => 'bg-cyan-400', 'active' => 'bg-cyan-500/20 ring-cyan-400/30'],
            'Roster Setup' => ['heading' => 'text-sky-300', 'dot' => 'bg-sky-400', 'active' => 'bg-sky-500/20 ring-sky-400/30'],
            'Academic Setup' => ['heading' => 'text-amber-300', 'dot' => 'bg-amber-400', 'active' => 'bg-amber-500/20 ring-amber-400/30'],
            'Student Management' => ['heading' => 'text-emerald-300', 'dot' => 'bg-emerald-400', 'active' => 'bg-emerald-500/20 ring-emerald-400/30'],
            'Reports' => ['heading' => 'text-violet-300', 'dot' => 'bg-violet-400', 'active' => 'bg-violet-500/20 ring-violet-400/30'],
        ];
        $sections = [['heading' => null, 'items' => []]];
        $currentRouteHasMenuItem = collect($menu)->contains(fn ($item) => isset($item['route']) && request()->routeIs($item['route']));
        foreach ($menu as $item) {
            if (isset($item['heading'])) {
                $sections[] = ['heading' => $item['heading'], 'items' => []];
                continue;
            }
            if (\App\Support\SetupReadOnly::blocks($item['route'])) continue;
            if ($item['route'] === 'roster.assignments.bulk.edit' && !Auth::user()->hasPermission('routine.view')) continue;
            if ($item['route'] === 'roster.assignments.data-delete.index' && !Auth::user()->hasPermission('routine.view')) continue;
            $requiredPermission = \App\Support\PermissionCatalog::forRoute($item['route']);
            if ($requiredPermission && !Auth::user()->hasPermission($requiredPermission)) continue;
            $item['activePattern'] = $item['active'] ?? (str_ends_with($item['route'], '.index') ? str_replace('.index', '.*', $item['route']) : $item['route'].'*');
            $item['isActive'] = request()->routeIs($item['route']) || (!$currentRouteHasMenuItem && request()->routeIs($item['activePattern']));
            $sections[array_key_last($sections)]['items'][] = $item;
        }
    @endphp
    <style>.sidebar-module > summary { list-style: none; cursor: pointer; } .sidebar-module > summary::-webkit-details-marker { display: none; } .sidebar-chevron { transition: transform .15s ease; } .sidebar-module[open] .sidebar-chevron { transform: rotate(180deg); }</style>
    <nav class="flex-1 space-y-1 overflow-y-auto px-3 py-5">
        @foreach($sections as $section)
            @continue(empty($section['items']))
            @php($sectionColor = $sectionColors[$section['heading'] ?? 'default'] ?? $sectionColors['default'])
            @if($section['heading'] === null)
                @foreach($section['items'] as $item) @include('partials.sidebar-link', ['item' => $item, 'sectionColor' => $sectionColor]) @endforeach
            @else
                @php($sectionActive = collect($section['items'])->contains(fn ($item) => $item['isActive']))
                <details class="sidebar-module" @if($sectionActive) open @endif>
                    <summary class="flex items-center gap-2 rounded-lg px-3 py-3 text-[11px] font-bold uppercase tracking-wider hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white {{ $sectionColor['heading'] }}"><span aria-hidden="true" class="h-2 w-2 shrink-0 rounded-full {{ $sectionColor['dot'] }}"></span><span class="flex-1">{{ $section['heading'] }}</span><svg aria-hidden="true" class="sidebar-chevron h-4 w-4" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2"><path d="m5 7 5 5 5-5"/></svg></summary>
                    <div class="space-y-1 pb-1">@foreach($section['items'] as $item) @include('partials.sidebar-link', ['item' => $item, 'sectionColor' => $sectionColor]) @endforeach</div>
                </details>
            @endif
        @endforeach
    </nav>
    <div class="shrink-0 border-t border-slate-800/80 p-3">
        <a href="{{ route('profile.edit') }}" class="block rounded-lg px-4 py-2.5 text-sm font-medium {{ request()->routeIs('profile.edit') ? 'bg-indigo-600/20 text-white' : 'text-slate-400 hover:bg-slate-800/60 hover:text-white' }}">My Profile</a>
    </div>
</aside>
<script>
    document.querySelectorAll('.sidebar-module').forEach((section) => {
        const summary = section.querySelector('summary');
        let animation = null;
        let targetOpen = section.open;

        summary.addEventListener('click', (event) => {
            if (!section.animate || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            event.preventDefault();
            const startHeight = section.getBoundingClientRect().height;
            targetOpen = !targetOpen;
            if (animation) animation.cancel();
            section.style.height = `${startHeight}px`;
            section.style.overflow = 'hidden';
            if (targetOpen) section.open = true;
            const endHeight = targetOpen ? section.scrollHeight : summary.offsetHeight;
            animation = section.animate({ height: [`${startHeight}px`, `${endHeight}px`] }, { duration: 850, easing: 'ease-in-out' });
            animation.onfinish = () => {
                section.open = targetOpen;
                section.style.height = '';
                section.style.overflow = '';
                animation = null;
            };
        });
    });
</script>
