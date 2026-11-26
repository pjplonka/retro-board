<?php

namespace App\Policies;

use App\Models\Card;
use App\Models\Participant;

class CardPolicy
{
    /**
     * Only the author (or the facilitator, as moderator) may change what a card says.
     */
    public function update(Participant $participant, Card $card): bool
    {
        return ! $card->board->phase->isReadOnly()
            && ($card->isAuthoredBy($participant) || $card->board->isFacilitatedBy($participant));
    }

    public function delete(Participant $participant, Card $card): bool
    {
        return $this->update($participant, $card);
    }

    /**
     * Any participant may move any card, as long as the phase allows rearranging.
     */
    public function move(Participant $participant, Card $card): bool
    {
        return $card->board->phase->allowsRearranging();
    }
}
