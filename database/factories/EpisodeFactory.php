<?php

namespace Database\Factories;

use App\Models\Title;
use Illuminate\Database\Eloquent\Factories\Factory;

class EpisodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title_id' => Title::factory()->tv(),
            'tmdb_episode_id' => fake()->unique()->numberBetween(1, 999999),
            'season_number' => 1,
            'episode_number' => fake()->unique()->numberBetween(1, 1000),
            'name' => fake()->sentence(3),
            'overview' => fake()->paragraph(),
            'air_date' => fake()->date(),
            'still_path' => '/'.fake()->lexify('??????????').'.jpg',
            'runtime' => fake()->numberBetween(20, 70),
        ];
    }
}
