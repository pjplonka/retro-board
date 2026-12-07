<?php

namespace App\Http\Resources;

use App\Models\Board;
use App\Models\Participant;
use App\Support\RetroSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The full state of a board as one particular participant is allowed to see it.
 *
 * @mixin Board
 */
class BoardResource extends JsonResource
{
    private Participant $viewer;

    public static function for(Board $board, Participant $viewer): self
    {
        $resource = new self($board);
        $resource->viewer = $viewer;

        return $resource;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['zones', 'cards', 'clusters', 'actionItems', 'facilitator']);
        $this->cards->each->setRelation('board', $this->resource);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'phase' => $this->phase->value,
            'votes_per_participant' => $this->votes_per_participant,
            'scheduled_for' => $this->scheduled_for?->toDateString(),
            'upcoming' => $this->isUpcoming(),
            'facilitator' => $this->facilitator ? [
                'id' => $this->facilitator->id,
                'name' => $this->facilitator->name,
            ] : null,
            'facilitator_present' => $this->hasPresentFacilitator(),
            'timer_started_at' => $this->timer_started_at?->toIso8601String(),
            'timer_ends_at' => $this->timer_ends_at?->toIso8601String(),
            'server_now' => now()->toIso8601String(),
            'discussed' => $this->discussed_type ? ['type' => $this->discussed_type, 'id' => $this->discussed_id] : null,
            'zones' => $this->zones->map(fn ($zone) => [
                'id' => $zone->id,
                'name' => $zone->name,
                'description' => $zone->description,
                'color' => $zone->color,
            ])->values(),
            'cards' => $this->cards->map(fn ($card) => CardResource::for($card, $this->viewer)->resolve())->values(),
            'clusters' => $this->clusters->map(fn ($cluster) => [
                'id' => $cluster->id,
                'zone_id' => $cluster->zone_id,
                'title' => $cluster->title,
                'x' => $cluster->x,
                'y' => $cluster->y,
            ])->values(),
            'my_votes' => $this->voteTally($this->viewer),
            'votes_used' => $this->phase->allowsVoting() ? (object) $this->votesUsedByParticipant() : null,
            'vote_totals' => $this->phase->revealsVoteTotals() ? $this->voteTally() : null,
            'ranked_topics' => $this->phase->revealsVoteTotals()
                ? (new RetroSummary($this->resource))->rankedTopics()->map(fn ($topic) => [
                    'type' => $topic['type'],
                    'id' => $topic['id'],
                    'title' => $topic['title'],
                    'votes' => $topic['votes'],
                    'concluded' => $topic['concluded'],
                    'deferred' => $topic['deferred'],
                    'card_count' => count($topic['cards']),
                ])
                : null,
            'action_items' => $this->actionItems->map(fn ($item) => [
                'id' => $item->id,
                'text' => $item->text,
                'owner' => $item->owner,
                'cluster_id' => $item->cluster_id,
                'card_id' => $item->card_id,
            ])->values(),
        ];
    }
}
