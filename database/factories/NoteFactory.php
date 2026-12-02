<?php

namespace Database\Factories;

use App\Models\Profile;
use Illuminate\Database\Eloquent\Factories\Factory;

class NoteFactory extends Factory
{
    public function definition(): array
    {
        return [
            'profile_id' => Profile::factory(),
            'title_id' => null,
            'episode_id' => null,
            'body' => fake()->paragraph(),
        ];
    }
}
