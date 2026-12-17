<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_migration_backfills_a_default_group_for_existing_members(): void
    {
        $this->assertDatabaseHas('groups', ['name' => 'ALSC (Default Group)']);
    }

    public function test_any_authenticated_user_can_view_the_groups_index(): void
    {
        $staff = User::factory()->create(['role' => 'user', 'is_active' => true]);
        Group::factory()->create(['name' => 'Acme Corp']);

        $this->actingAs($staff)
            ->get(route('groups.index'))
            ->assertOk()
            ->assertSee('Acme Corp');
    }

    public function test_an_admin_can_add_a_group_with_an_auto_generated_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post(route('groups.store'), [
            'name' => 'Sunrise Manufacturing',
            'contact_person' => 'Jane Cruz',
            'contact_number' => '0917-000-0000',
            'email' => 'jane@sunrise.example',
        ])->assertRedirect();

        $group = Group::where('name', 'Sunrise Manufacturing')->firstOrFail();
        $this->assertNotEmpty($group->code);
        $this->assertTrue($group->is_active);
    }

    public function test_duplicate_group_name_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Group::factory()->create(['name' => 'Duplicate Co']);

        $this->actingAs($admin)
            ->post(route('groups.store'), ['name' => 'Duplicate Co'])
            ->assertSessionHasErrors('name');
    }

    public function test_expiration_date_must_not_be_before_effective_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin)->post(route('groups.store'), [
            'name' => 'Bad Dates Inc',
            'effective_date' => '2026-06-01',
            'expiration_date' => '2026-01-01',
        ])->assertSessionHasErrors('expiration_date');
    }

    public function test_a_non_admin_cannot_add_a_group(): void
    {
        $staff = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $this->actingAs($staff)
            ->post(route('groups.store'), ['name' => 'Should Not Work'])
            ->assertForbidden();

        $this->assertDatabaseMissing('groups', ['name' => 'Should Not Work']);
    }

    public function test_an_admin_can_edit_a_group(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $group = Group::factory()->create(['name' => 'Old Name']);

        $this->actingAs($admin)->put(route('groups.update', $group), [
            'name' => 'New Name',
            'contact_person' => 'Updated Contact',
        ])->assertRedirect(route('groups.show', $group));

        $this->assertSame('New Name', $group->fresh()->name);
        $this->assertSame('Updated Contact', $group->fresh()->contact_person);
    }

    public function test_an_admin_can_deactivate_and_reactivate_a_group(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $group = Group::factory()->create(['is_active' => true]);

        $this->actingAs($admin)->patch(route('groups.update-status', $group))
            ->assertRedirect();
        $this->assertFalse($group->fresh()->is_active);

        $this->actingAs($admin)->patch(route('groups.update-status', $group))
            ->assertRedirect();
        $this->assertTrue($group->fresh()->is_active);
    }

    public function test_a_non_admin_cannot_change_a_groups_status(): void
    {
        $staff = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $group = Group::factory()->create(['is_active' => true]);

        $this->actingAs($staff)
            ->patch(route('groups.update-status', $group))
            ->assertForbidden();

        $this->assertTrue($group->fresh()->is_active);
    }

    public function test_the_group_details_page_shows_member_counts(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $group = Group::factory()->create(['name' => 'Acme Corp']);

        Member::factory()->count(2)->create(['group_id' => $group->id, 'is_active' => true]);
        Member::factory()->count(1)->create(['group_id' => $group->id, 'is_active' => false]);

        $response = $this->actingAs($admin)->get(route('groups.show', $group));

        $response->assertOk();
        $response->assertSee('Acme Corp');
        $response->assertViewHas('group', function ($viewGroup) {
            return $viewGroup->members_count === 3
                && $viewGroup->active_members_count === 2
                && $viewGroup->inactive_members_count === 1;
        });
    }

    public function test_search_filters_groups_by_name(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Group::factory()->create(['name' => 'Findable Traders']);
        Group::factory()->create(['name' => 'Other Company']);

        $this->actingAs($admin)
            ->get(route('groups.index', ['search' => 'Findable']))
            ->assertOk()
            ->assertSee('Findable Traders')
            ->assertDontSee('Other Company');
    }
}
