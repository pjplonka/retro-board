<?php

namespace Tests\Feature;

use App\Enums\BoardTemplate;
use App\Models\Board;
use App\Models\Card;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class BoardTest extends TestCase
{
    use RefreshDatabase;

    public function test_creating_a_board_from_a_template_gives_it_the_template_zones(): void
    {
        $this->actingAs(Participant::factory()->create())
            ->post(route('boards.store'), ['name' => 'Retro sprint 12', 'template' => BoardTemplate::StartStopContinue->value])
            ->assertRedirect();

        $board = Board::sole();
        $this->assertSame('Retro sprint 12', $board->name);
        $this->assertSame('writing', $board->phase->value);
        $this->assertSame(['Start', 'Stop', 'Continue'], $board->zones->pluck('name')->all());
    }

    public function test_the_board_list_shows_active_boards_only(): void
    {
        Board::factory()->create(['name' => 'Active']);
        Board::factory()->create(['name' => 'Old', 'archived_at' => now()]);

        $this->actingAs(Participant::factory()->create())
            ->get(route('boards.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Boards/Index')
                ->has('boards', 1)
                ->where('boards.0.name', 'Active'));
    }

    public function test_while_writing_others_cards_are_face_down_and_own_cards_are_readable(): void
    {
        $viewer = Participant::factory()->create();
        $board = Board::factory()->create();
        $mine = Card::factory()->for($board)->create(['author_id' => $viewer->id, 'text' => 'Mine']);
        $theirs = Card::factory()->for($board)->create(['text' => 'Secret']);

        $this->actingAs($viewer)
            ->get(route('boards.show', $board))
            ->assertDontSee('Secret')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Boards/Show')
                ->where('board.cards.0.id', $mine->id)
                ->where('board.cards.0.text', 'Mine')
                ->where('board.cards.0.is_mine', true)
                ->where('board.cards.1.id', $theirs->id)
                ->where('board.cards.1.text', null)
                ->where('board.cards.1.is_face_down', true));
    }

    public function test_after_writing_all_cards_are_revealed_but_authors_stay_anonymous(): void
    {
        $board = Board::factory()->create(['phase' => 'grouping']);
        Card::factory()->for($board)->create(['text' => 'Visible now']);

        $this->actingAs(Participant::factory()->create())
            ->get(route('boards.show', $board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('board.cards.0.text', 'Visible now')
                ->where('board.cards.0.is_face_down', false)
                ->where('board.cards.0.is_mine', false)
                ->missing('board.cards.0.author_id'));
    }

    public function test_template_zones_come_with_a_description_of_what_belongs_in_them(): void
    {
        $this->actingAs(Participant::factory()->create())
            ->post(route('boards.store'), ['name' => 'Retro 4L', 'template' => BoardTemplate::FourLs->value]);

        $zones = Board::sole()->zones;
        $this->assertSame(['Liked', 'Learned', 'Lacked', 'Longed for'], $zones->pluck('name')->all());
        $this->assertTrue($zones->every(fn ($zone) => $zone->description !== ''));
    }
}
