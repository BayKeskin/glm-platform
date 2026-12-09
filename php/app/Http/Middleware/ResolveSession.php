<?php

namespace App\Http\Middleware;

use App\Auth\Sessions;
use Closure;
use Illuminate\Http\Request;

/** Her istekte oturumu çözer: $request->attributes->get('qlm.session') (SessionRef|null). */
class ResolveSession
{
    public function handle(Request $request, Closure $next)
    {
        $request->attributes->set('qlm.session', Sessions::resolve($request));

        return $next($request);
    }
}
