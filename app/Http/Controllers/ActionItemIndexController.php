<?php

namespace App\Http\Controllers;

use App\Models\ActionItem;
use App\Models\Board;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Every action item agreed at any retro, grouped by the board it came from, newest board first.
 */
class ActionItemIndexController extends Controller
{
    public function __invoke(): Response
    {
        $boards = Board::query()
            ->whereHas('actionItems')
            ->with(['actionItems' => fn ($query) => $query->orderBy('id'), 'actionItems.cluster', 'actionItems.card'])
            ->latest()
            ->get();

        return Inertia::render('ActionItems/Index', [
            'boards' => $boards->map(fn (Board $board) => [
                'id' => $board->id,
                'name' => $board->name,
                'created_at' => $board->created_at->toIso8601String(),
                'archived' => $board->archived_at !== null,
                'action_items' => $board->actionItems->map(fn (ActionItem $item) => [
                    'id' => $item->id,
                    'text' => $item->text,
                    'owner' => $item->owner,
                    'topic' => $this->topicTitle($item),
                ])->values(),
            ])->values(),
        ]);
    }

    private function topicTitle(ActionItem $item): ?string
    {
        if ($item->cluster) {
            return $item->cluster->title !== '' ? $item->cluster->title : null;
        }

        return $item->card?->text;
    }
}
