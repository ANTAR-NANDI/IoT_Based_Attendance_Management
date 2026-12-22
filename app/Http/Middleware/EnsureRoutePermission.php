<?php

namespace App\Http\Middleware;

use App\Support\PermissionCatalog;
use App\Support\SetupReadOnly;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoutePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName() ?? '';
        abort_if(SetupReadOnly::blocks($routeName), 403, 'This setup module is read-only. Adding, editing, deleting and importing are disabled.');
        $permission = PermissionCatalog::forRoute($routeName);
        abort_unless($permission && $request->user()?->hasPermission($permission), 403);
        return $next($request);
    }
}
