<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Participant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class JoinTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_opening_a_board_are_asked_for_a_nickname_first(): void
    {
        $board = Board::factory()->create();

        $this->get(route('boards.show', $board))->assertRedirect(route('join'));
    }

    public function test_joining_with_a_nickname_creates_a_participant_and_returns_to_the_board(): void
    {
        $board = Board::factory()->create();
        $this->get(route('boards.show', $board));

        $this->post(route('join.store'), ['name' => 'Ania'])->assertRedirect(route('boards.show', $board));

        $this->assertAuthenticated();
        $this->assertSame('Ania', Participant::sole()->name);
    }

    public function test_joining_again_renames_the_participant_instead_of_creating_another(): void
    {
        $participant = Participant::factory()->create(['name' => 'Ania']);

        $this->actingAs($participant)->post(route('join.store'), ['name' => 'Anna']);

        $this->assertSame('Anna', $participant->fresh()->name);
        $this->assertSame(1, Participant::count());
    }

    public function test_nickname_is_required(): void
    {
        $this->post(route('join.store'), ['name' => ''])->assertSessionHasErrors('name');
    }

    public function test_a_nickname_may_be_up_to_100_characters_long(): void
    {
        $this->post(route('join.store'), ['name' => str_repeat('a', 101)])->assertSessionHasErrors('name');

        $this->post(route('join.store'), ['name' => str_repeat('a', 100)])->assertSessionHasNoErrors();
        $this->assertSame(100, mb_strlen(Participant::sole()->name));
    }

    public function test_the_join_page_knows_which_nicknames_are_taken_so_random_ones_do_not_repeat_them(): void
    {
        Participant::factory()->create(['name' => 'Zwinny Bóbr']);
        $me = Participant::factory()->create(['name' => 'Cichy Lis']);

        $this->actingAs($me)->get(route('join'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Join')
                ->where('takenNicknames', ['Zwinny Bóbr']));
    }
}
