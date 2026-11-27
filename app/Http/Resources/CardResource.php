<?php

namespace App\Http\Resources;

use App\Models\Card;
use App\Models\Participant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A card as one particular participant is allowed to see it.
 *
 * Authors stay anonymous to everyone else, and in phases that hide other
 * participants' cards the content is withheld entirely (the card is face down).
 * Cards carried over from a previous retro are never face down: everyone saw them there.
 *
 * @mixin Card
 */
class CardResource extends JsonResource
{
    private ?Participant $viewer = null;

    /**
     * @param  Participant|null  $viewer  null means "someone who is not the author".
     */
    public static function for(Card $card, ?Participant $viewer): self
    {
        $resource = new self($card);
        $resource->viewer = $viewer;

        return $resource;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isMine = $this->isAuthoredBy($this->viewer);
        $isFaceDown = ! $isMine && ! $this->carried_over && $this->board->phase->hidesOthersCards();

        return [
            'id' => $this->id,
            'zone_id' => $this->zone_id,
            'cluster_id' => $this->cluster_id,
            'x' => $this->x,
            'y' => $this->y,
            'text' => $isFaceDown ? null : $this->text,
            'is_face_down' => $isFaceDown,
            'height' => $this->height(),
            'is_mine' => $isMine,
            'carried_over' => $this->carried_over,
            'locked_by' => $this->activeLockHolderId(),
        ];
    }
}
