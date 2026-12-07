<?php

namespace App\Http\Controllers;

use App\Enums\BoardTemplate;
use App\Http\Resources\BoardResource;
use App\Models\Board;
use App\Support\RetroSummary;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BoardController extends Controller
{
    public function index(Request $request): Response
    {
        $showArchived = $request->boolean('archived');

        return Inertia::render('Boards/Index', [
            'boards' => Board::query()
                ->when($showArchived, fn ($query) => $query->whereNotNull('archived_at'), fn ($query) => $query->whereNull('archived_at'))
                ->withCount('cards')
                ->latest()
                ->get()
                ->map(fn (Board $board) => [
                    'id' => $board->id,
                    'name' => $board->name,
                    'phase' => $board->phase->value,
                    'cards_count' => $board->cards_count,
                    'created_at' => $board->created_at->toIso8601String(),
                    'scheduled_for' => $board->scheduled_for?->toDateString(),
                    'upcoming' => $board->isUpcoming(),
                    'archived' => $board->archived_at !== null,
                ]),
            'templates' => BoardTemplate::options(),
            'showArchived' => $showArchived,
            'carryOverSources' => Board::query()
                ->withPendingDeferredTopics()
                ->latest()
                ->limit(5)
                ->get()
                ->map(fn (Board $board) => [
                    'id' => $board->id,
                    'name' => $board->name,
                    'deferred_topics' => (new RetroSummary($board))->rankedTopics()->where('deferred', true)->pluck('title')->values(),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'template' => ['required', Rule::enum(BoardTemplate::class)],
            'carry_over_from' => ['nullable', 'string', Rule::exists('boards', 'id')],
            'scheduled_for' => ['nullable', 'date'],
        ]);

        $board = DB::transaction(function () use ($validated, $request) {
            $board = Board::create(['name' => $validated['name'], 'scheduled_for' => $validated['scheduled_for'] ?? null]);

            foreach (BoardTemplate::from($validated['template'])->zones() as $position => $zone) {
                $board->zones()->create([...$zone, 'position' => $position]);
            }

            if (isset($validated['carry_over_from'])) {
                $board->carryOverDeferredTopicsFrom(Board::findOrFail($validated['carry_over_from']), $request->user());
            }

            return $board;
        });

        return redirect()->route('boards.show', $board);
    }

    public function show(Request $request, Board $board): Response
    {
        return Inertia::render('Boards/Show', [
            'board' => BoardResource::for($board, $request->user())->resolve(),
        ]);
    }
}
