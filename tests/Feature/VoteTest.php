<?php

namespace Tests\Feature;

use App\Events\VotesCounted;
use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class VoteTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    private Zone $zone;

    private Participant $voter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['phase' => 'voting', 'votes_per_participant' => 3]);
        $this->zone = Zone::factory()->for($this->board)->create();
        $this->voter = Participant::factory()->create();
    }

    public function test_a_participant_can_put_several_votes_on_one_cluster(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id]);

        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['cluster_id' => $cluster->id])->assertCreated();
        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['cluster_id' => $cluster->id])
            ->assertCreated()
            ->assertJsonPath("my_votes.clusters.{$cluster->id}", 2);
    }

    public function test_a_participant_cannot_spend_more_votes_than_the_budget(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();

        foreach (range(1, 3) as $ignored) {
            $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id])->assertCreated();
        }

        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id])->assertJsonValidationErrors('votes');
        $this->assertSame(3, $this->board->votes()->count());
    }

    public function test_a_card_inside_a_cluster_cannot_be_voted_on_separately(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->zone->id]);
        $card = Card::factory()->for($this->board)->for($this->zone)->create(['cluster_id' => $cluster->id]);

        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id])->assertJsonValidationErrors('card_id');
    }

    public function test_a_vote_can_be_taken_back(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();
        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id]);

        $this->actingAs($this->voter)->deleteJson(route('votes.destroy', $this->board), ['card_id' => $card->id])->assertOk();

        $this->assertSame(0, $this->board->votes()->count());
    }

    public function test_voting_is_only_possible_in_the_voting_phase(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();
        $this->board->update(['phase' => 'grouping']);

        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id])->assertConflict();
    }

    public function test_others_votes_are_hidden_while_voting_and_revealed_in_discussion(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();
        $this->board->votes()->create(['participant_id' => Participant::factory()->create()->id, 'card_id' => $card->id]);

        $this->actingAs($this->voter)->get(route('boards.show', $this->board))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('board.vote_totals', null));

        $this->board->update(['phase' => 'discussion']);

        $this->actingAs($this->voter)->get(route('boards.show', $this->board))
            ->assertInertia(fn (AssertableInertia $page) => $page->where("board.vote_totals.cards.{$card->id}", 1));
    }

    public function test_spending_a_vote_shares_only_how_many_votes_the_participant_has_used(): void
    {
        Event::fake([VotesCounted::class]);
        $card = Card::factory()->for($this->board)->create(['zone_id' => $this->zone->id]);

        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id])->assertCreated();
        $this->actingAs($this->voter)->postJson(route('votes.store', $this->board), ['card_id' => $card->id])->assertCreated();
        $this->actingAs($this->voter)->deleteJson(route('votes.destroy', $this->board), ['card_id' => $card->id])->assertOk();

        Event::assertDispatched(VotesCounted::class, 3);
        Event::assertDispatched(VotesCounted::class, fn (VotesCounted $event) => $event->broadcastWith() === ['participant_id' => $this->voter->id, 'votes_used' => 1]);
    }

    public function test_the_board_tells_how_many_votes_each_participant_has_used_while_voting(): void
    {
        $card = Card::factory()->for($this->board)->create(['zone_id' => $this->zone->id]);
        $this->board->votes()->createMany([
            ['card_id' => $card->id, 'participant_id' => $this->voter->id],
            ['card_id' => $card->id, 'participant_id' => $this->voter->id],
        ]);

        $this->actingAs(Participant::factory()->create())->get(route('boards.show', $this->board))
            ->assertInertia(fn (AssertableInertia $page) => $page->where("board.votes_used.{$this->voter->id}", 2));
    }
}
