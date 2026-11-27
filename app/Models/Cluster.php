<?php

namespace App\Models;

use Database\Factories\ClusterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['zone_id', 'title', 'x', 'y', 'concluded_at', 'deferred_at'])]
class Cluster extends Model
{
    /** @use HasFactory<ClusterFactory> */
    use HasFactory;

    /*
     * Cluster geometry on the board, in pixels. Must match resources/js/lib/board.js.
     */
    public const WIDTH = Card::WIDTH + 2 * self::PADDING;

    public const PADDING = 12;

    public const TITLE_HEIGHT = 40;

    public const CARD_GAP = 10;

    /**
     * Space kept between a cluster and the cards it pushes out of its way.
     */
    private const CLEARANCE = 16;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'concluded_at' => 'datetime',
            'deferred_at' => 'datetime',
        ];
    }

    public static function heightFor(int $cardCount): int
    {
        return self::TITLE_HEIGHT + $cardCount * (Card::HEIGHT + self::CARD_GAP) - self::CARD_GAP + self::PADDING;
    }

    /**
     * Moves free-standing cards that the cluster now covers to just below it,
     * so a growing cluster never hides cards that are not part of it.
     */
    public function makeRoom(): void
    {
        $bottom = $this->y + self::heightFor($this->cards()->count());

        $this->board->cards()
            ->where('zone_id', $this->zone_id)
            ->whereNull('cluster_id')
            ->where('x', '<', $this->x + self::WIDTH)
            ->where('x', '>', $this->x - Card::WIDTH)
            ->where('y', '<', $bottom)
            ->where('y', '>', $this->y - Card::HEIGHT)
            ->update(['y' => $bottom + self::CLEARANCE]);
    }

    /**
     * @return BelongsTo<Board, $this>
     */
    public function board(): BelongsTo
    {
        return $this->belongsTo(Board::class);
    }

    /**
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class)->orderBy('id');
    }

    /**
     * A cluster of one card is not a group any more: the card is set free where the cluster stood.
     */
    public function dissolveIfTrivial(): void
    {
        $remaining = $this->cards()->get();

        if ($remaining->count() > 1) {
            return;
        }

        $remaining->each->update(['cluster_id' => null, 'zone_id' => $this->zone_id, 'x' => $this->x, 'y' => $this->y]);
        $this->delete();
    }

    /**
     * Frees all cards of the cluster, laid out in a column where the cluster stood, and removes it.
     */
    public function breakUp(): void
    {
        foreach ($this->cards()->get() as $index => $card) {
            $card->update([
                'cluster_id' => null,
                'zone_id' => $this->zone_id,
                'x' => $this->x,
                'y' => $this->y + $index * (Card::HEIGHT + 16),
            ]);
        }

        $this->delete();
    }

    /**
     * @return BelongsTo<Zone, $this>
     */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /**
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }
}
