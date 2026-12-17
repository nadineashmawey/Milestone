<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class CsvImportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uploaded_by' => User::factory(),
            'type' => 'students',
            'original_name' => 'students.csv',
            'stored_path' => 'imports/'.fake()->uuid().'.csv',
            'status' => 'previewed',
        ];
    }
}
