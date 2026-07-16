<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'family_tree_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'legacy_family_tree_id' => (string) fake()->unique()->numberBetween(100000, 999999),
            'parent_id' => null,
            'parent_marriage_id' => null,
            'child_order' => null,
            'level' => 1,
            'is_family_member' => true,
            'full_name' => fake()->name(),
            'address' => fake()->optional()->address(),
            'birth_year' => (string) fake()->numberBetween(1900, 2022),
            'avatar' => null,
            'source_page' => null,
            'source_notes' => null,
            'source' => 'factory',
            'verification_status' => 'unverified',
        ];
    }
}
