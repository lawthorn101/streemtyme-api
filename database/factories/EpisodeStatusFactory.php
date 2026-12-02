<?php

namespace Database\Factories;

use App\Models\Episode;
use App\Models\Profile;
use Illuminate\Database\Eloquent\Factories\Factory;

class EpisodeStatusFactory extends Factory
{
    public function definition(): array
    {
        return [
            'profile_id' => Profile::factory(),
            'episode_id' => Episode::factory(),
        ];
    }
}
