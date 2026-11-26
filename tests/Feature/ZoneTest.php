<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Card;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ZoneTest extends TestCase
{
    use RefreshDatabase;

    private Participant $facilitator;

    private Board $board;

    protected function setUp(): void
    {
        parent::setUp();

        $this->facilitator = Participant::factory()->create();
        $this->board = Board::factory()->create(['facilitator_id' => $this->facilitator->id, 'facilitator_seen_at' => now()]);
    }

    public function test_the_facilitator_adds_and_renames_zones_while_writing(): void
    {
        $this->actingAs($this->facilitator)->post(route('zones.store', $this->board), ['name' => 'Kudos', 'color' => 'purple'])->assertSessionHasNoErrors();
        $zone = Zone::sole();

        $this->actingAs($this->facilitator)->patch(route('zones.update', $zone), ['name' => 'Podziękowania'])->assertSessionHasNoErrors();

        $this->assertSame('Podziękowania', $zone->fresh()->name);
    }

    public function test_other_participants_cannot_edit_zones(): void
    {
        $zone = Zone::factory()->for($this->board)->create();

        $this->actingAs(Participant::factory()->create())->patch(route('zones.update', $zone), ['name' => 'Mine now'])->assertForbidden();
    }

    public function test_zones_cannot_be_edited_after_writing(): void
    {
        $zone = Zone::factory()->for($this->board)->create();
        $this->board->update(['phase' => 'grouping']);

        $this->actingAs($this->facilitator)->patch(route('zones.update', $zone), ['name' => 'Too late'])->assertForbidden();
    }

    public function test_a_zone_with_cards_cannot_be_deleted(): void
    {
        $zone = Zone::factory()->for($this->board)->create();
        Zone::factory()->for($this->board)->create(['position' => 1]);
        Card::factory()->for($this->board)->for($zone)->create();

        $this->actingAs($this->facilitator)->delete(route('zones.destroy', $zone))->assertSessionHasErrors('zone');

        $this->assertModelExists($zone);
    }

    public function test_an_empty_zone_can_be_deleted(): void
    {
        $zone = Zone::factory()->for($this->board)->create();
        Zone::factory()->for($this->board)->create(['position' => 1]);

        $this->actingAs($this->facilitator)->delete(route('zones.destroy', $zone))->assertSessionHasNoErrors();

        $this->assertModelMissing($zone);
    }

    public function test_the_facilitator_describes_what_belongs_in_a_zone(): void
    {
        $zone = Zone::factory()->for($this->board)->create();

        $this->actingAs($this->facilitator)
            ->patch(route('zones.update', $zone), ['description' => 'Czego nam brakowało?'])
            ->assertSessionHasNoErrors();
        $this->assertSame('Czego nam brakowało?', $zone->fresh()->description);

        $this->actingAs($this->facilitator)->patch(route('zones.update', $zone), ['description' => '']);
        $this->assertSame('', $zone->fresh()->description);
    }
}
