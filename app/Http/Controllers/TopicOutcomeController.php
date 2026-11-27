<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\Board;
use App\Support\RetroSummary;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The facilitator records how a topic ended in the discussion: concluded (talked through),
 * deferred (to be discussed at the next retro), or neither again (reopened).
 * Closing off the topic being discussed moves the discussion on to the most-voted open topic.
 */
class TopicOutcomeController extends Controller
{
    public function update(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        if (! $board->phase->allowsActionItems()) {
            throw ValidationException::withMessages(['outcome' => 'Tematy oznacza się w fazie dyskusji.']);
        }

        $validated = $request->validate([
            'type' => ['required', Rule::in(['card', 'cluster'])],
            'id' => ['required', 'integer'],
            'outcome' => ['nullable', Rule::in(['concluded', 'deferred'])],
        ]);

        $outcome = $validated['outcome'] ?? null;

        $this->findTopic($board, $validated['type'], (int) $validated['id'])->update([
            'concluded_at' => $outcome === 'concluded' ? now() : null,
            'deferred_at' => $outcome === 'deferred' ? now() : null,
        ]);

        $wasBeingDiscussed = $board->discussed_type === $validated['type'] && (int) $board->discussed_id === (int) $validated['id'];

        if ($outcome !== null && $wasBeingDiscussed) {
            $next = (new RetroSummary($board->fresh()))->rankedTopics()->first(fn (array $topic) => ! $topic['concluded'] && ! $topic['deferred']);
            $board->update(['discussed_type' => $next['type'] ?? null, 'discussed_id' => $next['id'] ?? null]);
        }

        broadcast(new BoardChanged($board));

        return back();
    }

    private function findTopic(Board $board, string $type, int $id): Model
    {
        $topic = $type === 'cluster'
            ? $board->clusters()->find($id)
            : $board->cards()->whereNull('cluster_id')->find($id);

        if (! $topic) {
            throw ValidationException::withMessages(['outcome' => 'Nie ma takiego tematu na tej tablicy.']);
        }

        return $topic;
    }
}
