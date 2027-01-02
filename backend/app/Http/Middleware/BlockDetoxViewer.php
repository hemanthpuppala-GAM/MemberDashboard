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
        abort_if(collect($request->user()?->permissionNames())->every(fn (string $p) => str_starts_with($p, 'detox.')), 403, 'You do not have permission to do that.');

        return $next($request);
    }
}
