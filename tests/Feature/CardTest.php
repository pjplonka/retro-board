<?php

namespace Tests\Feature;

use App\Events\CardSaved;
use App\Models\Board;
use App\Models\Card;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class CardTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    private Zone $zone;

    private Participant $author;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create();
        $this->zone = Zone::factory()->for($this->board)->create();
        $this->author = Participant::factory()->create();
    }

    public function test_a_participant_adds_a_card_to_a_zone(): void
    {
        Event::fake([CardSaved::class]);

        $this->actingAs($this->author)
            ->postJson(route('cards.store', $this->board), ['zone_id' => $this->zone->id, 'text' => 'Deploys are slow', 'x' => 10, 'y' => 20])
            ->assertCreated()
            ->assertJsonPath('data.text', 'Deploys are slow')
            ->assertJsonPath('data.is_mine', true);

        $this->assertSame($this->author->id, Card::sole()->author_id);
    }

    public function test_the_broadcast_of_a_new_card_hides_its_text_while_writing(): void
    {
        Event::fake([CardSaved::class]);

        $this->actingAs($this->author)
            ->postJson(route('cards.store', $this->board), ['zone_id' => $this->zone->id, 'text' => 'Secret', 'x' => 0, 'y' => 0]);

        Event::assertDispatched(CardSaved::class, fn (CardSaved $event) => $event->payload['text'] === null
            && $event->payload['is_face_down'] === true
            && $event->payload['is_mine'] === false);
    }

    public function test_a_card_cannot_be_placed_in_a_zone_of_another_board(): void
    {
        $foreignZone = Zone::factory()->create();

        $this->actingAs($this->author)
            ->postJson(route('cards.store', $this->board), ['zone_id' => $foreignZone->id, 'text' => 'x', 'x' => 0, 'y' => 0])
            ->assertUnprocessable();
    }

    public function test_cards_cannot_be_added_once_voting_has_started(): void
    {
        $this->board->update(['phase' => 'voting']);

        $this->actingAs($this->author)
            ->postJson(route('cards.store', $this->board), ['zone_id' => $this->zone->id, 'text' => 'Late', 'x' => 0, 'y' => 0])
            ->assertConflict();
    }

    public function test_only_the_author_or_the_facilitator_can_edit_or_delete_a_card(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create(['author_id' => $this->author->id]);
        $someoneElse = Participant::factory()->create();
        $facilitator = Participant::factory()->create();
        $this->board->update(['facilitator_id' => $facilitator->id]);

        $this->actingAs($someoneElse)->patchJson(route('cards.update', $card), ['text' => 'Hacked'])->assertForbidden();
        $this->actingAs($someoneElse)->deleteJson(route('cards.destroy', $card))->assertForbidden();

        $this->actingAs($this->author)->patchJson(route('cards.update', $card), ['text' => 'Better wording'])->assertOk();
        $this->assertSame('Better wording', $card->fresh()->text);

        $this->actingAs($facilitator)->deleteJson(route('cards.destroy', $card))->assertNoContent();
        $this->assertModelMissing($card);
    }

    public function test_anyone_can_move_any_card_to_another_zone(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create(['author_id' => $this->author->id]);
        $otherZone = Zone::factory()->for($this->board)->create();

        $this->actingAs(Participant::factory()->create())
            ->putJson(route('cards.move', $card), ['zone_id' => $otherZone->id, 'x' => 100, 'y' => 250])
            ->assertOk();

        $card->refresh();
        $this->assertSame([$otherZone->id, 100, 250], [$card->zone_id, $card->x, $card->y]);
    }

    public function test_a_card_being_dragged_by_someone_cannot_be_grabbed_or_moved_by_another(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();
        $ania = Participant::factory()->create();
        $bartek = Participant::factory()->create();

        $this->actingAs($ania)->postJson(route('cards.lock', $card))->assertNoContent();

        $this->actingAs($bartek)->postJson(route('cards.lock', $card))->assertConflict();
        $this->actingAs($bartek)->putJson(route('cards.move', $card), ['zone_id' => $this->zone->id, 'x' => 0, 'y' => 0])->assertConflict();

        $this->actingAs($ania)->putJson(route('cards.move', $card), ['zone_id' => $this->zone->id, 'x' => 5, 'y' => 5])->assertOk();
        $this->assertNull($card->fresh()->locked_by_id);

        $this->actingAs($bartek)->postJson(route('cards.lock', $card))->assertNoContent();
    }

    public function test_an_abandoned_drag_lock_expires(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create([
            'locked_by_id' => Participant::factory()->create()->id,
            'locked_at' => now()->subSeconds(Card::LOCK_TTL_SECONDS + 1),
        ]);

        $this->actingAs(Participant::factory()->create())->postJson(route('cards.lock', $card))->assertNoContent();
    }

    public function test_cards_cannot_be_moved_once_voting_has_started(): void
    {
        $card = Card::factory()->for($this->board)->for($this->zone)->create();
        $this->board->update(['phase' => 'voting']);

        $this->actingAs(Participant::factory()->create())
            ->putJson(route('cards.move', $card), ['zone_id' => $this->zone->id, 'x' => 0, 'y' => 0])
            ->assertForbidden();
    }

    public function test_a_card_added_without_a_position_goes_to_the_first_free_spot(): void
    {
        $this->card(['x' => 16, 'y' => 16]);

        $placed = $this->actingAs($this->author)
            ->postJson(route('cards.store', $this->board), ['zone_id' => $this->zone->id, 'text' => 'Auto'])
            ->assertCreated()
            ->json('data');

        $this->assertSame([Zone::WIDTH - Card::WIDTH - 16, 16], [$placed['x'], $placed['y']]);
    }

    public function test_cards_added_one_after_another_without_a_position_never_overlap(): void
    {
        foreach (range(1, 6) as $index) {
            $this->actingAs($this->author)->postJson(route('cards.store', $this->board), ['zone_id' => $this->zone->id, 'text' => "Card {$index}"]);
        }

        $positions = Card::all()->map(fn (Card $card) => "{$card->x},{$card->y}");
        $this->assertCount(6, $positions->unique());
    }

    public function test_a_card_grows_with_its_text_up_to_a_maximum_height(): void
    {
        $this->assertSame(Card::MIN_HEIGHT, Card::heightFor('Krótko'));
        $this->assertGreaterThan(Card::MIN_HEIGHT, Card::heightFor(str_repeat('słowo ', 20)));
        $this->assertLessThan(Card::MAX_HEIGHT, Card::heightFor(str_repeat('słowo ', 20)));
        $this->assertSame(Card::MAX_HEIGHT, Card::heightFor(str_repeat('a', 280)));
        $this->assertGreaterThan(Card::heightFor('jedna linia'), Card::heightFor("a\nb\nc\nd\ne\nf"));
    }

    public function test_tall_cards_added_without_a_position_never_overlap(): void
    {
        foreach (range(1, 6) as $index) {
            $this->actingAs($this->author)->postJson(route('cards.store', $this->board), ['zone_id' => $this->zone->id, 'text' => str_repeat("Długi tekst {$index} ", 15)]);
        }

        $cards = Card::all();
        foreach ($cards as $card) {
            foreach ($cards->where('id', '>', $card->id) as $other) {
                $overlaps = $card->x < $other->x + Card::WIDTH && $other->x < $card->x + Card::WIDTH
                    && $card->y < $other->y + $other->height() && $other->y < $card->y + $card->height();
                $this->assertFalse($overlaps, "Cards {$card->id} and {$other->id} overlap");
            }
        }
    }

    public function test_others_get_the_height_of_a_face_down_card_so_the_layout_matches(): void
    {
        $card = $this->card(['text' => str_repeat('sekret ', 30)]);

        $this->actingAs(Participant::factory()->create())->get(route('boards.show', $this->board))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('board.cards.0.is_face_down', true)
                ->where('board.cards.0.text', null)
                ->where('board.cards.0.height', $card->height()));
    }

    private function card(array $attributes = []): Card
    {
        return Card::factory()->for($this->board)->for($this->zone)->create($attributes);
    }
}
