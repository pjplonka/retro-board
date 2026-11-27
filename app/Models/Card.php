<?php

namespace App\Models;

use Database\Factories\CardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['zone_id', 'cluster_id', 'author_id', 'text', 'x', 'y', 'locked_by_id', 'locked_at', 'concluded_at', 'deferred_at', 'carried_over'])]
class Card extends Model
{
    /** @use HasFactory<CardFactory> */
    use HasFactory;

    /**
     * A drag lock older than this is considered abandoned (e.g. the holder disconnected mid-drag).
     */
    public const LOCK_TTL_SECONDS = 30;

    /*
     * Size of a card on the board in pixels, used when the server lays cards out.
     * Must match resources/js/lib/board.js.
     */
    public const WIDTH = 180;

    public const HEIGHT = 120;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'locked_at' => 'datetime',
            'concluded_at' => 'datetime',
            'deferred_at' => 'datetime',
            'carried_over' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    /**
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * @return BelongsTo<Cluster, $this>
     */
    public function cluster(): BelongsTo
    {
        return $this->belongsTo(Cluster::class);
    }

    /**
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /**
     * Puts the card into a cluster (and the cluster's zone), releasing any drag lock.
     * A cluster the card leaves behind with a single card is dissolved.
     */
    public function joinCluster(Cluster $cluster): void
    {
        $previousCluster = $this->cluster;

        $this->update(['cluster_id' => $cluster->id, 'zone_id' => $cluster->zone_id, 'locked_by_id' => null, 'locked_at' => null]);

        if ($previousCluster && $previousCluster->isNot($cluster)) {
            $previousCluster->dissolveIfTrivial();
        }

        $cluster->makeRoom();
    }

    /**
     * Places the card on its own at a position in a zone, releasing any drag lock.
     * A cluster the card leaves behind with a single card is dissolved.
     */
    public function placeFreely(int $zoneId, int $x, int $y): void
    {
        $previousCluster = $this->cluster;

        $this->update(['cluster_id' => null, 'zone_id' => $zoneId, 'x' => $x, 'y' => $y, 'locked_by_id' => null, 'locked_at' => null]);

        $previousCluster?->dissolveIfTrivial();
    }

    public function isAuthoredBy(?Participant $participant): bool
    {
        return $participant !== null && $this->author_id === $participant->id;
    }

    /**
     * The participant currently holding the drag lock, if the lock has not expired.
     */
    public function activeLockHolderId(): ?int
    {
        if ($this->locked_by_id === null || $this->locked_at === null) {
            return null;
        }

        return $this->locked_at->gt(now()->subSeconds(self::LOCK_TTL_SECONDS)) ? $this->locked_by_id : null;
    }

    public function isLockedForOtherThan(Participant $participant): bool
    {
        $holderId = $this->activeLockHolderId();

        return $holderId !== null && $holderId !== $participant->id;
    }
}
