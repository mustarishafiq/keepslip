<?php

namespace App\Http\Middleware;

use App\Settings;
use Closure;
use Illuminate\Http\Request;

/** The demo has no password, bot or key, so everything that would set one is closed. */
class DemoLimits
{
    private const CLOSED = ['setup', 'login', 'logout', 'settings', 'reminders', 'telegram', 'reader', 'invite', 'people/*', 'password'];

    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): mixed
    {
        if ($request->is(self::CLOSED) && $this->settings->isDemo()) {
            return redirect('/', 303)->with('notice', 'The demo has no settings');
        }

        return $next($request);
    }
}
