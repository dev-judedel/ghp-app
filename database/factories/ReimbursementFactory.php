<?php

namespace Database\Factories;

use App\Models\Member;
use App\Models\Reimbursement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reimbursement>
 */
class ReimbursementFactory extends Factory
{
    protected $model = Reimbursement::class;

    public function definition(): array
    {
        return [
            'member_id' => Member::factory(),
            'or_no' => 'OR-'.$this->faker->unique()->numerify('#####'),
            'or_date' => now()->toDateString(),
            'or_amount' => 500,
            'hospital_name' => $this->faker->company(),
            'description' => $this->faker->sentence(),
            'status' => Reimbursement::STATUS_DRAFT,
            'is_voided' => false,
        ];
    }

    /** A reimbursement imported from the legacy system (no workflow steps left). */
    public function legacy(): static
    {
        return $this->state(fn () => [
            'status' => Reimbursement::STATUS_LEGACY,
            'status_remarks' => Reimbursement::LEGACY_STATUS_REMARK,
        ]);
    }
}
