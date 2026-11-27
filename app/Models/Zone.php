<?php

namespace App\Models;

use Database\Factories\ZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'color', 'position'])]
class Zone extends Model
{
    /** @use HasFactory<ZoneFactory> */
    use HasFactory;

    public const COLORS = ['green', 'pink', 'blue', 'yellow', 'purple', 'orange'];

    /**
     * Width of a zone on the board in pixels. Must match resources/js/lib/board.js.
     */
    public const WIDTH = 440;

    /**
     * Distance kept from the zone's edge and between auto-placed cards.
     */
    private const SPACING = 16;

    /**
     * The first spot (two columns, top to bottom) where a card of the given height
     * fits without touching a free card or a cluster.
     *
     * @return array{x: int, y: int}
     */
    public function firstFreeSpot(int $height = Card::MIN_HEIGHT): array
    {
        $obstacles = $this->cards()->whereNull('cluster_id')->get(['x', 'y', 'text'])
            ->map(fn (Card $card) => [$card->x, $card->y, Card::WIDTH, $card->height()])
            ->concat(Cluster::query()->where('zone_id', $this->id)->with('cards:id,cluster_id,text')->get()
                ->map(fn (Cluster $cluster) => [$cluster->x, $cluster->y, Cluster::WIDTH, Cluster::heightFor($cluster->cards)]));

        $columns = [self::SPACING, self::WIDTH - Card::WIDTH - self::SPACING];

        for ($y = self::SPACING; ; $y += 4) {
            foreach ($columns as $x) {
                $covered = $obstacles->contains(fn (array $obstacle) => $x < $obstacle[0] + $obstacle[2]
                    && $x + Card::WIDTH > $obstacle[0]
                    && $y < $obstacle[1] + $obstacle[3] + self::SPACING
                    && $y + $height + self::SPACING > $obstacle[1]);

                if (! $covered) {
                    return ['x' => $x, 'y' => $y];
                }
            }
        }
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
        return $this->hasMany(Card::class);
    }
}
