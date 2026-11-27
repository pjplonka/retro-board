<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClusterTest extends TestCase
{
    use RefreshDatabase;

    private Board $board;

    private Zone $wentWell;

    private Zone $toImprove;

    private Participant $participant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->board = Board::factory()->create(['phase' => 'grouping']);
        $this->wentWell = Zone::factory()->for($this->board)->create(['position' => 0]);
        $this->toImprove = Zone::factory()->for($this->board)->create(['position' => 1]);
        $this->participant = Participant::factory()->create();
    }

    private function card(Zone $zone, array $attributes = []): Card
    {
        return Card::factory()->for($this->board)->for($zone)->create($attributes);
    }

    public function test_dropping_a_card_on_another_creates_a_cluster_in_the_target_cards_zone(): void
    {
        $dragged = $this->card($this->toImprove);
        $target = $this->card($this->wentWell, ['x' => 40, 'y' => 300]);

        $this->actingAs($this->participant)
            ->post(route('clusters.store', $this->board), ['card_id' => $dragged->id, 'target_card_id' => $target->id])
            ->assertSessionHasNoErrors();

        $cluster = Cluster::sole();
        $this->assertSame([$this->wentWell->id, 40, 300], [$cluster->zone_id, $cluster->x, $cluster->y]);
        $this->assertSame($cluster->id, $target->fresh()->cluster_id);
        $this->assertSame($cluster->id, $dragged->fresh()->cluster_id);
        $this->assertSame($this->wentWell->id, $dragged->fresh()->zone_id);
    }

    public function test_dropping_a_card_on_a_clustered_card_adds_it_to_that_cluster(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id]);
        $clustered = $this->card($this->wentWell, ['cluster_id' => $cluster->id]);
        $dragged = $this->card($this->toImprove);

        $this->actingAs($this->participant)
            ->post(route('clusters.store', $this->board), ['card_id' => $dragged->id, 'target_card_id' => $clustered->id]);

        $this->assertSame(1, Cluster::count());
        $this->assertSame($cluster->id, $dragged->fresh()->cluster_id);
    }

    public function test_a_card_joins_a_cluster_in_another_zone_and_moves_to_that_zone(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id]);
        $card = $this->card($this->toImprove);

        $this->actingAs($this->participant)
            ->putJson(route('cards.move', $card), ['cluster_id' => $cluster->id])
            ->assertOk();

        $this->assertSame([$cluster->id, $this->wentWell->id], [$card->fresh()->cluster_id, $card->fresh()->zone_id]);
    }

    public function test_taking_the_second_to_last_card_out_dissolves_the_cluster(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id, 'x' => 50, 'y' => 60]);
        $leaving = $this->card($this->wentWell, ['cluster_id' => $cluster->id]);
        $staying = $this->card($this->wentWell, ['cluster_id' => $cluster->id]);

        $this->actingAs($this->participant)
            ->putJson(route('cards.move', $leaving), ['zone_id' => $this->toImprove->id, 'x' => 10, 'y' => 10])
            ->assertOk();

        $this->assertModelMissing($cluster);
        $staying->refresh();
        $this->assertNull($staying->cluster_id);
        $this->assertSame([$this->wentWell->id, 50, 60], [$staying->zone_id, $staying->x, $staying->y]);
    }

    public function test_deleting_a_card_can_dissolve_its_cluster(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id]);
        $deleted = $this->card($this->wentWell, ['cluster_id' => $cluster->id, 'author_id' => $this->participant->id]);
        $this->card($this->wentWell, ['cluster_id' => $cluster->id]);

        $this->actingAs($this->participant)->deleteJson(route('cards.destroy', $deleted))->assertNoContent();

        $this->assertModelMissing($cluster);
    }

    public function test_moving_a_cluster_to_another_zone_moves_its_cards(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id]);
        $card = $this->card($this->wentWell, ['cluster_id' => $cluster->id]);

        $this->actingAs($this->participant)
            ->patch(route('clusters.update', $cluster), ['zone_id' => $this->toImprove->id, 'x' => 20, 'y' => 30])
            ->assertSessionHasNoErrors();

        $this->assertSame($this->toImprove->id, $cluster->fresh()->zone_id);
        $this->assertSame($this->toImprove->id, $card->fresh()->zone_id);
    }

    public function test_anyone_can_title_a_cluster(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id]);

        $this->actingAs($this->participant)->patch(route('clusters.update', $cluster), ['title' => 'Problemy z CI']);

        $this->assertSame('Problemy z CI', $cluster->fresh()->title);
    }

    public function test_breaking_up_a_cluster_frees_its_cards(): void
    {
        $cluster = Cluster::factory()->for($this->board)->create(['zone_id' => $this->wentWell->id]);
        $cards = collect([$this->card($this->wentWell, ['cluster_id' => $cluster->id]), $this->card($this->wentWell, ['cluster_id' => $cluster->id])]);

        $this->actingAs($this->participant)->delete(route('clusters.destroy', $cluster))->assertSessionHasNoErrors();

        $this->assertModelMissing($cluster);
        $cards->each(fn (Card $card) => $this->assertNull($card->fresh()->cluster_id));
    }

    public function test_clusters_can_only_be_formed_while_grouping(): void
    {
        $this->board->update(['phase' => 'writing']);
        $first = $this->card($this->wentWell);
        $second = $this->card($this->wentWell);

        $this->actingAs($this->participant)
            ->post(route('clusters.store', $this->board), ['card_id' => $first->id, 'target_card_id' => $second->id])
            ->assertSessionHasErrors('cluster');

        $this->assertSame(0, Cluster::count());
    }

    public function test_a_growing_cluster_pushes_covered_cards_below_it(): void
    {
        $target = $this->card($this->wentWell, ['x' => 16, 'y' => 16]);
        $dragged = $this->card($this->wentWell, ['x' => 250, 'y' => 16]);
        $covered = $this->card($this->wentWell, ['x' => 16, 'y' => 152]);
        $elsewhere = $this->card($this->wentWell, ['x' => 250, 'y' => 400]);

        $this->actingAs($this->participant)
            ->post(route('clusters.store', $this->board), ['card_id' => $dragged->id, 'target_card_id' => $target->id]);

        $clusterBottom = 16 + Cluster::sole()->height();
        $this->assertGreaterThan($clusterBottom, $covered->fresh()->y);
        $this->assertSame(400, $elsewhere->fresh()->y);
    }
}
