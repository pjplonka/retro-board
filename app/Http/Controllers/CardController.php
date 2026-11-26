<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Events\CardDeleted;
use App\Events\CardSaved;
use App\Http\Resources\CardResource;
use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CardController extends Controller
{
    /**
     * The largest coordinate a card may have inside its zone.
     */
    private const MAX_COORDINATE = 4000;

    public function store(Request $request, Board $board): JsonResponse
    {
        abort_unless($board->phase->allowsCreatingCards(), Response::HTTP_CONFLICT, 'W tej fazie nie można dodawać karteczek.');

        $validated = $request->validate([
            'zone_id' => ['required', Rule::exists('zones', 'id')->where('board_id', $board->id)],
            'text' => ['required', 'string', 'max:280'],
            ...$this->positionRules(),
        ]);

        $card = $board->cards()->create([...$validated, 'author_id' => $request->user()->id]);

        return $this->respondWithSavedCard($request, $card, Response::HTTP_CREATED);
    }

    public function update(Request $request, Card $card): JsonResponse
    {
        Gate::authorize('update', $card);

        $card->update($request->validate([
            'text' => ['required', 'string', 'max:280'],
        ]));

        return $this->respondWithSavedCard($request, $card);
    }

    /**
     * Persist where a card was dropped: either at a free position in a zone, or into a cluster.
     * Releases the participant's drag lock.
     */
    public function move(Request $request, Card $card): JsonResponse
    {
        Gate::authorize('move', $card);
        abort_if($card->isLockedForOtherThan($request->user()), Response::HTTP_CONFLICT, 'Ktoś inny właśnie przesuwa tę karteczkę.');

        $validated = $request->validate([
            'cluster_id' => ['nullable', Rule::exists('clusters', 'id')->where('board_id', $card->board_id)],
            'zone_id' => ['required_without:cluster_id', Rule::exists('zones', 'id')->where('board_id', $card->board_id)],
            'x' => ['required_without:cluster_id', 'integer', 'min:0', 'max:'.self::MAX_COORDINATE],
            'y' => ['required_without:cluster_id', 'integer', 'min:0', 'max:'.self::MAX_COORDINATE],
        ]);

        $previousClusterId = $card->cluster_id;

        DB::transaction(function () use ($card, $validated) {
            if (isset($validated['cluster_id'])) {
                abort_unless($card->board->phase->allowsClustering(), Response::HTTP_FORBIDDEN, 'Klastry tworzy się w fazie grupowania.');
                $card->joinCluster(Cluster::findOrFail($validated['cluster_id']));
            } else {
                $card->placeFreely($validated['zone_id'], $validated['x'], $validated['y']);
            }
        });

        if ($card->cluster_id !== $previousClusterId) {
            broadcast(new BoardChanged($card->board));

            return CardResource::for($card, $request->user())->response();
        }

        return $this->respondWithSavedCard($request, $card);
    }

    public function destroy(Request $request, Card $card): Response
    {
        Gate::authorize('delete', $card);

        $board = $card->board;
        $cluster = $card->cluster;

        DB::transaction(function () use ($card, $cluster) {
            $card->delete();
            $cluster?->dissolveIfTrivial();
        });

        broadcast($cluster ? new BoardChanged($board) : new CardDeleted($board, ['id' => $card->id]));

        return response()->noContent();
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function positionRules(): array
    {
        return [
            'x' => ['required', 'integer', 'min:0', 'max:'.self::MAX_COORDINATE],
            'y' => ['required', 'integer', 'min:0', 'max:'.self::MAX_COORDINATE],
        ];
    }

    private function respondWithSavedCard(Request $request, Card $card, int $status = Response::HTTP_OK): JsonResponse
    {
        broadcast(new CardSaved($card->board, CardResource::for($card, null)->resolve()))->toOthers();

        return CardResource::for($card, $request->user())->response()->setStatusCode($status);
    }
}
