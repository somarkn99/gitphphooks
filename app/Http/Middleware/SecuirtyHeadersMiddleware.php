<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecuirtyHeadersMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->headers->has('Accept') || $request->headers->get('Accept') === '*/*') {
            $request->headers->set('Accept', 'application/json');
        }

        $response = $next($request);

        $response->headers->remove('X-Powered-By'); // PHP/8.3

        $response->headers->set('X-Frame-Options', 'DENY'); // SAMEORIGIN

        $response->headers->set('X-Content-Type-Options', 'nosniff'); // DENY

        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        $response->headers->set('Referrer-Policy', 'no-referrer'); // no-referrer, origin, origin-when-cross-origin, same-origin, strict-origin, strict-origin-when-cross-origin, unsafe-url

        if (config('app.env') === 'production') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains'); // HTTPS only
        }

        return $response;
    }
}
