<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class CourseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'CS '.fake()->unique()->numberBetween(100, 999),
            'name' => fake()->unique()->words(3, true),
            'default_capacity' => 30,
            'project_allowance' => 3,
            'is_active' => true,
        ];
    }
}
