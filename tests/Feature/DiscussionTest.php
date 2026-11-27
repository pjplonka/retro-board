<?php

namespace Tests\Feature;

use App\Models\ActionItem;
use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use App\Models\Participant;
use App\Models\Zone;
use App\Support\RetroSummary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class DiscussionTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    private Zone $zone;

    private Participant $facilitator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facilitator = Participant::factory()->create();
        $this->board = Board::factory()->create([
            'name' => 'Retro sprint 7',
            'phase' => 'discussion',
            'facilitator_id' => $this->facilitator->id,
            'facilitator_seen_at' => now(),
        ]);
        $this->zone = Zone::factory()->for($this->board)->create(['name' => 'Co poprawić']);
    }

    private function vote(array $target, int $times): void
    {
        foreach (range(1, $times) as $ignored) {
            $this->board->votes()->create([...$target, 'participant_id' => Participant::factory()->create()->id]);
        }
    }

    public function test_topics_are_ranked_by_votes(): void
    {
        $quiet = Card::factory()->for($this->board)->for($this->zone)->create(['text' => 'Kawa w kuchni']);
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id, 'title' => 'Problemy z CI']);
        Card::factory()->for($this->board)->for($this->zone)->count(2)->create(['cluster_id' => $cluster->id]);
        $this->vote(['card_id' => $quiet->id], 1);
        $this->vote(['cluster_id' => $cluster->id], 4);

        $this->actingAs($this->facilitator)->get(route('boards.show', $this->board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('board.ranked_topics.0.title', 'Problemy z CI')
                ->where('board.ranked_topics.0.votes', 4)
                ->where('board.ranked_topics.1.title', 'Kawa w kuchni'));
    }

    public function test_the_facilitator_points_at_the_topic_being_discussed(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id]);

        $this->actingAs(Participant::factory()->create())->put(route('discussed.update', $this->board), ['type' => 'cluster', 'id' => $cluster->id])->assertForbidden();
        $this->actingAs($this->facilitator)->put(route('discussed.update', $this->board), ['type' => 'cluster', 'id' => $cluster->id])->assertSessionHasNoErrors();

        $this->assertSame(['cluster', $cluster->id], [$this->board->fresh()->discussed_type, $this->board->fresh()->discussed_id]);
    }

    public function test_any_participant_writes_down_an_action_item_during_discussion(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id]);

        $this->actingAs(Participant::factory()->create())
            ->post(route('action-items.store', $this->board), ['text' => 'Zrównoleglić testy', 'owner' => 'Bartek', 'cluster_id' => $cluster->id])
            ->assertSessionHasNoErrors();

        $item = ActionItem::sole();
        $this->assertSame(['Zrównoleglić testy', 'Bartek', $cluster->id], [$item->text, $item->owner, $item->cluster_id]);
    }

    public function test_an_action_item_can_be_added_without_an_owner(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();

        $this->actingAs($this->facilitator)
            ->post(route('action-items.store', $this->board), ['text' => 'Max 2 spotkania dziennie', 'owner' => '', 'card_id' => $card->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $item = ActionItem::sole();
        $this->assertSame(['', $card->id], [$item->owner, $item->card_id]);
    }

    public function test_action_items_cannot_be_added_outside_discussion(): void
    {
        $this->board->update(['phase' => 'closed']);

        $this->actingAs($this->facilitator)
            ->post(route('action-items.store', $this->board), ['text' => 'Za późno'])
            ->assertSessionHasErrors('action_item');
    }

    public function test_the_summary_exports_as_markdown(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id, 'title' => 'Problemy z CI']);
        Card::factory()->for($this->board)->for($this->zone)->create(['cluster_id' => $cluster->id, 'text' => "Wolny\npipeline"]);
        $this->vote(['cluster_id' => $cluster->id], 3);
        $this->board->actionItems()->create(['text' => 'Cache dla zależności', 'owner' => 'Ania', 'cluster_id' => $cluster->id]);

        $markdown = $this->actingAs($this->facilitator)->get(route('boards.export', $this->board))->assertOk()->getContent();

        $this->assertStringContainsString('# Retro sprint 7', $markdown);
        $this->assertStringContainsString('1. **Problemy z CI** — 3 głosy (Co poprawić)', $markdown);
        $this->assertStringContainsString('    - Wolny / pipeline', $markdown);
        $this->assertStringContainsString('- [ ] Cache dla zależności — **Ania** _(temat: Problemy z CI)_', $markdown);
    }

    public function test_the_summary_is_not_available_before_discussion(): void
    {
        $this->board->update(['phase' => 'writing']);

        $this->actingAs($this->facilitator)->get(route('boards.export', $this->board))->assertConflict();
    }

    public function test_closed_boards_are_read_only(): void
    {
        $this->board->update(['phase' => 'closed']);
        $card = Card::factory()->for($this->board)->for($this->zone)->create(['author_id' => $this->facilitator->id]);

        $this->actingAs($this->facilitator)->patchJson(route('cards.update', $card), ['text' => 'Edit'])->assertForbidden();
    }

    public function test_boards_are_archived_and_restored_instead_of_deleted(): void
    {
        $participant = Participant::factory()->create();

        $this->actingAs($participant)->post(route('boards.archive', $this->board));
        $this->assertNotNull($this->board->fresh()->archived_at);

        $this->actingAs($participant)->delete(route('boards.unarchive', $this->board));
        $this->assertNull($this->board->fresh()->archived_at);
    }

    public function test_concluding_the_discussed_topic_moves_on_to_the_most_voted_open_topic(): void
    {
        $first = Card::factory()->for($this->board)->for($this->zone)->create(['text' => 'Deploy']);
        $second = Card::factory()->for($this->board)->for($this->zone)->create(['text' => 'Testy']);
        $third = Card::factory()->for($this->board)->for($this->zone)->create(['text' => 'Kawa']);
        $this->vote(['card_id' => $first->id], 3);
        $this->vote(['card_id' => $second->id], 2);
        $this->vote(['card_id' => $third->id], 1);
        $second->update(['concluded_at' => now()]);
        $this->board->update(['discussed_type' => 'card', 'discussed_id' => $first->id]);

        $this->actingAs($this->facilitator)
            ->put(route('topic-outcomes.update', $this->board), ['type' => 'card', 'id' => $first->id, 'outcome' => 'concluded'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($first->fresh()->concluded_at);
        $this->assertSame($third->id, $this->board->fresh()->discussed_id);

        $this->actingAs($this->facilitator)->get(route('boards.show', $this->board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('board.ranked_topics.0.concluded', true)
                ->where('board.ranked_topics.2.concluded', false));
    }

    public function test_a_concluded_topic_can_be_reopened_and_shows_in_the_summary(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id, 'title' => 'Problemy z CI', 'concluded_at' => now()]);
        Card::factory()->for($this->board)->for($this->zone)->count(2)->create(['cluster_id' => $cluster->id]);

        $this->assertStringContainsString('**Problemy z CI** — 0 głosów (Co poprawić) ✓ omówiony', (new RetroSummary($this->board))->toMarkdown());

        $this->actingAs($this->facilitator)
            ->put(route('topic-outcomes.update', $this->board), ['type' => 'cluster', 'id' => $cluster->id, 'outcome' => null]);

        $this->assertNull($cluster->fresh()->concluded_at);
    }

    public function test_only_the_facilitator_concludes_topics(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();

        $this->actingAs(Participant::factory()->create())
            ->put(route('topic-outcomes.update', $this->board), ['type' => 'card', 'id' => $card->id, 'outcome' => 'concluded'])
            ->assertForbidden();

        $this->assertNull($card->fresh()->concluded_at);
    }

    public function test_a_deferred_topic_is_skipped_when_moving_on_and_marked_in_the_summary(): void
    {
        $first = Card::factory()->for($this->board)->for($this->zone)->create(['text' => 'Deploy']);
        $second = Card::factory()->for($this->board)->for($this->zone)->create(['text' => 'Testy']);
        $this->vote(['card_id' => $first->id], 2);
        $this->vote(['card_id' => $second->id], 1);
        $this->board->update(['discussed_type' => 'card', 'discussed_id' => $first->id]);

        $this->actingAs($this->facilitator)
            ->put(route('topic-outcomes.update', $this->board), ['type' => 'card', 'id' => $first->id, 'outcome' => 'deferred'])
            ->assertSessionHasNoErrors();

        $this->assertNotNull($first->fresh()->deferred_at);
        $this->assertSame($second->id, $this->board->fresh()->discussed_id);
        $this->assertStringContainsString('**Deploy** — 2 głosy (Co poprawić) ↪ na następne retro', (new RetroSummary($this->board->fresh()))->toMarkdown());
    }

    public function test_a_topic_is_either_concluded_or_deferred_never_both(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create(['deferred_at' => now()]);

        $this->actingAs($this->facilitator)
            ->put(route('topic-outcomes.update', $this->board), ['type' => 'card', 'id' => $card->id, 'outcome' => 'concluded']);

        $this->assertNotNull($card->fresh()->concluded_at);
        $this->assertNull($card->fresh()->deferred_at);
    }

    public function test_action_items_export_as_a_slack_message(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id, 'title' => 'Problemy z CI']);
        Card::factory()->for($this->board)->for($this->zone)->count(2)->create(['cluster_id' => $cluster->id]);
        $this->board->actionItems()->create(['text' => 'Cache dla zależności', 'owner' => 'Ania', 'cluster_id' => $cluster->id]);
        $this->board->actionItems()->create(['text' => "Skrócić\ndaily", 'owner' => '']);

        $message = $this->actingAs($this->facilitator)->get(route('boards.export.slack', $this->board))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->getContent();

        $this->assertStringStartsWith('*Action Items z retro „Retro sprint 7”', $message);
        $this->assertStringContainsString('• Cache dla zależności → *Ania* _(temat: Problemy z CI)_', $message);
        $this->assertStringContainsString('• Skrócić / daily → _nikt nie przypisany_', $message);
    }

    public function test_exports_keep_polish_letters_intact(): void
    {
        $this->board->actionItems()->create(['text' => 'Przegląd alertów, ąęśćź', 'owner' => 'Łucja']);

        $message = $this->actingAs($this->facilitator)->get(route('boards.export.slack', $this->board))->getContent();

        $this->assertStringContainsString('• Przegląd alertów, ąęśćź → *Łucja*', $message);
    }

    public function test_the_slack_message_is_not_available_before_discussion(): void
    {
        $this->board->update(['phase' => 'voting']);

        $this->actingAs($this->facilitator)->get(route('boards.export.slack', $this->board))->assertConflict();
    }
}
