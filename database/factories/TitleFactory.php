<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class TitleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'tmdb_id' => fake()->unique()->numberBetween(1, 999999),
            'type' => fake()->randomElement(['movie', 'tv']),
            'name' => fake()->sentence(3),
            'overview' => fake()->paragraph(),
            'poster_path' => '/'.fake()->lexify('??????????').'.jpg',
            'backdrop_path' => '/'.fake()->lexify('??????????').'.jpg',
            'release_date' => fake()->date(),
            'genres' => [fake()->word(), fake()->word()],
            'status' => 'Released',
            'number_of_seasons' => null,
            'number_of_episodes' => null,
            'runtime' => fake()->numberBetween(20, 180),
            'avg_rating' => null,
            'rating_count' => 0,
            'tmdb_last_fetched_at' => now(),
        ];
    }

    public function tv(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'tv',
            'number_of_seasons' => fake()->numberBetween(1, 10),
            'number_of_episodes' => fake()->numberBetween(8, 100),
        ]);
    }

    public function movie(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'movie',
            'number_of_seasons' => null,
            'number_of_episodes' => null,
        ]);
    }
}
