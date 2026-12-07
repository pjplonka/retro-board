<?php

namespace App\Http\Controllers;

use App\Enums\Phase;
use App\Events\BoardChanged;
use App\Models\Board;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BoardSettingsController extends Controller
{
    public function update(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'votes_per_participant' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
            'scheduled_for' => ['sometimes', 'nullable', 'date'],
        ]);

        if (isset($validated['votes_per_participant']) && $board->phase->order() >= Phase::Voting->order()) {
            throw ValidationException::withMessages([
                'votes_per_participant' => 'Liczbę głosów można zmienić tylko przed głosowaniem.',
            ]);
        }

        $board->update($validated);
        broadcast(new BoardChanged($board));

        return back();
    }
}
