<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ClusterController extends Controller
{
    /**
     * Dropping a card onto a free-standing card groups the two into a new cluster,
     * which takes the place (and the zone) of the card it was dropped on.
     */
    public function store(Request $request, Board $board): RedirectResponse
    {
        if (! $board->phase->allowsClustering()) {
            throw ValidationException::withMessages(['cluster' => 'Klastry tworzy się w fazie grupowania.']);
        }

        $validated = $request->validate([
            'card_id' => ['required', 'different:target_card_id', Rule::exists('cards', 'id')->where('board_id', $board->id)],
            'target_card_id' => ['required', Rule::exists('cards', 'id')->where('board_id', $board->id)],
        ]);

        $card = Card::findOrFail($validated['card_id']);
        $target = Card::findOrFail($validated['target_card_id']);
        if ($card->isLockedForOtherThan($request->user())) {
            throw ValidationException::withMessages(['cluster' => 'Ktoś inny właśnie przesuwa tę karteczkę.']);
        }

        DB::transaction(function () use ($board, $card, $target) {
            $cluster = $target->cluster ?? tap($board->clusters()->create([
                'zone_id' => $target->zone_id,
                'title' => '',
                'x' => $target->x,
                'y' => $target->y,
            ]), fn (Cluster $cluster) => $target->update(['cluster_id' => $cluster->id]));

            $card->joinCluster($cluster);
        });

        broadcast(new BoardChanged($board));

        return back();
    }

    public function update(Request $request, Cluster $cluster): RedirectResponse
    {
        Gate::authorize('update', $cluster);

        $validated = $request->validate([
            'title' => ['sometimes', 'present', 'nullable', 'string', 'max:120'],
            'zone_id' => ['sometimes', 'required', Rule::exists('zones', 'id')->where('board_id', $cluster->board_id)],
            'x' => ['required_with:zone_id', 'integer', 'min:0', 'max:4000'],
            'y' => ['required_with:zone_id', 'integer', 'min:0', 'max:4000'],
        ]);

        DB::transaction(function () use ($cluster, $validated) {
            $cluster->update([...$validated, 'title' => $validated['title'] ?? $cluster->title]);

            if (isset($validated['zone_id'])) {
                $cluster->cards()->update(['zone_id' => $validated['zone_id']]);
            }
        });

        broadcast(new BoardChanged($cluster->board));

        return back();
    }

    /**
     * Breaks the cluster up, setting all of its cards free.
     */
    public function destroy(Cluster $cluster): RedirectResponse
    {
        Gate::authorize('delete', $cluster);

        DB::transaction(fn () => $cluster->breakUp());

        broadcast(new BoardChanged($cluster->board));

        return back();
    }
}
