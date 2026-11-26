<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireAccessPassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccessController extends Controller
{
    public function show(): Response|RedirectResponse
    {
        if (! RequireAccessPassword::isEnabled()) {
            return redirect()->route('boards.index');
        }

        return Inertia::render('Access');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        if (! hash_equals((string) config('app.access_password'), $validated['password'])) {
            throw ValidationException::withMessages(['password' => 'Nieprawidłowe hasło.']);
        }

        return redirect()->intended(route('boards.index'))->withCookie(cookie(
            RequireAccessPassword::COOKIE,
            RequireAccessPassword::fingerprint(),
            RequireAccessPassword::COOKIE_MINUTES,
        ));
    }
}
