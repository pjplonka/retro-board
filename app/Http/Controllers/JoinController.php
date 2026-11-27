<?php

namespace App\Http\Controllers;

use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets a person enter the app under a nickname, without an account.
 */
class JoinController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Join', [
            'takenNicknames' => Participant::query()
                ->when($request->user(), fn ($query, $participant) => $query->whereKeyNot($participant->id))
                ->pluck('name'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ]);

        $participant = $request->user();

        if ($participant instanceof Participant) {
            $participant->update(['name' => $validated['name']]);
        } else {
            $participant = Participant::create(['name' => $validated['name']]);
            Auth::login($participant, remember: true);
            $request->session()->regenerate();
        }

        return redirect()->intended(route('boards.index'));
    }
}
