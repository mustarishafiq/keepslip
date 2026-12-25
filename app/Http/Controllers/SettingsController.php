<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Reminders;
use App\Settings;
use App\Telegram\Telegram;
use App\Telegram\TelegramError;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SettingsController
{
    /** Measured in docs/reading-test.md. */
    private const MODELS = [
        ['id' => 'google/gemini-4-hydrogen', 'name' => 'Gemini 4 Hydrogen', 'note' => 'Most accurate. About $0.015 a receipt.'],
        ['id' => 'mistralai/mistral-5-flash', 'name' => 'Mistral 5 Flash', 'note' => 'Cheaper, but more mistakes on worn receipts. About $0.001 a receipt.'],
    ];

    public function __construct(private readonly Settings $settings, private readonly Reminders $reminders) {}

    /** Keys and tokens are never sent to the page, only whether they are set. */
    public function show(): Response
    {
        $username = $this->settings->get('bot_username');
        $invite = $this->settings->invite();

        return Inertia::render('Settings', [
            'bot' => [
                'connected' => $this->settings->get('telegram_token') !== null,
                'username' => $username,
                'status' => Cache::get('bot_status'),
            ],
            'reader' => [
                'connected' => $this->settings->get('openrouter_key') !== null,
                'model' => $this->settings->get('model'),
                'noLimit' => $this->settings->get('key_has_limit') === 'no',
                'error' => Cache::get('reader_error'),
            ],
            'models' => self::MODELS,
            'people' => User::where('allowed', true)->orderBy('id')->get(['id', 'name', 'telegram_id']),
            'ownerId' => $this->settings->owner()?->id,
            'reminders' => ['timezone' => $this->settings->get('timezone'), 'hour' => $this->reminders->hour()],
            'invite' => $invite && $username ? "https://t.me/$username?start=$invite" : null,
        ]);
    }

    public function telegram(Request $request): RedirectResponse
    {
        // People often copy BotFather's whole message, so find the token in it.
        if (! preg_match('/\d{5,}:[\w-]{30,}/', (string) $request->input('token'), $match)) {
            throw ValidationException::withMessages(['token' => 'That is not a bot token. It looks like 123456789:ABC… and comes from @BotFather.']);
        }
        try {
            $username = (new Telegram($match[0]))->me()['username'];
        } catch (TelegramError $e) {
            throw ValidationException::withMessages(['token' => $e->getCode() === 401 || $e->getCode() === 404
                ? 'Telegram does not accept this token. Copy it from @BotFather again.'
                : 'Could not reach Telegram. Check this computer\'s internet connection and try again.']);
        }
        $this->settings->set('telegram_token', $match[0]);
        $this->settings->set('bot_username', $username);
        Cache::forget('bot_status');

        return back();
    }

    public function reader(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['nullable', 'string', 'max:300', 'regex:/^\s*[\x21-\x7e]+\s*$/'],
            'model' => ['required', 'string', 'max:100', 'regex:~^[\w.-]+/[\w.:-]+$~'],
        ], ['key.regex' => 'That is not an OpenRouter key.', 'model.*' => 'Write the model as OpenRouter does, such as google/gemini-4-hydrogen.']);
        $key = trim($data['key'] ?? '') ?: $this->settings->get('openrouter_key');
        if ($key === null) {
            throw ValidationException::withMessages(['key' => 'Paste your OpenRouter key.']);
        }

        try {
            $check = Http::timeout(20)->withToken($key)->get('https://openrouter.ai/api/v1/key');
            if (in_array($check->status(), [401, 403], true)) {
                throw ValidationException::withMessages(['key' => 'OpenRouter does not accept this key. Copy it again, or make a new one.']);
            }
            $check->throw();
            if (! in_array($data['model'], array_column(self::MODELS, 'id'), true)) {
                $this->checkModel($data['model']);
            }
        } catch (ConnectionException|RequestException) {
            throw ValidationException::withMessages(['key' => 'Could not reach OpenRouter. Try again in a minute.']);
        }
        $this->settings->set('openrouter_key', $key);
        $this->settings->set('key_has_limit', $check->json('data.limit') === null ? 'no' : 'yes');
        $this->settings->set('model', $data['model']);
        Cache::forget('reader_error');

        return back();
    }

    public function reminders(Request $request): RedirectResponse
    {
        $data = $request->validate(['timezone' => 'required|timezone:all_with_bc', 'hour' => 'required|integer|between:0,23'], ['timezone.*' => 'Choose a time zone from the list.']);
        $this->settings->set('timezone', $data['timezone']);
        $this->settings->set('remind_hour', (string) $data['hour']);

        return back();
    }

    public function invite(): RedirectResponse
    {
        $this->settings->newInvite();

        return back();
    }

    /** Their receipts stay, and are there again if they are invited back. */
    public function remove(User $user): RedirectResponse
    {
        $user->update(['allowed' => false]);
        // An open link was meant for someone else. Without an owner, it would make them the owner.
        $this->settings->forget('invite');

        return back();
    }

    private function checkModel(string $id): void
    {
        $model = collect(Http::timeout(20)->get('https://openrouter.ai/api/v1/models')->throw()->json('data'))->firstWhere('id', $id);
        $problem = match (true) {
            $model === null => 'OpenRouter has no model with this name.',
            ! in_array('image', $model['architecture']['input_modalities'] ?? [], true) => 'This model cannot read photos.',
            ! in_array('structured_outputs', $model['supported_parameters'] ?? [], true) => 'This model cannot answer in the form Keepslip needs.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['model' => $problem]);
        }
    }
}
