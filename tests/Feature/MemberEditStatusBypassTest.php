<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regression coverage for the Edit Member deactivation bypass found during
 * the 2026-09-25 audit (see task.md): UpdateMemberRequest used to accept an
 * 'is_active' field, and MemberController::update() wrote it straight to
 * the member — meaning Records Staff (not just Administrator) could
 * activate/deactivate a member through the normal "edit info" endpoint,
 * with no resignation_date and no admin-only gate, bypassing the dedicated
 * updateStatus() workflow entirely.
 *
 * Fix: 'is_active' was removed from UpdateMemberRequest::rules() entirely.
 * Since FormRequest::validated() only ever returns keys present in
 * rules(), this can't be worked around by a manually crafted request —
 * there's no "hidden field" to find, the key is structurally absent from
 * what update() ever writes. This test file proves that at the HTTP layer,
 * not just by re-reading the source.
 */
class MemberEditStatusBypassTest extends TestCase
{
    use RefreshDatabase;

    private function recordsStaff(): User
    {
        return User::factory()->create(['role' => User::ROLE_RECORDS_STAFF, 'is_active' => true]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    private function editPayload(Member $member, array $overrides = []): array
    {
        return array_merge([
            'code' => $member->code,
            'member_type' => $member->member_type,
            'last_name' => $member->last_name,
            'first_name' => $member->first_name,
            'address' => 'New Address, Quezon City',
        ], $overrides);
    }

    // ---- Records Staff: normal editing still works ----

    public function test_records_staff_can_still_edit_normal_member_information(): void
    {
        $member = Member::factory()->create(['address' => 'Old Address']);

        $this->actingAs($this->recordsStaff())
            ->put(route('members.update', $member), $this->editPayload($member, ['address' => 'New Address, Quezon City']))
            ->assertRedirect();

        $this->assertSame('New Address, Quezon City', $member->fresh()->address);
    }

    // ---- Records Staff: cannot deactivate via the edit endpoint ----

    public function test_records_staff_sending_is_active_false_on_edit_does_not_deactivate_the_member(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $this->actingAs($this->recordsStaff())
            ->put(route('members.update', $member), $this->editPayload($member, ['is_active' => false]))
            ->assertRedirect(); // request still succeeds — is_active is just silently not part of it

        $this->assertTrue($member->fresh()->is_active, 'Records Staff must not be able to deactivate a member through the edit endpoint.');
    }

    // ---- Records Staff: cannot "activate" via the edit endpoint either ----

    public function test_records_staff_sending_is_active_true_on_edit_does_not_change_an_inactive_member(): void
    {
        $member = Member::factory()->create(['is_active' => false, 'resignation_date' => '2026-01-15']);

        $this->actingAs($this->recordsStaff())
            ->put(route('members.update', $member), $this->editPayload($member, ['is_active' => true]))
            ->assertRedirect();

        $member->refresh();
        $this->assertFalse($member->is_active, 'Records Staff must not be able to activate a member through the edit endpoint.');
        $this->assertSame('2026-01-15', $member->resignation_date->toDateString(), 'resignation_date must be untouched by the edit endpoint.');
    }

    // ---- A manually crafted HTTP request cannot bypass this, for ANY role, including Administrator ----

    public function test_a_manually_crafted_request_cannot_deactivate_a_member_via_the_edit_endpoint_even_as_admin(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        // Administrator is allowed to deactivate members in general — but
        // not through this endpoint. Status changes must go through
        // updateStatus(), which requires a resignation_date. This proves
        // the edit endpoint itself has no path to is_active regardless of
        // who is calling it.
        $this->actingAs($this->admin())
            ->put(route('members.update', $member), $this->editPayload($member, ['is_active' => false]))
            ->assertRedirect();

        $this->assertTrue($member->fresh()->is_active, 'The edit endpoint must ignore is_active even for an Administrator.');
    }

    public function test_a_manually_crafted_request_cannot_activate_a_member_via_the_edit_endpoint_even_as_admin(): void
    {
        $member = Member::factory()->create(['is_active' => false, 'resignation_date' => '2026-01-15']);

        $this->actingAs($this->admin())
            ->put(route('members.update', $member), $this->editPayload($member, ['is_active' => true]))
            ->assertRedirect();

        $this->assertFalse($member->fresh()->is_active, 'The edit endpoint must ignore is_active even for an Administrator.');
    }

    // ---- The dedicated status endpoint still works, for Administrator only ----

    public function test_administrator_can_still_deactivate_via_the_dedicated_status_endpoint(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $this->actingAs($this->admin())
            ->patch(route('members.update-status', $member), ['resignation_date' => '2026-09-25'])
            ->assertRedirect();

        $member->refresh();
        $this->assertFalse($member->is_active);
        $this->assertSame('2026-09-25', $member->resignation_date->toDateString());
    }

    public function test_records_staff_still_cannot_use_the_dedicated_status_endpoint_either(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $this->actingAs($this->recordsStaff())
            ->patch(route('members.update-status', $member), ['resignation_date' => '2026-09-25'])
            ->assertForbidden();

        $this->assertTrue($member->fresh()->is_active);
    }

    // ---- Deactivation via the dedicated endpoint still requires a resignation_date ----

    public function test_the_dedicated_status_endpoint_still_requires_a_resignation_date_to_deactivate(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $this->actingAs($this->admin())
            ->patch(route('members.update-status', $member), [])
            ->assertSessionHasErrors('resignation_date');

        $this->assertTrue($member->fresh()->is_active);
    }
}
