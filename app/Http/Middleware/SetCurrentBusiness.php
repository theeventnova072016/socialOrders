<?php

namespace App\Http\Middleware;

use App\Support\CurrentBusiness;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCurrentBusiness
{
    public function handle(Request $request, Closure $next, string $mode = 'required'): Response
    {
        $user = $request->user();
        $business = $user?->businesses()->wherePivot('is_active', true)->first()
            ?? $user?->businesses()->where('businesses.owner_id', $user->id)->first();

        if ($business) {
            abort_if($business->is_suspended, 403, 'This business is suspended. Contact SocialOrder support for details.');
            app(CurrentBusiness::class)->set($business);
        } elseif ($user && $user->businesses()->exists()) {
            abort(403, 'This business membership is inactive.');
        } elseif ($mode === 'required') {
            abort(403, 'No business is associated with this account.');
        }

        return $next($request);
    }
}
