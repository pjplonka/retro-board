<?php

namespace Database\Factories;

use App\Models\ActionItem;
use App\Models\Board;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActionItem>
 */
class ActionItemFactory extends Factory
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
            'text' => fake()->sentence(),
            'owner' => fake()->firstName(),
        ];
    }
}
