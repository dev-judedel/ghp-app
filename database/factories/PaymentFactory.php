<?php

namespace Database\Factories;

use App\Models\Payment;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Payment> */
class PaymentFactory extends Factory
{
    protected $model = Payment::class;

    public function definition(): array
    {
        return [
            'reimbursement_id' => Reimbursement::factory(),
            'amount' => 500,
            'payment_date' => now()->toDateString(),
            'payment_method' => 'check',
            'payment_reference' => 'CHK-'.$this->faker->unique()->numerify('#####'),
            'check_number' => 'CHK-'.$this->faker->unique()->numerify('#####'),
            'processed_by' => User::factory(),
        ];
    }
}
