<?php

namespace App\Enums;

enum Phase: string
{
    case Writing = 'writing';
    case Grouping = 'grouping';
    case Voting = 'voting';
    case Discussion = 'discussion';
    case Closed = 'closed';

    /**
     * Whether cards of other participants are face down in this phase.
     */
    public function hidesOthersCards(): bool
    {
        return $this === self::Writing;
    }

    public function allowsCreatingCards(): bool
    {
        return in_array($this, [self::Writing, self::Grouping], true);
    }

    public function allowsRearranging(): bool
    {
        return in_array($this, [self::Writing, self::Grouping], true);
    }

    public function allowsClustering(): bool
    {
        return $this === self::Grouping;
    }

    public function allowsEditingZones(): bool
    {
        return $this === self::Writing;
    }

    public function allowsVoting(): bool
    {
        return $this === self::Voting;
    }

    public function revealsVoteTotals(): bool
    {
        return in_array($this, [self::Discussion, self::Closed], true);
    }

    public function allowsActionItems(): bool
    {
        return $this === self::Discussion;
    }

    public function isReadOnly(): bool
    {
        return $this === self::Closed;
    }

    public function order(): int
    {
        return array_search($this, self::cases(), true);
    }
}
