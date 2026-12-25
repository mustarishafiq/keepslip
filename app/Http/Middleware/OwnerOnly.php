<?php

namespace App\Http\Middleware;

use App\Settings;
use Closure;
use Illuminate\Http\Request;

class OwnerOnly
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($this->settings->isDemo()) {
            return $next($request);
        }
        $password = $this->settings->get('password');
        if ($password === null) {
            return redirect('/setup');
        }
        // Tied to the password, so changing it logs out every other browser.
        if (! hash_equals(hash('sha256', $password), (string) $request->session()->get('owner'))) {
            return redirect('/login');
        }

        return $next($request);
    }
}
