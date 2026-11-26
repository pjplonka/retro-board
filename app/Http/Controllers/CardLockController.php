<?php

namespace App\Http\Controllers;

use App\Events\CardLockChanged;
use App\Models\Card;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Picking up a card claims it for the duration of a drag, so two people
 * never drag the same card at once.
 */
class CardLockController extends Controller
{
    public function store(Request $request, Card $card): Response
    {
        Gate::authorize('move', $card);
        abort_if($card->isLockedForOtherThan($request->user()), Response::HTTP_CONFLICT, 'Ktoś inny właśnie przesuwa tę karteczkę.');

        $card->update(['locked_by_id' => $request->user()->id, 'locked_at' => now()]);

        broadcast(new CardLockChanged($card->board, ['id' => $card->id, 'locked_by' => $request->user()->id]))->toOthers();

        return response()->noContent();
    }

    public function destroy(Request $request, Card $card): Response
    {
        if ($card->activeLockHolderId() === $request->user()->id) {
            $card->update(['locked_by_id' => null, 'locked_at' => null]);

            broadcast(new CardLockChanged($card->board, ['id' => $card->id, 'locked_by' => null]))->toOthers();
        }

        return response()->noContent();
    }
}
