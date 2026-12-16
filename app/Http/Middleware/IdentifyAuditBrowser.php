<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

class IdentifyAuditBrowser
{
    public const COOKIE = 'crm_audit_browser';

    public const ATTRIBUTE = 'crm.audit_browser_id';

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->is_active) {
            return $next($request);
        }

        // Laravel's web middleware authenticates and decrypts the cookie first.
        $token = $request->cookie(self::COOKIE);
        $new = ! is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1;

        if ($new) {
            $token = bin2hex(random_bytes(32));
        }

        // Keep only a searchable public label in the audit log, not the cookie.
        $request->attributes->set(self::ATTRIBUTE, substr(hash('sha256', $token), 0, 20));

        $response = $next($request);

        if ($new && $response->getStatusCode() < 400) {
            $response->headers->setCookie(Cookie::create(self::COOKIE, $token)
                ->withExpires(now()->addDays(180))
                ->withPath('/')
                ->withHttpOnly(true)
                ->withSecure($request->isSecure() || (bool) config('session.secure'))
                ->withSameSite(Cookie::SAMESITE_LAX));
        }

        return $response;
    }
}
