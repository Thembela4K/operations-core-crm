<?php

namespace App\Http\Middleware;

use App\Services\DepartmentAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks a department from a part of the system, while letting every other
 * department through. Used to keep MIS and GIS out of the sales documents.
 */
class DenyDepartments
{
    public function handle(Request $request, Closure $next, string ...$departments): Response
    {
        abort_if(
            DepartmentAccess::isExcluded($request->user(), ...$departments),
            403,
            'Your department does not have access to this section.',
        );

        return $next($request);
    }
}
