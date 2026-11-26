<?php

namespace Database\Factories;

use App\Models\Board;
use App\Models\Cluster;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cluster>
 */
class ClusterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'board_id' => Board::factory(),
            'zone_id' => fn (array $attributes) => Zone::factory()->create(['board_id' => $attributes['board_id']])->id,
            'title' => fake()->words(3, true),
            'x' => 20,
            'y' => 20,
        ];
    }
}
