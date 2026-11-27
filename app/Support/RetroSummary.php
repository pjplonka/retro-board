<?php

namespace App\Support;

use App\Models\ActionItem;
use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use Illuminate\Support\Collection;

/**
 * The outcome of a retrospective: its topics ranked by votes, and the action items agreed on.
 */
class RetroSummary
{
    /**
     * Each action item in the Slack message starts with one of these, in random order (no repeats while they last).
     */
    private const SLACK_EMOJIS = ['🚀', '🎯', '🔥', '💡', '🛠️', '✨', '📌', '🧹', '⚡', '🌱', '🔧', '📈', '🧭', '🏁', '💪', '🤝', '🧩', '🔍', '📣', '🍀'];

    public function __construct(private Board $board)
    {
        $this->board->loadMissing(['zones', 'cards', 'clusters', 'actionItems']);
    }

    /**
     * Clusters and free-standing cards, most voted first.
     *
     * @return Collection<int, array{type: string, id: int, title: string, zone: string, votes: int, concluded: bool, deferred: bool, cards: list<string>}>
     */
    public function rankedTopics(): Collection
    {
        $totals = $this->board->voteTally();
        $zoneNames = $this->board->zones->pluck('name', 'id');
        $zonePositions = $this->board->zones->pluck('position', 'id');

        $clusters = $this->board->clusters->map(function (Cluster $cluster) use ($totals, $zoneNames) {
            $cards = $this->board->cards->where('cluster_id', $cluster->id)->sortBy('id')->pluck('text')->values()->all();

            return [
                'type' => 'cluster',
                'id' => $cluster->id,
                'zone_id' => $cluster->zone_id,
                'title' => $cluster->title !== '' ? $cluster->title : ($cards[0] ?? 'Bez tytułu'),
                'zone' => $zoneNames[$cluster->zone_id] ?? '',
                'votes' => $totals['clusters']->{$cluster->id} ?? 0,
                'concluded' => $cluster->concluded_at !== null,
                'deferred' => $cluster->deferred_at !== null,
                'cards' => $cards,
            ];
        });

        $freeCards = $this->board->cards->whereNull('cluster_id')->map(fn (Card $card) => [
            'type' => 'card',
            'id' => $card->id,
            'zone_id' => $card->zone_id,
            'title' => $card->text,
            'zone' => $zoneNames[$card->zone_id] ?? '',
            'votes' => $totals['cards']->{$card->id} ?? 0,
            'concluded' => $card->concluded_at !== null,
            'deferred' => $card->deferred_at !== null,
            'cards' => [],
        ]);

        return $clusters->concat($freeCards)
            ->sortBy([['votes', 'desc'], fn ($a, $b) => ($zonePositions[$a['zone_id']] ?? 0) <=> ($zonePositions[$b['zone_id']] ?? 0)])
            ->values();
    }

    public function toMarkdown(): string
    {
        $lines = [
            "# {$this->board->name}",
            '',
            '_Retro z '.$this->board->created_at->locale('pl')->isoFormat('D MMMM YYYY').'_',
            '',
            '## Tematy według głosów',
            '',
        ];

        foreach ($this->rankedTopics() as $index => $topic) {
            $lines[] = sprintf('%d. **%s** — %s (%s)%s', $index + 1, $this->inline($topic['title']), $this->votesLabel($topic['votes']), $topic['zone'], $this->outcomeLabel($topic));

            foreach ($topic['cards'] as $text) {
                $lines[] = '    - '.$this->inline($text);
            }
        }

        $lines[] = '';
        $lines[] = '## Action Items';
        $lines[] = '';

        $topicTitles = $this->rankedTopics()->mapWithKeys(fn ($topic) => ["{$topic['type']}:{$topic['id']}" => $topic['title']]);

        if ($this->board->actionItems->isEmpty()) {
            $lines[] = '_Brak._';
        }

        foreach ($this->board->actionItems as $item) {
            $line = '- [ ] '.$this->inline($item->text);
            $line .= $item->owner !== '' ? " — **{$this->inline($item->owner)}**" : '';
            $topic = $this->topicTitleOf($item, $topicTitles);
            $line .= $topic ? " _(temat: {$this->inline($topic)})_" : '';
            $lines[] = $line;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * The action items as a Slack message (Slack's own markup: *bold*, _italic_), ready to paste.
     */
    public function actionItemsForSlack(): string
    {
        $emojis = collect(self::SLACK_EMOJIS)->shuffle()->values();

        $date = $this->board->created_at->locale('pl')->isoFormat('D MMMM YYYY');

        $lines = ["*Action Items z retro „{$this->inline($this->board->name)}” ({$date})*", ''];

        if ($this->board->actionItems->isEmpty()) {
            $lines[] = '_Nic nie ustaliliśmy._';
        }

        foreach ($this->board->actionItems->values() as $index => $item) {
            $line = $emojis[$index % $emojis->count()].' '.$this->inline($item->text);
            $line .= $item->owner !== '' ? ' → *'.$this->inline($item->owner).'*' : '';
            $lines[] = $line;
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  Collection<string, string>  $topicTitles
     */
    private function topicTitleOf(ActionItem $item, Collection $topicTitles): ?string
    {
        return match (true) {
            $item->cluster_id !== null => $topicTitles["cluster:{$item->cluster_id}"] ?? null,
            $item->card_id !== null => $topicTitles["card:{$item->card_id}"] ?? null,
            default => null,
        };
    }

    /**
     * @param  array{concluded: bool, deferred: bool}  $topic
     */
    private function outcomeLabel(array $topic): string
    {
        return match (true) {
            $topic['concluded'] => ' ✓ omówiony',
            $topic['deferred'] => ' ↪ na następne retro',
            default => '',
        };
    }

    private function votesLabel(int $votes): string
    {
        return match (true) {
            $votes === 1 => '1 głos',
            $votes % 10 >= 2 && $votes % 10 <= 4 && ($votes % 100 < 10 || $votes % 100 >= 20) => "{$votes} głosy",
            default => "{$votes} głosów",
        };
    }

    /**
     * Keeps multi-line card texts on one Markdown list line.
     */
    private function inline(string $text): string
    {
        return trim(preg_replace('/\s*\R\s*/u', ' / ', $text));
    }
}
