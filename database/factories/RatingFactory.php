<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\Title;
use Illuminate\Database\Eloquent\Factories\Factory;

class RatingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'profile_id' => Profile::factory(),
            'title_id' => Title::factory(),
            'rating' => fake()->numberBetween(1, 10),
        ];
    }
}
