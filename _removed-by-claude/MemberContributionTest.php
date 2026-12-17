<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberContributionTest extends TestCase
{
    use RefreshDatabase;

    public function test_finance_staff_can_record_a_member_contribution(): void
    {
        $finance = User::factory()->create(['role' => User::ROLE_FINANCE_STAFF, 'is_active' => true]);
        $member = Member::factory()->create();

        $response = $this->actingAs($finance)
            ->post(route('members.contributions.store', $member), [
                'amount' => 150,
                'contribution_tier' => 75,
                'contribution_date' => now()->toDateString(),
                'reference_no' => 'CON-1001',
                'remarks' => 'Monthly contribution',
            ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('member_contributions', [
            'member_id' => $member->id,
            'amount' => '150.00',
            'contribution_tier' => 75,
            'reference_no' => 'CON-1001',
        ]);
    }

    public function test_claims_staff_cannot_record_a_member_contribution(): void
    {
        $claims = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);
        $member = Member::factory()->create();

        $response = $this->actingAs($claims)
            ->post(route('members.contributions.store', $member), [
                'amount' => 150,
                'contribution_tier' => 75,
                'contribution_date' => now()->toDateString(),
                'reference_no' => 'CON-1002',
            ]);

        $response->assertStatus(403);
    }
}
