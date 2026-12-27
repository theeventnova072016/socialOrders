<?php

namespace App\Http\Middleware;

use App\Support\BusinessPermissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireBusinessPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($request->user() && app(BusinessPermissions::class)->allows($request->user(), $permission), 403);

        return $next($request);
    }
}
