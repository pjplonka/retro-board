<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilitatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_board_starts_without_a_facilitator_and_anyone_can_claim_the_role(): void
    {
        $board = Board::factory()->create();
        $ania = Participant::factory()->create();

        $this->assertNull($board->facilitator_id);

        $this->actingAs($ania)->post(route('facilitator.claim', $board))->assertSessionHasNoErrors();

        $this->assertTrue($board->fresh()->isFacilitatedBy($ania));
    }

    public function test_the_role_cannot_be_claimed_from_a_present_facilitator(): void
    {
        $ania = Participant::factory()->create();
        $board = Board::factory()->create(['facilitator_id' => $ania->id, 'facilitator_seen_at' => now()]);

        $this->actingAs(Participant::factory()->create())
            ->post(route('facilitator.claim', $board))
            ->assertSessionHasErrors('facilitator');

        $this->assertTrue($board->fresh()->isFacilitatedBy($ania));
    }

    public function test_the_role_frees_up_after_the_facilitator_has_been_gone_for_the_grace_period(): void
    {
        $board = Board::factory()->create([
            'facilitator_id' => Participant::factory()->create()->id,
            'facilitator_seen_at' => now()->subSeconds(Board::FACILITATOR_GRACE_SECONDS + 1),
        ]);
        $bartek = Participant::factory()->create();

        $this->actingAs($bartek)->post(route('facilitator.claim', $board))->assertSessionHasNoErrors();

        $this->assertTrue($board->fresh()->isFacilitatedBy($bartek));
    }

    public function test_a_heartbeat_keeps_the_facilitator_present(): void
    {
        $ania = Participant::factory()->create();
        $board = Board::factory()->create(['facilitator_id' => $ania->id, 'facilitator_seen_at' => now()->subSeconds(25)]);

        $this->actingAs($ania)->post(route('facilitator.heartbeat', $board))->assertNoContent();
        $this->travel(20)->seconds();

        $this->assertTrue($board->fresh()->hasPresentFacilitator());
    }

    public function test_the_facilitator_hands_the_role_over_to_another_participant(): void
    {
        $ania = Participant::factory()->create();
        $bartek = Participant::factory()->create();
        $board = Board::factory()->create(['facilitator_id' => $ania->id, 'facilitator_seen_at' => now()]);

        $this->actingAs($bartek)->put(route('facilitator.hand-over', $board), ['participant_id' => $bartek->id])->assertForbidden();
        $this->actingAs($ania)->put(route('facilitator.hand-over', $board), ['participant_id' => $bartek->id])->assertSessionHasNoErrors();

        $this->assertTrue($board->fresh()->isFacilitatedBy($bartek));
    }

    public function test_only_the_facilitator_runs_the_timer(): void
    {
        $ania = Participant::factory()->create();
        $board = Board::factory()->create(['facilitator_id' => $ania->id, 'facilitator_seen_at' => now()]);

        $this->actingAs(Participant::factory()->create())->put(route('timer.update', $board), ['seconds' => 300])->assertForbidden();
        $this->actingAs($ania)->put(route('timer.update', $board), ['seconds' => 300])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(now()->addMinutes(5)->timestamp, $board->fresh()->timer_ends_at->timestamp, 2);
    }
}
