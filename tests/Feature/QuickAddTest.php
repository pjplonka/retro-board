<?php

namespace Tests\Feature;

use App\Enums\Phase;
use App\Models\Board;
use App\Models\Card;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class QuickAddTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_quick_add_page_lists_only_the_participants_own_cards(): void
    {
        $board = Board::factory()->create();
        $zone = Zone::factory()->for($board)->create();
        $me = Participant::factory()->create();
        Card::factory()->for($board)->create(['zone_id' => $zone->id, 'author_id' => $me->id, 'text' => 'CI is flaky']);
        Card::factory()->for($board)->create(['zone_id' => $zone->id, 'text' => 'Someone else’s secret']);

        $this->actingAs($me)
            ->get(route('boards.quick', $board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Boards/QuickAdd')
                ->where('board.can_add_cards', true)
                ->has('zones', 1)
                ->has('myCards', 1)
                ->where('myCards.0.text', 'CI is flaky'));
    }

    public function test_adding_is_closed_once_the_board_moved_past_grouping(): void
    {
        $board = Board::factory()->create(['phase' => Phase::Voting]);

        $this->actingAs(Participant::factory()->create())
            ->get(route('boards.quick', $board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('board.can_add_cards', false)
                ->where('board.can_edit_cards', true));
    }
}
