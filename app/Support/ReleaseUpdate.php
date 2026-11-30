<?php

namespace App\Support;

use App\Models\ReleaseItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The production update for the whole company, as a Slack message: what was released
 * in the last days and what is coming next.
 */
class ReleaseUpdate
{
    public function __construct(private int $days = 7) {}

    public function forSlack(): string
    {
        $since = CarbonImmutable::today()->subDays($this->days - 1);
        $released = ReleaseItem::query()->released()->where('released_on', '>=', $since)->orderByDesc('released_on')->orderBy('id')->get();
        $planned = ReleaseItem::query()->planned()->orderByRaw('planned_for is null')->orderBy('planned_for')->orderBy('id')->get();

        $period = $since->locale('pl')->isoFormat('D MMMM').' – '.CarbonImmutable::today()->locale('pl')->isoFormat('D MMMM YYYY');
        $lines = ["*Co nowego na produkcji* ({$period})", ''];

        $lines[] = '*✅ Weszło na produkcję*';
        $lines = [...$lines, ...$this->itemLines($released, fn (ReleaseItem $item) => $item->released_on->locale('pl')->isoFormat('D MMM'))];
        $lines[] = '';
        $lines[] = '*🔜 Będzie na produkcji*';
        $lines = [...$lines, ...$this->itemLines($planned, fn (ReleaseItem $item) => $item->planned_for?->locale('pl')->isoFormat('D MMM'))];

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  Collection<int, ReleaseItem>  $items
     * @param  callable(ReleaseItem): ?string  $dateOf
     * @return list<string>
     */
    private function itemLines(Collection $items, callable $dateOf): array
    {
        if ($items->isEmpty()) {
            return ['_Nic._'];
        }

        return $items->map(function (ReleaseItem $item) use ($dateOf) {
            $line = '• '.$this->inline($item->title);
            $line .= $item->owner !== '' ? ' → *'.$this->inline($item->owner).'*' : '';
            $date = $dateOf($item);
            $line .= $date ? " _({$date})_" : '';
            $line .= $item->link ? " {$item->link}" : '';

            return $line;
        })->all();
    }

    private function inline(string $text): string
    {
        return trim(preg_replace('/\s*\R\s*/u', ' / ', $text));
    }
}
