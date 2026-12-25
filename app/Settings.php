<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What the owner sets on the settings page. Encrypted, and read fresh each time so the bot and worker notice changes. */
class Settings
{
    /** Used until something is set on the page. */
    private const FALLBACK = ['telegram_token' => 'keepslip.telegram_token', 'openrouter_key' => 'keepslip.openrouter_key', 'model' => 'keepslip.model'];

    public function get(string $name): ?string
    {
        $value = DB::table('settings')->where('name', $name)->value('value');
        if ($value !== null) {
            return Crypt::decryptString($value);
        }

        return isset(self::FALLBACK[$name]) ? (config(self::FALLBACK[$name]) ?: null) : null;
    }

    public function set(string $name, #[\SensitiveParameter] string $value): void
    {
        DB::table('settings')->upsert([['name' => $name, 'value' => Crypt::encryptString($value)]], ['name'], ['value']);
    }

    public function forget(string $name): void
    {
        DB::table('settings')->where('name', $name)->delete();
    }

    /** Only true in a database that keepslip:demo filled, so the setting alone never opens a real one. */
    public function isDemo(): bool
    {
        return config('keepslip.demo') && $this->get('demo') !== null;
    }

    /** The person whose receipts the web page shows. */
    public function owner(): ?User
    {
        return User::where('allowed', true)->find((int) $this->get('owner_id'));
    }

    /** One link, for one person, for one hour. */
    public function newInvite(): void
    {
        $this->set('invite', now()->addHour()->timestamp.':'.Str::random(32));
    }

    public function invite(): ?string
    {
        [$expires, $code] = explode(':', $this->get('invite') ?? '0:');

        return (int) $expires > now()->timestamp ? $code : null;
    }

    public function useInvite(string $code): bool
    {
        $invite = $this->invite();
        if ($invite === null || ! hash_equals($invite, $code)) {
            return false;
        }
        $this->forget('invite');

        return true;
    }
}
