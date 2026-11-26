<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Participant;
use App\Models\Vote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PhaseTest extends TestCase
{
    use RefreshDatabase;

    private Participant $facilitator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facilitator = Participant::factory()->create();
    }

    private function boardIn(string $phase): Board
    {
        return Board::factory()->create(['phase' => $phase, 'facilitator_id' => $this->facilitator->id, 'facilitator_seen_at' => now()]);
    }

    public function test_only_the_facilitator_switches_phases(): void
    {
        $board = $this->boardIn('writing');

        $this->actingAs(Participant::factory()->create())->put(route('phase.update', $board), ['phase' => 'grouping'])->assertForbidden();
        $this->actingAs($this->facilitator)->put(route('phase.update', $board), ['phase' => 'grouping'])->assertSessionHasNoErrors();

        $this->assertSame('grouping', $board->fresh()->phase->value);
    }

    public function test_without_a_facilitator_the_board_stays_in_its_phase(): void
    {
        $board = Board::factory()->create(['phase' => 'writing']);

        $this->actingAs(Participant::factory()->create())->put(route('phase.update', $board), ['phase' => 'grouping'])->assertForbidden();

        $this->assertSame('writing', $board->fresh()->phase->value);
    }

    public function test_going_back_from_voting_discards_the_votes(): void
    {
        $board = $this->boardIn('voting');
        Vote::factory()->for($board)->count(3)->create();

        $this->actingAs($this->facilitator)->put(route('phase.update', $board), ['phase' => 'grouping']);

        $this->assertSame(0, $board->votes()->count());
    }

    public function test_moving_from_voting_to_discussion_keeps_the_votes(): void
    {
        $board = $this->boardIn('voting');
        Vote::factory()->for($board)->count(3)->create();

        $this->actingAs($this->facilitator)->put(route('phase.update', $board), ['phase' => 'discussion']);

        $this->assertSame(3, $board->votes()->count());
    }

    public function test_vote_budget_can_be_changed_only_before_voting(): void
    {
        $board = $this->boardIn('grouping');

        $this->actingAs($this->facilitator)->patch(route('boards.settings', $board), ['votes_per_participant' => 5])->assertSessionHasNoErrors();
        $this->assertSame(5, $board->fresh()->votes_per_participant);

        $board->update(['phase' => 'voting']);
        $this->actingAs($this->facilitator)->patch(route('boards.settings', $board), ['votes_per_participant' => 7])->assertSessionHasErrors('votes_per_participant');
    }
}
