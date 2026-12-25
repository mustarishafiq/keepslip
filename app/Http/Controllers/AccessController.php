<?php

namespace App\Http\Controllers;

use App\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** One owner, one password. */
class AccessController
{
    private const RULE = ['required', 'string', 'min:10', 'max:200'];

    private const MESSAGES = ['*.min' => 'Use at least 10 characters.', '*.required' => 'Type a password.'];

    public function __construct(private readonly Settings $settings) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $new = $this->settings->get('password') === null;
        if ($request->path() !== ($new ? 'setup' : 'login')) {
            return redirect($new ? '/setup' : '/login');
        }

        return Inertia::render('Access', ['isNew' => $new]);
    }

    public function setup(Request $request): RedirectResponse
    {
        if ($this->settings->get('password') !== null) {
            return redirect('/login');
        }

        return $this->choose($request, $request->validate(['password' => self::RULE], self::MESSAGES)['password']);
    }

    public function login(Request $request): RedirectResponse
    {
        $password = $this->settings->get('password');
        if ($password === null || ! Hash::check($request->string('password'), $password)) {
            throw ValidationException::withMessages(['password' => 'That password is not right.']);
        }

        return $this->enter($request, $password);
    }

    public function change(Request $request): RedirectResponse
    {
        $data = $request->validate(['current' => 'required|string', 'password' => self::RULE], self::MESSAGES + ['current.required' => 'Type your current password.']);
        if (! Hash::check($data['current'], (string) $this->settings->get('password'))) {
            throw ValidationException::withMessages(['current' => 'That password is not right.']);
        }

        return $this->choose($request, $data['password']);
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->invalidate();

        return redirect('/login');
    }

    private function choose(Request $request, #[\SensitiveParameter] string $password): RedirectResponse
    {
        $hash = Hash::make($password);
        $this->settings->set('password', $hash);

        return $this->enter($request, $hash);
    }

    private function enter(Request $request, #[\SensitiveParameter] string $hash): RedirectResponse
    {
        $request->session()->regenerate();
        $request->session()->put('owner', hash('sha256', $hash));

        return redirect('/');
    }
}
