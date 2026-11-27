<?php

namespace Tests\Feature;

use App\Enums\BoardTemplate;
use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CarryOverTest extends TestCase
{
    use RefreshDatabase;

    private Board $previous;

    private Participant $participant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->participant = Participant::factory()->create();
        $this->previous = Board::factory()->create(['name' => 'Retro sprint 6', 'phase' => 'closed']);
        $stop = Zone::factory()->for($this->previous)->create(['name' => 'Stop', 'position' => 1]);
        $other = Zone::factory()->for($this->previous)->create(['name' => 'Nie ma takiej strefy w nowym szablonie', 'position' => 2]);

        $cluster = Cluster::factory()->for($this->previous)->create(['zone_id' => $stop->id, 'title' => 'Długie code review', 'deferred_at' => now()]);
        Card::factory()->for($this->previous)->for($stop)->count(2)->create(['cluster_id' => $cluster->id]);
        Card::factory()->for($this->previous)->for($other)->create(['text' => 'Za dużo spotkań', 'deferred_at' => now()]);
        Card::factory()->for($this->previous)->for($stop)->create(['text' => 'Omówione już', 'concluded_at' => now()]);
    }

    public function test_the_new_board_form_offers_deferred_topics_of_earlier_boards(): void
    {
        $this->actingAs($this->participant)->get(route('boards.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('carryOverSources', 1)
                ->where('carryOverSources.0.name', 'Retro sprint 6')
                ->where('carryOverSources.0.deferred_topics', ['Długie code review', 'Za dużo spotkań']));
    }

    public function test_deferred_topics_become_face_up_cards_on_the_new_board(): void
    {
        $this->actingAs($this->participant)->post(route('boards.store'), [
            'name' => 'Retro sprint 7',
            'template' => BoardTemplate::StartStopContinue->value,
            'carry_over_from' => $this->previous->id,
        ])->assertRedirect();

        $board = Board::where('name', 'Retro sprint 7')->sole();
        $carried = $board->cards()->with('zone')->get();

        $this->assertSame(['Długie code review', 'Za dużo spotkań'], $carried->pluck('text')->sort()->values()->all());
        $this->assertSame('Stop', $carried->firstWhere('text', 'Długie code review')->zone->name);
        $this->assertSame('Start', $carried->firstWhere('text', 'Za dużo spotkań')->zone->name);
        $this->assertTrue($carried->every->carried_over);

        $this->actingAs(Participant::factory()->create())->get(route('boards.show', $board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('board.cards.0.is_face_down', false)
                ->where('board.cards.0.carried_over', true));
    }

    public function test_deferred_topics_are_carried_over_only_once(): void
    {
        $this->actingAs($this->participant)->post(route('boards.store'), [
            'name' => 'Retro sprint 7',
            'template' => BoardTemplate::StartStopContinue->value,
            'carry_over_from' => $this->previous->id,
        ]);

        $this->actingAs($this->participant)->get(route('boards.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('carryOverSources', 0));
    }

    public function test_a_board_can_be_created_without_carrying_anything_over(): void
    {
        $this->actingAs($this->participant)->post(route('boards.store'), [
            'name' => 'Retro sprint 7',
            'template' => BoardTemplate::StartStopContinue->value,
            'carry_over_from' => null,
        ]);

        $this->assertSame(0, Board::where('name', 'Retro sprint 7')->sole()->cards()->count());
    }
}
