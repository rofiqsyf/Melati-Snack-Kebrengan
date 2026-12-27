<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if (function_exists('header_remove')) {
            @header_remove('X-Powered-By');
        }

        $response = $next($request);

        $headers = [
            'X-Frame-Options'                   => 'SAMEORIGIN',
            'X-Content-Type-Options'            => 'nosniff',
            'Referrer-Policy'                   => 'strict-origin-when-cross-origin',
            'Permissions-Policy'                => 'geolocation=(self), microphone=(), camera=(), payment=()',
            'X-XSS-Protection'                  => '1; mode=block',
            'Cross-Origin-Opener-Policy'        => 'same-origin-allow-popups',
            'Content-Security-Policy'           => implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net",
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
                "font-src 'self' https://fonts.gstatic.com data:",
                "img-src 'self' data: https:",
                "frame-src 'self' https://maps.google.com https://www.google.com",
                "connect-src 'self' https://www.emsifa.com",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'self'",
            ]),
        ];

        foreach ($headers as $k => $v) {
            $response->headers->set($k, $v, true);
        }
        // Aktifkan HSTS otomatis ketika berjalan di HTTPS (tidak mengganggu localhost HTTP)
        if ($request->isSecure() || $request->header('X-Forwarded-Proto') === 'https') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload', true);
        }
        $response->headers->remove('X-Powered-By');

        return $response;
    }
}
