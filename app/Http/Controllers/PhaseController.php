<?php

namespace App\Http\Controllers;

use App\Enums\Phase;
use App\Events\BoardChanged;
use App\Models\Board;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PhaseController extends Controller
{
    /**
     * Moves the board to another phase. Going back to before voting discards all votes,
     * because the layout they were cast on may change.
     */
    public function update(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        $validated = $request->validate([
            'phase' => ['required', Rule::enum(Phase::class)],
        ]);

        $target = Phase::from($validated['phase']);

        DB::transaction(function () use ($board, $target) {
            if ($target->order() < Phase::Voting->order()) {
                $board->votes()->delete();
            }

            $board->update([
                'phase' => $target,
                'discussed_type' => $target === Phase::Discussion ? $board->discussed_type : null,
                'discussed_id' => $target === Phase::Discussion ? $board->discussed_id : null,
            ]);
        });

        broadcast(new BoardChanged($board));

        return back();
    }
}
