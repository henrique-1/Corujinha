<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff', false);
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()', false);

        if ($request->isSecure() || app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains', false);
        }

        $isLocal = app()->isLocal();
        $viteHttp = $isLocal ? ' http://localhost:5173 http://127.0.0.1:5173' : '';
        $viteWs = $isLocal ? ' ws://localhost:5173 ws://127.0.0.1:5173' : '';

        $csp = implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.clarity.ms https://scripts.clarity.ms https://*.clarity.ms{$viteHttp}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$viteHttp}",
            "font-src 'self' data: https://fonts.bunny.net{$viteHttp}",
            "img-src 'self' data: blob: https:{$viteHttp}",
            "media-src 'self' data: blob: https://static.blockly.com",
            "connect-src 'self' ws: wss: https://www.clarity.ms https://*.clarity.ms https://static.blockly.com{$viteHttp}{$viteWs}",
            "worker-src 'self' blob:",
            "frame-src 'self' https://*.clarity.ms",
            "frame-ancestors 'self'",
            "base-uri 'self'",
            "object-src 'none'",
        ]);
        $response->headers->set('Content-Security-Policy', $csp, false);

        return $response;
    }
}
