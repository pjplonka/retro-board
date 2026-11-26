<?php

namespace App\Models;

use App\Enums\Phase;
use Database\Factories\BoardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'phase', 'votes_per_participant', 'facilitator_id', 'facilitator_seen_at', 'timer_started_at', 'timer_ends_at', 'discussed_type', 'discussed_id', 'archived_at'])]
class Board extends Model
{
    /** @use HasFactory<BoardFactory> */
    use HasFactory, HasUlids;

    /**
     * How long an absent facilitator keeps the role before anyone may claim it.
     */
    public const FACILITATOR_GRACE_SECONDS = 30;

    protected $attributes = [
        'phase' => 'writing',
        'votes_per_participant' => 3,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'phase' => Phase::class,
            'votes_per_participant' => 'integer',
            'facilitator_seen_at' => 'datetime',
            'timer_started_at' => 'datetime',
            'timer_ends_at' => 'datetime',
            'archived_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Zone, $this>
     */
    public function zones(): HasMany
    {
        return $this->hasMany(Zone::class)->orderBy('position');
    }

    /**
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /**
     * @return HasMany<Cluster, $this>
     */
    public function clusters(): HasMany
    {
        return $this->hasMany(Cluster::class);
    }

    /**
     * @return HasMany<Vote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(Vote::class);
    }

    /**
     * @return HasMany<ActionItem, $this>
     */
    public function actionItems(): HasMany
    {
        return $this->hasMany(ActionItem::class);
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function facilitator(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'facilitator_id');
    }

    public function isFacilitatedBy(Participant $participant): bool
    {
        return $this->facilitator_id === $participant->id;
    }

    /**
     * Whether the facilitator role is held by someone who has been seen recently.
     */
    public function hasPresentFacilitator(): bool
    {
        return $this->facilitator_id !== null
            && $this->facilitator_seen_at !== null
            && $this->facilitator_seen_at->gt(now()->subSeconds(self::FACILITATOR_GRACE_SECONDS));
    }

    /**
     * Votes counted per voting target, either of one participant or of everyone.
     *
     * @return array{cards: object, clusters: object}
     */
    public function voteTally(?Participant $participant = null): array
    {
        $tally = ['cards' => [], 'clusters' => []];

        $votes = $this->votes()
            ->when($participant, fn ($query) => $query->where('participant_id', $participant->id))
            ->get(['card_id', 'cluster_id']);

        foreach ($votes as $vote) {
            if ($vote->cluster_id !== null) {
                $tally['clusters'][$vote->cluster_id] = ($tally['clusters'][$vote->cluster_id] ?? 0) + 1;
            } elseif ($vote->card_id !== null) {
                $tally['cards'][$vote->card_id] = ($tally['cards'][$vote->card_id] ?? 0) + 1;
            }
        }

        // Objects, so that an empty tally is serialized as {} rather than [].
        return ['cards' => (object) $tally['cards'], 'clusters' => (object) $tally['clusters']];
    }

    public function channelName(): string
    {
        return 'board.'.$this->id;
    }
}
