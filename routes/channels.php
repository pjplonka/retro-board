<?php

use App\Models\Board;
use App\Models\Participant;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('board.{board}', function (Participant $participant, Board $board) {
    return ['id' => $participant->id, 'name' => $participant->name];
});
