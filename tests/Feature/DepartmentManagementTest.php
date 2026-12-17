<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Division;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DepartmentManagementTest extends TestCase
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

    // ---- Create ----

    public function test_an_admin_can_add_a_department_under_a_division(): void
    {
        $division = Division::factory()->create(['name' => 'Operations']);

        $this->actingAs($this->admin())->post(route('departments.store'), [
            'name' => 'Finance',
            'division_id' => $division->id,
        ])->assertRedirect(route('members.index'));

        $this->assertSame($division->id, Department::where('name', 'Finance')->firstOrFail()->division_id);
    }

    public function test_adding_from_the_unified_page_returns_to_it(): void
    {
        $division = Division::factory()->create();

        $this->actingAs($this->admin())->post(route('departments.store'), [
            'name' => 'Claims',
            'division_id' => $division->id,
            'return_to' => 'organization.index',
        ])->assertRedirect(route('organization.index'));
    }

    public function test_a_department_requires_a_division(): void
    {
        $this->actingAs($this->admin())
            ->post(route('departments.store'), ['name' => 'No Division'])
            ->assertSessionHasErrors('division_id');

        $this->assertDatabaseMissing('departments', ['name' => 'No Division']);
    }

    public function test_a_department_cannot_point_at_a_division_that_does_not_exist(): void
    {
        $this->actingAs($this->admin())
            ->post(route('departments.store'), ['name' => 'Ghost', 'division_id' => 9999])
            ->assertSessionHasErrors('division_id');

        $this->assertDatabaseMissing('departments', ['name' => 'Ghost']);
    }

    public function test_a_typed_division_name_no_longer_creates_a_division(): void
    {
        $this->actingAs($this->admin())->post(route('departments.store'), [
            'name' => 'Logistics',
            'division' => 'Brand New Division',
        ])->assertSessionHasErrors('division_id');

        $this->assertSame(0, Division::count());
        $this->assertDatabaseMissing('departments', ['name' => 'Logistics']);
    }

    public function test_duplicate_department_name_is_rejected(): void
    {
        $division = Division::factory()->create();
        Department::factory()->create(['name' => 'Engineering']);

        $this->actingAs($this->admin())
            ->post(route('departments.store'), ['name' => 'Engineering', 'division_id' => $division->id])
            ->assertSessionHasErrors('name');
    }

    // ---- Authorization ----

    public function test_records_staff_can_add_a_department(): void
    {
        $division = Division::factory()->create();

        $this->actingAs($this->recordsStaff())
            ->post(route('departments.store'), ['name' => 'Records Department', 'division_id' => $division->id])
            ->assertRedirect(route('members.index'));

        $this->assertDatabaseHas('departments', ['name' => 'Records Department']);
    }

    public function test_other_roles_cannot_manage_departments(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $division->id]);

        foreach ([User::ROLE_CLAIMS_STAFF, User::ROLE_FINANCE_STAFF, User::ROLE_VIEWER_MANAGEMENT] as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);

            $this->actingAs($user)
                ->post(route('departments.store'), ['name' => "Blocked {$role}", 'division_id' => $division->id])
                ->assertForbidden();
            $this->actingAs($user)
                ->put(route('departments.update', $department), ['name' => 'Renamed', 'division_id' => $division->id])
                ->assertForbidden();
            $this->actingAs($user)->delete(route('departments.destroy', $department))->assertForbidden();
        }

        $this->assertSame($department->name, $department->fresh()->name);
        $this->assertDatabaseMissing('departments', ['name' => 'Blocked claims_staff']);
    }

    // ---- Edit / move ----

    public function test_an_admin_can_rename_a_department_and_move_it_to_another_division(): void
    {
        $department = Department::factory()->forDivision()->create(['name' => 'Old Name']);
        $target = Division::factory()->create(['name' => 'New Division']);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => 'New Name',
            'division_id' => $target->id,
            'return_to' => 'organization.index',
        ])->assertRedirect(route('organization.index'));

        $department->refresh();
        $this->assertSame('New Name', $department->name);
        $this->assertSame($target->id, $department->division_id);
    }

    public function test_editing_a_department_can_keep_its_own_name(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['name' => 'Finance', 'division_id' => $division->id]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => 'Finance',
            'division_id' => $division->id,
        ])->assertSessionDoesntHaveErrors();
    }

    public function test_a_department_with_a_division_cannot_have_it_cleared(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $division->id]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => $department->name,
            'division_id' => '',
        ])->assertSessionHasErrors('division_id');

        $this->assertSame($division->id, $department->fresh()->division_id);
    }

    public function test_a_legacy_department_without_a_division_can_still_be_renamed(): void
    {
        $department = Department::factory()->create(['name' => 'Legacy', 'division_id' => null]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => 'Legacy Renamed',
            'division_id' => '',
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame('Legacy Renamed', $department->fresh()->name);
        $this->assertNull($department->fresh()->division_id);
    }

    public function test_moving_a_department_is_blocked_while_its_members_sit_in_another_division(): void
    {
        $from = Division::factory()->create();
        $to = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $from->id]);
        $member = Member::factory()->create(['department_id' => $department->id, 'division_id' => $from->id]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => $department->name,
            'division_id' => $to->id,
        ])->assertSessionHasErrors('division_id');

        $this->assertSame($from->id, $department->fresh()->division_id);
        $this->assertSame($from->id, $member->fresh()->division_id);
        $this->assertSame($department->id, $member->fresh()->department_id);
    }

    public function test_moving_a_department_can_explicitly_bring_its_members_along(): void
    {
        $from = Division::factory()->create();
        $to = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $from->id]);
        $member = Member::factory()->create(['department_id' => $department->id, 'division_id' => $from->id]);
        $bystander = Member::factory()->create(['division_id' => $from->id]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => $department->name,
            'division_id' => $to->id,
            'move_members' => '1',
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame($to->id, $department->fresh()->division_id);
        $this->assertSame($to->id, $member->fresh()->division_id);
        $this->assertSame($department->id, $member->fresh()->department_id);
        $this->assertSame($from->id, $bystander->fresh()->division_id); // not in this department: untouched
    }

    public function test_assigning_a_legacy_department_is_allowed_when_members_already_share_that_division(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => null]);
        Member::factory()->create(['department_id' => $department->id, 'division_id' => $division->id]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => $department->name,
            'division_id' => $division->id,
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame($division->id, $department->fresh()->division_id);
    }

    public function test_renaming_a_department_leaves_its_members_alone(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $division->id]);
        $member = Member::factory()->create(['department_id' => $department->id, 'division_id' => $division->id]);

        $this->actingAs($this->admin())->put(route('departments.update', $department), [
            'name' => 'Renamed Dept',
            'division_id' => $division->id,
        ])->assertSessionDoesntHaveErrors();

        $this->assertSame($department->id, $member->fresh()->department_id);
        $this->assertSame($division->id, $member->fresh()->division_id);
    }

    // ---- Delete ----

    public function test_an_unused_department_can_be_deleted(): void
    {
        $department = Department::factory()->forDivision()->create();

        $this->actingAs($this->admin())
            ->delete(route('departments.destroy', $department), ['return_to' => 'organization.index'])
            ->assertRedirect(route('organization.index'));

        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
    }

    public function test_a_department_assigned_to_members_cannot_be_deleted(): void
    {
        $department = Department::factory()->forDivision()->create();
        $member = Member::factory()->create(['department_id' => $department->id]);

        $this->actingAs($this->admin())
            ->delete(route('departments.destroy', $department), ['return_to' => 'organization.index'])
            ->assertRedirect(route('organization.index'))
            ->assertSessionHasErrors(['delete' => 'This Department cannot be deleted because it is currently assigned to existing members.']);

        $this->assertDatabaseHas('departments', ['id' => $department->id]);
        $this->assertSame($department->id, $member->fresh()->department_id);
    }

    public function test_a_department_held_only_by_a_soft_deleted_member_still_cannot_be_deleted(): void
    {
        $department = Department::factory()->forDivision()->create();
        $member = Member::factory()->create(['department_id' => $department->id]);
        $member->delete();

        $this->actingAs($this->admin())
            ->delete(route('departments.destroy', $department))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('departments', ['id' => $department->id]);
    }

    // ---- Member integration ----

    public function test_a_newly_added_department_appears_in_the_add_member_dropdown(): void
    {
        Department::factory()->create(['name' => 'Brand New Department']);

        $this->actingAs($this->admin())
            ->get(route('members.index'))
            ->assertOk()
            ->assertSee('Brand New Department');
    }

    public function test_a_member_can_be_created_with_a_matching_division_and_department(): void
    {
        $division = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $division->id]);

        $this->actingAs($this->admin())->post(route('members.store'), [
            'email' => 'org.member@example.test',
            'member_type' => '0',
            'last_name' => 'Reyes',
            'first_name' => 'Maria',
            'ghp_amount' => 3600,
            'division_id' => $division->id,
            'department_id' => $department->id,
        ])->assertSessionDoesntHaveErrors();

        $member = Member::where('email', 'org.member@example.test')->firstOrFail();
        $this->assertSame($division->id, $member->division_id);
        $this->assertSame($department->id, $member->department_id);
    }

    public function test_a_member_cannot_be_given_a_department_from_a_different_division(): void
    {
        $division = Division::factory()->create();
        $other = Division::factory()->create();
        $department = Department::factory()->create(['division_id' => $other->id]);

        $this->actingAs($this->admin())->post(route('members.store'), [
            'email' => 'mismatch@example.test',
            'member_type' => '0',
            'last_name' => 'Reyes',
            'first_name' => 'Maria',
            'ghp_amount' => 3600,
            'division_id' => $division->id,
            'department_id' => $department->id,
        ])->assertSessionHasErrors('department_id');

        $this->assertDatabaseMissing('members', ['email' => 'mismatch@example.test']);
    }

    public function test_a_newly_added_department_and_its_division_appear_together_on_the_organization_page_not_the_users_page(): void
    {
        $division = Division::factory()->create(['name' => 'Marketing Division']);
        Department::factory()->create(['name' => 'Brand Team', 'division_id' => $division->id]);

        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('organization.index'))
            ->assertOk()
            ->assertSee('Brand Team')
            ->assertSee('Marketing Division');

        // The Users page is only for staff accounts; it no longer repeats the organization list.
        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertDontSee('Brand Team')
            ->assertDontSee('Manage organization');
    }
}
