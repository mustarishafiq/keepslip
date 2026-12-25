<?php

namespace App\Providers;

use App\Telegram\Telegram;
use Illuminate\Support\ServiceProvider;
use Keepslip\OpenRouterReader;
use Keepslip\ReceiptReader;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ReceiptReader::class, fn () => new OpenRouterReader(config('keepslip.model'), config('keepslip.openrouter_key')));
        $this->app->bind(Telegram::class, fn () => new Telegram(config('keepslip.telegram_token')));
    }
}
