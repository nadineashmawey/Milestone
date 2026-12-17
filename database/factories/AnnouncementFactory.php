<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class AnnouncementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'title' => fake()->sentence(5),
            'message' => fake()->paragraph(),
            'audiences' => ['Students'],
            'channels' => ['In-app'],
            'status' => 'draft',
        ];
    }
}
