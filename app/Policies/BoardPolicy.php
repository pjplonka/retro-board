<?php

namespace App\Policies;

use App\Models\Board;
use App\Models\Participant;

class BoardPolicy
{
    /**
     * Leading the retrospective: switching phases, running the timer, changing settings.
     */
    public function facilitate(Participant $participant, Board $board): bool
    {
        return $board->isFacilitatedBy($participant);
    }

    public function editZones(Participant $participant, Board $board): bool
    {
        return $board->isFacilitatedBy($participant) && $board->phase->allowsEditingZones();
    }
}
