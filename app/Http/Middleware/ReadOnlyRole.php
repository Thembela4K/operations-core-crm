<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The managing director reads everything a director reads, but writes nothing.
 *
 * Write requests are refused, apart from the few actions every signed-in user
 * needs: logging out, changing their own password, and reading notifications.
 */
class ReadOnlyRole
{
    private const ALLOWED = [
        'logout',
        'profile.password.update',
        'notifications.read',
        'notifications.read-all',
    ];

    /**
     * Approving money is the Managing Director's job, so those write actions are
     * allowed even though everything else stays read-only.
     */
    private const APPROVAL_ROUTES = [
        'requisitions.approve',
        'requisitions.reject',
        'requisitions.release-funds',
        'requisitions.in-review',
        'documents.store',
        'documents.company.store',
        'payroll.approve',
        'projects.assign',
        'documents.store',
        // Management maintains the policy library alongside Human Resources.
        'policies.store',
        'policies.update',
        'policies.destroy',
        'policies.acknowledge',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->isReadOnly()) {
            return $next($request);
        }

        if (in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $next($request);
        }

        if ($request->routeIs(self::ALLOWED)
            || $request->routeIs(self::APPROVAL_ROUTES)
            || $request->routeIs('notifications.*')) {
            return $next($request);
        }

        abort(403, 'The Managing Director has read-only access.');
    }
}
