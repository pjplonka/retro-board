<?php

namespace Tests\Feature;

use App\Models\Board;
use App\Models\Card;
use App\Models\Cluster;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class ActionItemIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_action_items_of_active_boards_are_listed_grouped_by_board_newest_first(): void
    {
        $archived = Board::factory()->create(['name' => 'Retro sprint 4', 'created_at' => now()->subWeeks(3), 'archived_at' => now()]);
        $older = Board::factory()->create(['name' => 'Retro sprint 5', 'created_at' => now()->subWeeks(2)]);
        $newer = Board::factory()->create(['name' => 'Retro sprint 6', 'created_at' => now()->subWeek()]);
        Board::factory()->create(['name' => 'Bez akcji']);

        $zone = Zone::factory()->for($newer)->create();
        $cluster = Cluster::factory()->for($newer)->create(['zone_id' => $zone->id, 'title' => 'Problemy z CI']);
        $card = Card::factory()->for($newer)->for($zone)->create(['text' => 'Za dużo spotkań']);

        $archived->actionItems()->create(['text' => 'Stara akcja', 'owner' => 'Ola']);
        $older->actionItems()->create(['text' => 'Spisać onboarding', 'owner' => 'Ola']);
        $newer->actionItems()->create(['text' => 'Cache w CI', 'owner' => 'Ania', 'cluster_id' => $cluster->id]);
        $newer->actionItems()->create(['text' => 'Skrócić daily', 'owner' => '', 'card_id' => $card->id]);

        $this->actingAs(Participant::factory()->create())
            ->get(route('action-items.index'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('ActionItems/Index')
                ->has('boards', 2)
                ->where('boards.0.name', 'Retro sprint 6')
                ->where('boards.0.action_items.0.text', 'Cache w CI')
                ->where('boards.0.action_items.0.topic', 'Problemy z CI')
                ->where('boards.0.action_items.1.topic', 'Za dużo spotkań')
                ->where('boards.1.name', 'Retro sprint 5'));
    }
}
