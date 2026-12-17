<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class SemesterFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-1 year', '+1 year');

        return [
            'name' => fake()->unique()->randomElement(['Fall', 'Spring', 'Summer']).' '.fake()->unique()->numberBetween(2025, 2040),
            'starts_on' => $start,
            'ends_on' => (clone $start)->modify('+4 months'),
            'status' => 'upcoming',
        ];
    }
}
