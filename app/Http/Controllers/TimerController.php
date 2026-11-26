<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\Board;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A countdown everyone on the board can see. It is informational only:
 * nothing happens automatically when it runs out.
 */
class TimerController extends Controller
{
    public function update(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        $validated = $request->validate([
            'seconds' => ['required', 'integer', 'min:10', 'max:3600'],
        ]);

        $board->update(['timer_started_at' => now(), 'timer_ends_at' => now()->addSeconds($validated['seconds'])]);
        broadcast(new BoardChanged($board));

        return back();
    }

    public function destroy(Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        $board->update(['timer_started_at' => null, 'timer_ends_at' => null]);
        broadcast(new BoardChanged($board));

        return back();
    }
}
