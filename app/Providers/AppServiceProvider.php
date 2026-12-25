<?php

namespace App\Providers;

use App\DemoReader;
use App\Settings;
use App\Telegram\Telegram;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Keepslip\OpenRouterReader;
use Keepslip\ReceiptReader;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Without the host, pages also work behind a proxy that adds https.
        Vite::createAssetPathsUsing(fn (string $path) => "/$path");
    }

    public function register(): void
    {
        $this->app->bind(ReceiptReader::class, fn () => app(Settings::class)->isDemo() ? new DemoReader : new OpenRouterReader(app(Settings::class)->get('model'), app(Settings::class)->get('openrouter_key') ?? ''));
        $this->app->bind(Telegram::class, fn () => new Telegram(app(Settings::class)->get('telegram_token') ?? ''));
    }
}
