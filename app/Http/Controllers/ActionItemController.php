<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\ActionItem;
use App\Models\Board;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Any participant may write down action items while the team is discussing.
 */
class ActionItemController extends Controller
{
    public function store(Request $request, Board $board): RedirectResponse
    {
        $this->ensureDiscussing($board);

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:280'],
            'owner' => ['nullable', 'string', 'max:60'],
            'cluster_id' => ['nullable', Rule::exists('clusters', 'id')->where('board_id', $board->id)],
            'card_id' => ['nullable', 'prohibits:cluster_id', Rule::exists('cards', 'id')->where('board_id', $board->id)],
        ]);

        // An empty "who" field arrives as null; nobody assigned is stored as an empty owner.
        $validated['owner'] ??= '';

        $board->actionItems()->create($validated);

        broadcast(new BoardChanged($board));

        return back();
    }

    public function update(Request $request, ActionItem $actionItem): RedirectResponse
    {
        $this->ensureDiscussing($actionItem->board);

        $actionItem->update(array_map(fn ($value) => $value ?? '', $request->validate([
            'text' => ['sometimes', 'required', 'string', 'max:280'],
            'owner' => ['sometimes', 'nullable', 'string', 'max:60'],
        ])));

        broadcast(new BoardChanged($actionItem->board));

        return back();
    }

    public function destroy(ActionItem $actionItem): RedirectResponse
    {
        $this->ensureDiscussing($actionItem->board);

        $actionItem->delete();
        broadcast(new BoardChanged($actionItem->board));

        return back();
    }

    private function ensureDiscussing(Board $board): void
    {
        if (! $board->phase->allowsActionItems()) {
            throw ValidationException::withMessages(['action_item' => 'Akcje spisuje się w fazie dyskusji.']);
        }
    }
}
