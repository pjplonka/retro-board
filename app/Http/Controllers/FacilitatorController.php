<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\Board;
use App\Models\Participant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * The facilitator role is claimed by a participant, not granted by creating the board.
 * It can be claimed only while nobody holds it (or its holder has been gone longer
 * than the grace period); a present facilitator can only hand it over.
 */
class FacilitatorController extends Controller
{
    public function claim(Request $request, Board $board): RedirectResponse
    {
        $participant = $request->user();

        if ($board->hasPresentFacilitator() && ! $board->isFacilitatedBy($participant)) {
            throw ValidationException::withMessages([
                'facilitator' => "{$board->facilitator->name} nadal prowadzi tę tablicę. Poproś o przekazanie roli albo spróbuj, gdy się rozłączy.",
            ]);
        }

        $this->assignTo($board, $participant);

        return back();
    }

    public function handOver(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        $validated = $request->validate([
            'participant_id' => ['required', 'integer', 'exists:participants,id'],
        ]);

        $this->assignTo($board, Participant::findOrFail($validated['participant_id']));

        return back();
    }

    /**
     * Called periodically by the facilitator's browser so the role is kept while they are present.
     */
    public function heartbeat(Request $request, Board $board): Response
    {
        if ($board->isFacilitatedBy($request->user())) {
            $board->update(['facilitator_seen_at' => now()]);
        }

        return response()->noContent();
    }

    private function assignTo(Board $board, Participant $participant): void
    {
        $board->update(['facilitator_id' => $participant->id, 'facilitator_seen_at' => now()]);

        broadcast(new BoardChanged($board));
    }
}
