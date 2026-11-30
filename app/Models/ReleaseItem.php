<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A piece of work announced to the whole company: either planned for production
 * (no release date yet) or already released on a given day.
 */
#[Fillable(['title', 'description', 'owner', 'link', 'planned_for', 'released_on', 'created_by_id'])]
class ReleaseItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_for' => 'date',
            'released_on' => 'date',
        ];
    }

    public function isReleased(): bool
    {
        return $this->released_on !== null;
    }

    /**
     * @param  Builder<ReleaseItem>  $query
     * @return Builder<ReleaseItem>
     */
    public function scopePlanned(Builder $query): Builder
    {
        return $query->whereNull('released_on');
    }

    /**
     * @param  Builder<ReleaseItem>  $query
     * @return Builder<ReleaseItem>
     */
    public function scopeReleased(Builder $query): Builder
    {
        return $query->whereNotNull('released_on');
    }

    /**
     * @return BelongsTo<Participant, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'created_by_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function toPageArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description ?? '',
            'owner' => $this->owner,
            'link' => $this->link,
            'planned_for' => $this->planned_for?->toDateString(),
            'released_on' => $this->released_on?->toDateString(),
        ];
    }
}
