<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Middleware;

/** What every page gets. */
class PageData extends Middleware
{
    public function share(Request $request): array
    {
        return [...parent::share($request), 'notice' => function () use ($request) {
            $text = $request->session()->get('notice');

            return $text === null ? null : ['id' => Str::random(8), 'text' => $text];
        }];
    }
}
