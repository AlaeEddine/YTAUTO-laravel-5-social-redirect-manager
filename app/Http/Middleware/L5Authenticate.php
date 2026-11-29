<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Authentification session du dashboard L5 (guard l5-web). */
class L5Authenticate
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::guard('l5-web')->check()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['error' => 'non_authentifie'], 401);
        }

        return redirect()->guest(route('l5.login'));
    }
}
