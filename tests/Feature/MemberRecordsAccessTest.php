<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Covers the permission fix from the audit pass on 2026-09-22 (see task.md
 * § Records Staff permissions): "Records Staff" previously
 * could only view reports (it was a straight rename of the old 'viewer'
 * role) despite its name implying it manages member records. Opened up to
 * view/create/edit members; deactivation, bulk actions, import, and
 * benefit-period generation deliberately stay admin-only.
 */
class MemberRecordsAccessTest extends TestCase
{
    use RefreshDatabase;

    private function recordsStaff(): User
    {
        return User::factory()->create(['role' => User::ROLE_RECORDS_STAFF, 'is_active' => true]);
    }

    public function test_records_staff_can_view_the_members_list(): void
    {
        $this->actingAs($this->recordsStaff())->get(route('members.index'))->assertOk();
    }

    public function test_records_staff_can_view_a_member(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->recordsStaff())->get(route('members.show', $member))->assertOk();
    }

    public function test_records_staff_can_create_a_member(): void
    {
        $payload = [
            'email' => 'new.member@example.test',
            'code' => 'REC-001',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
            'last_name' => 'Santos',
            'first_name' => 'Ana',
            'ghp_amount' => 3600,
        ];

        $response = $this->actingAs($this->recordsStaff())->post(route('members.store'), $payload);

        $response->assertRedirect();
        $this->assertDatabaseHas('members', ['email' => 'new.member@example.test']);
    }

    public function test_records_staff_can_edit_a_member(): void
    {
        $member = Member::factory()->create(['first_name' => 'Old']);

        $response = $this->actingAs($this->recordsStaff())->put(route('members.update', $member), [
            'code' => $member->code,
            'member_type' => $member->member_type,
            'last_name' => $member->last_name,
            'first_name' => 'New',
        ]);

        $response->assertRedirect();
        $this->assertSame('New', $member->fresh()->first_name);
    }

    public function test_records_staff_cannot_deactivate_a_member(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $this->actingAs($this->recordsStaff())
            ->patch(route('members.update-status', $member), ['resignation_date' => '2026-09-22'])
            ->assertForbidden();

        $this->assertTrue($member->fresh()->is_active);
    }

    public function test_records_staff_cannot_bulk_act(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->recordsStaff())->post(route('members.bulk-action'), [
            'member_ids' => [$member->id],
            'bulk_action' => 'deactivate',
        ])->assertForbidden();
    }

    public function test_records_staff_cannot_generate_a_benefit_period(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->recordsStaff())
            ->post(route('members.generate-benefit-period', $member))
            ->assertForbidden();
    }

    public function test_records_staff_cannot_import_members(): void
    {
        $this->actingAs($this->recordsStaff())
            ->get(route('members.import.template'))
            ->assertForbidden();
    }

    // ---- Cross-role: other staff still can't touch member records ----

    public function test_claims_staff_still_cannot_create_a_member(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($staff)->post(route('members.store'), [
            'email' => 'x@example.test', 'code' => 'X-1', 'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
            'last_name' => 'X', 'first_name' => 'Y', 'ghp_amount' => 3600,
        ])->assertForbidden();
    }
}
