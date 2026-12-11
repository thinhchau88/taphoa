<?php

declare(strict_types=1);

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline browser hardening headers for every web response.
 *
 * A Content-Security-Policy is deliberately not sent: the Blade views use inline scripts and
 * styles, so a safe policy needs nonces first (see docs/security-audit.md).
 */
final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()', false);

        if ($request->isSecure() && app()->environment('production')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        // Admin, POS and customer account pages carry personal data: never cache them in shared caches.
        if ($request->is('admin', 'admin/*', 'pos', 'pos/*', 'account', 'account/*', 'tra-cuu-don-hang')) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
