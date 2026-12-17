<?php

namespace Database\Factories;

use App\Models\Group;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
class GroupFactory extends Factory
{
    protected $model = Group::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper('GRP-'.$this->faker->unique()->numberBetween(100000, 999999)),
            'name' => $this->faker->unique()->company(),
            'contact_person' => $this->faker->name(),
            'contact_number' => $this->faker->phoneNumber(),
            'email' => $this->faker->unique()->companyEmail(),
            'address' => $this->faker->address(),
            'effective_date' => $this->faker->dateTimeBetween('-2 years', 'now'),
            'expiration_date' => $this->faker->dateTimeBetween('now', '+2 years'),
            'is_active' => true,
            'remarks' => null,
        ];
    }
}
