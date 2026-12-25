<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

/** What every page gets. */
class PageData extends Middleware
{
    public function share(Request $request): array
    {
        return [...parent::share($request), 'notice' => fn () => $request->session()->get('notice')];
    }
}
