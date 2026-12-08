<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a role out of one part of the system while leaving the rest intact.
 */
class DenyRoles
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if ($user !== null && $user->hasRole(...$roles)) {
            abort(403, 'Your role does not have access to this section.');
        }

        return $next($request);
    }
}
