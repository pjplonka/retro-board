<?php

namespace App\Http\Controllers;

use App\Models\Board;
use App\Models\Card;
use App\Models\Zone;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A lightweight page for jotting down cards during the sprint, without opening the board:
 * pick a zone, type, save. It also lists the participant's own cards on that board.
 */
class QuickAddController extends Controller
{
    public function show(Request $request, Board $board): Response
    {
        return Inertia::render('Boards/QuickAdd', [
            'board' => [
                'id' => $board->id,
                'name' => $board->name,
                'phase' => $board->phase->value,
                'can_add_cards' => $board->phase->allowsCreatingCards(),
                'can_edit_cards' => ! $board->phase->isReadOnly(),
            ],
            'zones' => $board->zones->map(fn (Zone $zone) => [
                'id' => $zone->id,
                'name' => $zone->name,
                'description' => $zone->description,
                'color' => $zone->color,
            ])->values(),
            'myCards' => $board->cards()
                ->where('author_id', $request->user()->id)
                ->latest('id')
                ->get()
                ->map(fn (Card $card) => [
                    'id' => $card->id,
                    'zone_id' => $card->zone_id,
                    'text' => $card->text,
                    'created_at' => $card->created_at->toIso8601String(),
                ]),
        ]);
    }
}
