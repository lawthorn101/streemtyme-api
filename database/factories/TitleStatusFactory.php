<?php

namespace Database\Factories;

use App\Models\Profile;
use App\Models\Title;
use Illuminate\Database\Eloquent\Factories\Factory;

class TitleStatusFactory extends Factory
{
    public function definition(): array
    {
        return [
            'profile_id' => Profile::factory(),
            'title_id' => Title::factory(),
            'status' => fake()->randomElement(['plan_to_watch', 'watching', 'completed', 'dropped']),
            'is_favorite' => false,
        ];
    }
}
