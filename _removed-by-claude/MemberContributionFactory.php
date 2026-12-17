<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\MemberContribution;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MemberContribution> */
class MemberContributionFactory extends Factory
{
    protected $model = MemberContribution::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'amount' => 500,
            'contribution_tier' => 75,
            'contribution_date' => now()->toDateString(),
            'reference_no' => 'CON-'.$this->faker->unique()->numerify('#####'),
            'recorded_by' => User::factory(),
            'remarks' => $this->faker->sentence(),
        ];
    }
}
