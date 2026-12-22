@auth
@php
    $permissionRouteRules = [];
    foreach (app('router')->getRoutes() as $permissionRoute) {
        if (!in_array('route.permission', $permissionRoute->gatherMiddleware(), true)) continue;
        $permissionName = \App\Support\PermissionCatalog::forRoute($permissionRoute->getName() ?? '');
        $readOnlyBlocked = \App\Support\SetupReadOnly::blocks($permissionRoute->getName() ?? '');
        $permissionRouteRules[] = ['uri' => $permissionRoute->uri(), 'methods' => $permissionRoute->methods(), 'allowed' => !$readOnlyBlocked && $permissionName && auth()->user()->hasPermission($permissionName)];
    }
    $applicationBaseUrl = url('/');
@endphp
<script>
(() => {
    const rules = @json($permissionRouteRules);
    const applicationBase = new URL(@json($applicationBaseUrl), location.href);
    const basePath = applicationBase.pathname.replace(/\/$/, '');
    const patterns = rules.map(rule => {
        const path = rule.uri.split('/').map(segment => /^\{[^}]+\}$/.test(segment) ? '[^/]+' : segment.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('/');
        return {...rule, pattern: new RegExp('^/' + path + '/?$')};
    });
    function allowed(url, method) {
        try {
            const target = new URL(url, location.href);
            if (target.origin !== location.origin) return true;
            let path = target.pathname;
            if (basePath && (path === basePath || path.startsWith(basePath + '/'))) path = path.slice(basePath.length) || '/';
            const rule = patterns.find(item => item.methods.includes(method) && item.pattern.test(path));
            return !rule || rule.allowed;
        } catch (_) { return true; }
    }
    function updateControls(root = document) {
        root.querySelectorAll('a[href]').forEach(link => {
            if (link.getAttribute('href').startsWith('#')) return;
            if (!allowed(link.href, 'GET')) { link.removeAttribute('href'); link.setAttribute('aria-disabled', 'true'); link.classList.add('opacity-50', 'cursor-not-allowed'); }
        });
        root.querySelectorAll('form').forEach(form => {
            const method = (form.querySelector('input[name="_method"]')?.value || form.method || 'GET').toUpperCase();
            if (!allowed(form.action, method)) form.style.setProperty('display', 'none', 'important');
        });
    }
    document.addEventListener('DOMContentLoaded', () => updateControls());
})();
</script>
@endauth
