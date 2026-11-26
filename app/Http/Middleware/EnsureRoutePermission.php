<?php

namespace App\Http\Middleware;

use App\Support\PermissionCatalog;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRoutePermission
{
    public function handle(Request $request, Closure $next): Response
    {
        $permission = PermissionCatalog::forRoute($request->route()?->getName() ?? '');
        abort_unless($permission && $request->user()?->hasPermission($permission), 403);
        return $next($request);
    }
}
