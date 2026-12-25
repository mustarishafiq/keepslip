<?php

return [
    // Optional: everything here can be set on the settings page, which wins.
    'telegram_token' => env('TELEGRAM_BOT_TOKEN', ''),
    'openrouter_key' => env('OPENROUTER_API_KEY', ''),
    'model' => env('KEEPSLIP_MODEL') ?: 'google/gemini-4-hydrogen',
];
