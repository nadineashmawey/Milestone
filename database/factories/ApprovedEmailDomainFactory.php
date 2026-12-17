<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class ApprovedEmailDomainFactory extends Factory
{
    public function definition(): array
    {
        return ['domain' => fake()->unique()->domainName(), 'is_active' => true];
    }
}
