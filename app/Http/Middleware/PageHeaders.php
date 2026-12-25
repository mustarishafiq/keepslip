<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PageHeaders
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        // Pages can hold an invite link, so no copy is kept.
        $response->headers->set('Cache-Control', $response instanceof BinaryFileResponse && $request->is('receipts/*') ? 'private, max-age=3600' : 'no-store, private');
        if (! app()->isLocal()) {
            $response->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data:; font-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
        }

        return $response;
    }
}
