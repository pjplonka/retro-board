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

    /**
     * Height of a cluster stacking the given cards (each as tall as its text needs).
     *
     * @param  iterable<Card>  $cards
     */
    public static function heightFor(iterable $cards): int
    {
        $cards = collect($cards);

        return self::TITLE_HEIGHT + $cards->sum(fn (Card $card) => $card->height() + self::CARD_GAP) - ($cards->isEmpty() ? 0 : self::CARD_GAP) + self::PADDING;
    }

    public function height(): int
    {
        return self::heightFor($this->cards()->get(['id', 'cluster_id', 'text']));
    }

    /**
     * Moves free-standing cards that the cluster now covers to just below it,
     * so a growing cluster never hides cards that are not part of it.
     */
    public function makeRoom(): void
    {
        $bottom = $this->y + $this->height();

        $this->board->cards()
            ->where('zone_id', $this->zone_id)
            ->whereNull('cluster_id')
            ->where('x', '<', $this->x + self::WIDTH)
            ->where('x', '>', $this->x - Card::WIDTH)
            ->where('y', '<', $bottom)
            ->where('y', '>', $this->y - Card::MAX_HEIGHT)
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
        $y = $this->y;

        foreach ($this->cards()->get() as $card) {
            $card->update([
                'cluster_id' => null,
                'zone_id' => $this->zone_id,
                'x' => $this->x,
                'y' => $y,
            ]);
            $y += $card->height() + 16;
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
