<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The admin section does not exist for anyone else: a visitor who is not an administrator gets the ordinary "not found" page. */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $user->is_admin && ! $user->isSuspended(), 404);

        return $next($request);
    }
}
