<?php

namespace Database\Factories;

use App\Models\BenefitPeriod;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BenefitPeriod>
 */
class BenefitPeriodFactory extends Factory
{
    protected $model = BenefitPeriod::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'from_date' => '2025-04-01',
            'to_date' => '2026-03-31',
            'ghp_amount' => 3600,
            'ghp_available' => 3600,
            'ghp_used' => 0,
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ];
    }
}
