<?php

namespace App\Http\Controllers;

use App\Events\VotesCounted;
use App\Models\Board;
use App\Models\Card;
use App\Models\Participant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Votes are spent on clusters, or on cards that are not in a cluster. A participant may put
 * several of their votes on the same target. What someone voted for is not broadcast: nobody
 * sees anyone else's votes until the board moves on to discussion. Only how many votes each
 * participant has used is shared, so the facilitator knows when everyone is done.
 */
class VoteController extends Controller
{
    public function store(Request $request, Board $board): JsonResponse
    {
        abort_unless($board->phase->allowsVoting(), Response::HTTP_CONFLICT, 'Głosować można tylko w fazie głosowania.');

        $target = $this->validatedTarget($request, $board);
        $participant = $request->user();

        if ($board->votes()->where('participant_id', $participant->id)->count() >= $board->votes_per_participant) {
            throw ValidationException::withMessages(['votes' => 'Wykorzystałeś już wszystkie swoje głosy.']);
        }

        $board->votes()->create([...$target, 'participant_id' => $participant->id]);
        $this->broadcastVotesUsed($board, $participant);

        return response()->json(['my_votes' => $board->voteTally($participant)], Response::HTTP_CREATED);
    }

    /**
     * Takes back one of the participant's votes from a target.
     */
    public function destroy(Request $request, Board $board): JsonResponse
    {
        abort_unless($board->phase->allowsVoting(), Response::HTTP_CONFLICT, 'Głosować można tylko w fazie głosowania.');

        $target = $this->validatedTarget($request, $board);
        $participant = $request->user();

        $board->votes()->where('participant_id', $participant->id)->where($target)->first()?->delete();
        $this->broadcastVotesUsed($board, $participant);

        return response()->json(['my_votes' => $board->voteTally($participant)]);
    }

    private function broadcastVotesUsed(Board $board, Participant $participant): void
    {
        $votesUsed = $board->votes()->where('participant_id', $participant->id)->count();

        broadcast(new VotesCounted($board, $participant->id, $votesUsed))->toOthers();
    }

    /**
     * @return array{card_id: int|null, cluster_id: int|null}
     */
    private function validatedTarget(Request $request, Board $board): array
    {
        $validated = $request->validate([
            'cluster_id' => ['required_without:card_id', 'prohibits:card_id', 'nullable', Rule::exists('clusters', 'id')->where('board_id', $board->id)],
            'card_id' => ['required_without:cluster_id', 'nullable', Rule::exists('cards', 'id')->where('board_id', $board->id)],
        ]);

        if (isset($validated['card_id']) && Card::find($validated['card_id'])->cluster_id !== null) {
            throw ValidationException::withMessages(['card_id' => 'Na karteczkę w klastrze nie głosuje się osobno. Zagłosuj na cały klaster.']);
        }

        return ['card_id' => $validated['card_id'] ?? null, 'cluster_id' => $validated['cluster_id'] ?? null];
    }
}
