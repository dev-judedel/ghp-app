<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Division;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DivisionManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    private function recordsStaff(): User
    {
        return User::factory()->create(['role' => User::ROLE_RECORDS_STAFF, 'is_active' => true]);
    }

    // ---- The unified page ----

    public function test_the_unified_page_lists_each_division_with_its_departments(): void
    {
        $operations = Division::factory()->create(['name' => 'Operations']);
        $administration = Division::factory()->create(['name' => 'Administration']);
        Department::factory()->create(['name' => 'Human Resources', 'division_id' => $operations->id]);
        Department::factory()->create(['name' => 'Claims', 'division_id' => $operations->id]);
        Department::factory()->create(['name' => 'Records', 'division_id' => $administration->id]);

        $this->actingAs($this->admin())->get(route('organization.index'))
            ->assertOk()
            ->assertSee('Departments &amp; Divisions', false)
            ->assertSee('Operations')
            ->assertSee('Administration')
            ->assertSee('Human Resources')
            ->assertSee('Claims')
            ->assertSee('Records');
    }

    public function test_legacy_departments_without_a_division_are_still_listed(): void
    {
        Department::factory()->create(['name' => 'Legacy Dept', 'division_id' => null]);

        $this->actingAs($this->admin())->get(route('organization.index'))
            ->assertOk()
            ->assertSee('Unassigned departments')
            ->assertSee('Legacy Dept');
    }

    public function test_the_page_renders_with_nothing_configured(): void
    {
        $this->actingAs($this->admin())->get(route('organization.index'))
            ->assertOk()
            ->assertSee('Add Division');
    }

    public function test_records_staff_can_open_the_page_but_other_roles_cannot(): void
    {
        $this->actingAs($this->recordsStaff())->get(route('organization.index'))->assertOk();

        foreach ([User::ROLE_CLAIMS_STAFF, User::ROLE_FINANCE_STAFF, User::ROLE_VIEWER_MANAGEMENT] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->actingAs($user)->get(route('organization.index'))->assertForbidden();
        }
    }

    public function test_the_old_department_and_division_urls_redirect_to_the_unified_page(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/departments')->assertRedirect(route('organization.index'));
        $this->actingAs($admin)->get('/divisions')->assertRedirect(route('organization.index'));
    }

    public function test_the_sidebar_has_one_combined_link_instead_of_two(): void
    {
        $this->actingAs($this->admin())->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('organization.index'), false)
            ->assertSee('Departments &amp; Divisions', false)
            ->assertDontSee('>Divisions</a>', false)
            ->assertDontSee('>Departments</a>', false);
    }

    public function test_users_who_cannot_manage_the_structure_do_not_see_the_sidebar_link(): void
    {
        $viewer = User::factory()->create(['role' => User::ROLE_VIEWER_MANAGEMENT, 'is_active' => true]);

        $this->actingAs($viewer)->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('organization.index'), false);
    }

    // ---- Create ----

    public function test_an_admin_can_add_a_division(): void
    {
        $this->actingAs($this->admin())->post(route('divisions.store'), [
            'name' => 'Operations',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
            'return_to' => 'organization.index',
        ])->assertRedirect(route('organization.index'))->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('divisions', ['name' => 'Operations', 'member_type' => Member::MEMBER_TYPE_EMPLOYEE]);
    }

    public function test_records_staff_can_add_a_division(): void
    {
        $this->actingAs($this->recordsStaff())->post(route('divisions.store'), [
            'name' => 'Administration',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ])->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('divisions', ['name' => 'Administration']);
    }

    public function test_a_duplicate_division_name_is_rejected_case_insensitively(): void
    {
        Division::factory()->create(['name' => 'Operations', 'member_type' => Member::MEMBER_TYPE_EMPLOYEE]);

        $this->actingAs($this->admin())->post(route('divisions.store'), [
            'name' => '  operations ',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ])->assertSessionHasErrors('name');

        $this->assertSame(1, Division::count());
    }

    public function test_the_same_name_is_allowed_for_a_different_member_type(): void
    {
        Division::factory()->create(['name' => 'Marketing', 'member_type' => Member::MEMBER_TYPE_EMPLOYEE]);

        $this->actingAs($this->admin())->post(route('divisions.store'), [
            'name' => 'Marketing',
            'member_type' => Member::MEMBER_TYPE_AGENT,
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame(2, Division::where('name', 'Marketing')->count());
    }

    public function test_a_division_requires_a_name_and_a_valid_member_type(): void
    {
        $this->actingAs($this->admin())->post(route('divisions.store'), ['name' => '', 'member_type' => 5])
            ->assertSessionHasErrors(['name', 'member_type']);

        $this->actingAs($this->admin())->post(route('divisions.store'), [
            'name' => str_repeat('a', 256),
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ])->assertSessionHasErrors('name');
    }

    // ---- Edit ----

    public function test_an_admin_can_edit_a_division(): void
    {
        $division = Division::factory()->create(['name' => 'Old Name']);

        $this->actingAs($this->admin())->put(route('divisions.update', $division), [
            'name' => 'New Name',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
            'return_to' => 'organization.index',
        ])->assertRedirect(route('organization.index'))->assertSessionDoesntHaveErrors();

        $this->assertSame('New Name', $division->fresh()->name);
    }

    public function test_editing_a_division_can_keep_its_own_name(): void
    {
        $division = Division::factory()->create(['name' => 'Operations']);

        $this->actingAs($this->admin())->put(route('divisions.update', $division), [
            'name' => 'Operations',
            'member_type' => $division->member_type,
        ])->assertSessionDoesntHaveErrors();
    }

    public function test_renaming_a_division_to_another_divisions_name_is_rejected(): void
    {
        Division::factory()->create(['name' => 'Operations']);
        $other = Division::factory()->create(['name' => 'Administration']);

        $this->actingAs($this->admin())->put(route('divisions.update', $other), [
            'name' => 'Operations',
            'member_type' => $other->member_type,
        ])->assertSessionHasErrors('name');

        $this->assertSame('Administration', $other->fresh()->name);
    }

    public function test_renaming_a_division_keeps_its_departments_and_members_attached(): void
    {
        $division = Division::factory()->create(['name' => 'Ops']);
        $department = Department::factory()->create(['division_id' => $division->id]);
        $member = Member::factory()->create(['division_id' => $division->id, 'department_id' => $department->id]);

        $this->actingAs($this->admin())->put(route('divisions.update', $division), [
            'name' => 'Operations',
            'member_type' => $division->member_type,
        ]);

        $this->assertSame($division->id, $department->fresh()->division_id);
        $this->assertSame($division->id, $member->fresh()->division_id);
        $this->assertSame($department->id, $member->fresh()->department_id);
    }

    // ---- Delete ----

    public function test_an_unused_division_can_be_deleted(): void
    {
        $division = Division::factory()->create();

        $this->actingAs($this->admin())
            ->delete(route('divisions.destroy', $division), ['return_to' => 'organization.index'])
            ->assertRedirect(route('organization.index'));

        $this->assertDatabaseMissing('divisions', ['id' => $division->id]);
    }

    public function test_a_division_that_contains_departments_cannot_be_deleted(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $division->id]);

        $this->actingAs($this->admin())
            ->delete(route('divisions.destroy', $division), ['return_to' => 'organization.index'])
            ->assertRedirect(route('organization.index'))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('divisions', ['id' => $division->id]);
        $this->assertSame($division->id, $department->fresh()->division_id);
    }

    public function test_a_division_with_members_cannot_be_deleted(): void
    {
        $division = Division::factory()->create();
        $member = Member::factory()->create(['division_id' => $division->id]);

        $this->actingAs($this->admin())
            ->delete(route('divisions.destroy', $division))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('divisions', ['id' => $division->id]);
        $this->assertSame($division->id, $member->fresh()->division_id);
    }

    public function test_the_blocked_delete_message_is_shown_on_the_page(): void
    {
        $division = Division::factory()->create();
        Department::factory()->create(['division_id' => $division->id]);

        $this->actingAs($this->admin())
            ->followingRedirects()
            ->delete(route('divisions.destroy', $division), ['return_to' => 'organization.index'])
            ->assertOk()
            ->assertSee('This Division cannot be deleted because it is still in use');
    }

    // ---- Authorization ----

    public function test_other_roles_cannot_manage_divisions(): void
    {
        $division = Division::factory()->create(['name' => 'Protected']);

        foreach ([User::ROLE_CLAIMS_STAFF, User::ROLE_FINANCE_STAFF, User::ROLE_VIEWER_MANAGEMENT] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);

            $this->actingAs($user)
                ->post(route('divisions.store'), ['name' => "Blocked {$role}", 'member_type' => 0])
                ->assertForbidden();
            $this->actingAs($user)
                ->put(route('divisions.update', $division), ['name' => 'Renamed', 'member_type' => 0])
                ->assertForbidden();
            $this->actingAs($user)->delete(route('divisions.destroy', $division))->assertForbidden();
        }

        $this->assertSame('Protected', $division->fresh()->name);
        $this->assertSame(1, Division::count());
    }
}
