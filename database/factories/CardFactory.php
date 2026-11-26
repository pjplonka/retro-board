<?php

namespace Database\Factories;

use App\Models\Board;
use App\Models\Card;
use App\Models\Participant;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Card>
 */
class CardFactory extends Factory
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
            'author_id' => Participant::factory(),
            'text' => fake()->sentence(),
            'x' => fake()->numberBetween(10, 200),
            'y' => fake()->numberBetween(10, 400),
        ];
    }
}
