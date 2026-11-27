<?php

namespace App\Events;

use App\Models\Board;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A participant spent or took back a vote. Only how many votes they have used is
 * shared (so the facilitator can see who is done), never what they voted for.
 */
class VotesCounted implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public Board $board, public int $participantId, public int $votesUsed) {}

    /**
     * @return array<int, PresenceChannel>
     */
    public function broadcastOn(): array
    {
        return [new PresenceChannel($this->board->channelName())];
    }

    public function broadcastAs(): string
    {
        return 'votes.counted';
    }

    /**
     * @return array{participant_id: int, votes_used: int}
     */
    public function broadcastWith(): array
    {
        return ['participant_id' => $this->participantId, 'votes_used' => $this->votesUsed];
    }
}
