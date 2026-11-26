<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards the whole app with one shared password. A browser that knew the password
 * carries a cookie with its fingerprint, so changing the password locks everyone out again.
 */
class RequireAccessPassword
{
    public const COOKIE = 'retro_access';

    /**
     * How long a browser stays let in, in minutes (30 days).
     */
    public const COOKIE_MINUTES = 60 * 24 * 30;

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::isEnabled() || $request->routeIs('access', 'access.store') || self::hasAccess($request)) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(Response::HTTP_UNAUTHORIZED, 'Wymagane hasło dostępu.');
        }

        return redirect()->guest(route('access'));
    }

    public static function isEnabled(): bool
    {
        return filled(config('app.access_password'));
    }

    /**
     * A value that identifies the current password without revealing it.
     */
    public static function fingerprint(): string
    {
        return hash_hmac('sha256', (string) config('app.access_password'), (string) config('app.key'));
    }

    private static function hasAccess(Request $request): bool
    {
        return hash_equals(self::fingerprint(), (string) $request->cookie(self::COOKIE));
    }
}
