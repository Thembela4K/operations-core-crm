<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a department from a part of the system, while letting every other
 * department through. Used to keep MIS and GIS out of the sales documents.
 */
class DenyDepartments
{
    public function handle(Request $request, Closure $next, string ...$departments): Response
    {
        $user = $request->user();
        $name = (string) $user?->department?->name;

        foreach ($departments as $department) {
            if ($name !== '' && Str::contains(Str::lower($name), Str::lower($department))) {
                abort(403, 'Your department does not have access to this section.');
            }
        }

        return $next($request);
    }
}
