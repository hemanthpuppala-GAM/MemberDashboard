<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** For pages the team left open to every admin login: still closed to someone who may only look at the detox numbers. */
class BlockDetoxViewer
{
    public function handle(Request $request, Closure $next): Response
    {
        $may = collect($request->user()?->permissionNames());
        abort_if($may->isNotEmpty() && $may->every(fn (string $p) => str_starts_with($p, 'detox.')), 403, 'You do not have permission to do that.');

        return $next($request);
    }
}
