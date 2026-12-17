<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_access_users_and_activity(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($user)->get(route('users.index'))->assertOk();
        $this->actingAs($user)->get(route('activity.index'))->assertOk();
    }

    public function test_claims_staff_can_view_members_but_not_users_or_activity(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($user)->get(route('members.index'))->assertOk();
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->get(route('activity.index'))->assertForbidden();
    }

    public function test_finance_staff_can_view_members_and_reports_but_not_users(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_FINANCE_STAFF, 'is_active' => true]);

        $this->actingAs($user)->get(route('members.index'))->assertOk();
        $this->actingAs($user)->get(route('reports.index'))->assertOk();
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    }

    /**
     * Records Staff can view members and reports — detailed coverage of what
     * it can/can't do lives in MemberRecordsAccessTest.php. This just keeps
     * the "can it reach Users" cross-check that belongs in this file.
     */
    public function test_records_staff_can_view_reports_and_members_but_not_users(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_RECORDS_STAFF, 'is_active' => true]);

        $this->actingAs($user)->get(route('reports.index'))->assertOk();
        $this->actingAs($user)->get(route('members.index'))->assertOk();
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    }

    public function test_viewer_management_can_view_reports_but_not_member_records(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_VIEWER_MANAGEMENT, 'is_active' => true]);

        $this->actingAs($user)->get(route('reports.index'))->assertOk();
        $this->actingAs($user)->get(route('members.index'))->assertForbidden();
        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
    }

    public function test_an_administrator_cannot_deactivate_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($admin)->patch(route('users.update-status', $admin));

        $this->assertTrue($admin->fresh()->is_active);
    }
}