<?php

namespace App\Http\Controllers;

use App\Events\BoardChanged;
use App\Models\Board;
use App\Models\Zone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Zones are shaped by the facilitator, and only while participants are still writing.
 */
class ZoneController extends Controller
{
    public function store(Request $request, Board $board): RedirectResponse
    {
        Gate::authorize('editZones', $board);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:200'],
            'color' => ['required', Rule::in(Zone::COLORS)],
        ]);
        $validated['description'] ??= '';

        $board->zones()->create([...$validated, 'position' => ($board->zones()->max('position') ?? -1) + 1]);
        broadcast(new BoardChanged($board));

        return back();
    }

    public function update(Request $request, Zone $zone): RedirectResponse
    {
        Gate::authorize('editZones', $zone->board);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'color' => ['sometimes', 'required', Rule::in(Zone::COLORS)],
        ]);

        if (array_key_exists('description', $validated)) {
            $validated['description'] ??= '';
        }

        $zone->update($validated);
        broadcast(new BoardChanged($zone->board));

        return back();
    }

    public function destroy(Zone $zone): RedirectResponse
    {
        Gate::authorize('editZones', $zone->board);

        if ($zone->cards()->exists()) {
            throw ValidationException::withMessages([
                'zone' => 'Nie można usunąć strefy, w której są karteczki. Najpierw je przenieś.',
            ]);
        }

        if ($zone->board->zones()->count() === 1) {
            throw ValidationException::withMessages([
                'zone' => 'Tablica musi mieć przynajmniej jedną strefę.',
            ]);
        }

        $zone->delete();
        broadcast(new BoardChanged($zone->board));

        return back();
    }
}
