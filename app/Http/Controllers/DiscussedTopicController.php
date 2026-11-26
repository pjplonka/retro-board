<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\Board;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The facilitator points at the topic (a cluster or a free card) the team is talking about now.
 */
class DiscussedTopicController extends Controller
{
    public function update(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('facilitate', $board);

        if (! $board->phase->allowsActionItems()) {
            throw ValidationException::withMessages(['discussed' => 'Temat do omówienia wybiera się w fazie dyskusji.']);
        }

        $validated = $request->validate([
            'type' => ['nullable', Rule::in(['card', 'cluster'])],
            'id' => ['required_with:type', 'nullable', 'integer'],
        ]);

        if (isset($validated['type'])) {
            $exists = $validated['type'] === 'cluster'
                ? $board->clusters()->whereKey($validated['id'])->exists()
                : $board->cards()->whereKey($validated['id'])->whereNull('cluster_id')->exists();

            if (! $exists) {
                throw ValidationException::withMessages(['discussed' => 'Nie ma takiego tematu na tej tablicy.']);
            }
        }

        $board->update(['discussed_type' => $validated['type'] ?? null, 'discussed_id' => $validated['id'] ?? null]);
        broadcast(new BoardChanged($board));

        return back();
    }
}
