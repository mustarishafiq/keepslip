<?php

use App\Http\Middleware\DemoLimits;
use App\Http\Middleware\PageData;
use App\Http\Middleware\PageHeaders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [PageHeaders::class, PageData::class, DemoLimits::class]);
        // Only believed about https. The address is not, or a visitor could dodge the login limit.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withSchedule(fn (Schedule $schedule) => $schedule->command('keepslip:remind')->everyFifteenMinutes()->withoutOverlapping(30))
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(fn (ThrottleRequestsException $e) => back()->withErrors(
            array_fill_keys(['password', 'current'], 'Too many tries. Wait a minute, then try again.')));
    })
    ->create();
