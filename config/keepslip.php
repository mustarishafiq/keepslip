<?php

return [
    'telegram_token' => env('TELEGRAM_BOT_TOKEN', ''),

    // Only these Telegram accounts can use the bot. Empty means nobody.
    'allowed_ids' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('TELEGRAM_ALLOWED_IDS', ''))))),

    'openrouter_key' => env('OPENROUTER_API_KEY', ''),
    'model' => env('KEEPSLIP_MODEL', 'google/gemini-4-hydrogen'),
];
