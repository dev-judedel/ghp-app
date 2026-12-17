<?php

namespace Tests\Feature;

use App\Models\Division;
use App\Models\Member;
use App\Models\User;
use App\Services\BenefitAccrualService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Gaps left by DivisionManagementTest: audit logging and the two delete
 * guards that test does not exercise (soft-deleted members, period history).
 */
class DivisionAuditAndGuardsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    public function test_creating_a_division_is_written_to_the_activity_log(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('divisions.store'), [
            'name' => 'Audit Division',
            'member_type' => Member::MEMBER_TYPE_EMPLOYEE,
        ])->assertSessionDoesntHaveErrors();

        $division = Division::where('name', 'Audit Division')->firstOrFail();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'division',
            'event' => 'created',
            'subject_type' => Division::class,
            'subject_id' => $division->id,
            'causer_id' => $admin->id,
        ]);
    }

    public function test_renaming_a_division_is_written_to_the_activity_log(): void
    {
        $division = Division::factory()->create(['name' => 'Before']);

        $this->actingAs($this->admin())->put(route('divisions.update', $division), [
            'name' => 'After',
            'member_type' => $division->member_type,
        ])->assertSessionDoesntHaveErrors();

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'division',
            'event' => 'updated',
            'subject_id' => $division->id,
        ]);
    }

    public function test_deleting_a_division_is_written_to_the_activity_log(): void
    {
        $division = Division::factory()->create();

        $this->actingAs($this->admin())->delete(route('divisions.destroy', $division));

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'division',
            'event' => 'deleted',
            'subject_id' => $division->id,
        ]);
    }

    public function test_a_blocked_delete_writes_nothing_to_the_activity_log(): void
    {
        $division = Division::factory()->create();
        Member::factory()->create(['division_id' => $division->id]);
        $before = \Spatie\Activitylog\Models\Activity::where('log_name', 'division')->count();

        $this->actingAs($this->admin())->delete(route('divisions.destroy', $division));

        $this->assertSame($before, \Spatie\Activitylog\Models\Activity::where('log_name', 'division')->count());
    }

    public function test_a_division_held_only_by_a_soft_deleted_member_cannot_be_deleted(): void
    {
        $division = Division::factory()->create();
        Member::factory()->create(['division_id' => $division->id])->delete();

        $this->actingAs($this->admin())
            ->delete(route('divisions.destroy', $division))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('divisions', ['id' => $division->id]);
    }

    public function test_a_division_referenced_only_by_benefit_period_history_cannot_be_deleted(): void
    {
        $division = Division::factory()->create();
        $member = Member::factory()->create(['division_id' => $division->id]);
        app(BenefitAccrualService::class)->accrue($member->load('dependents'), Carbon::now());
        // Detach the member so the only remaining reference is the period row.
        $member->update(['division_id' => null]);

        $this->actingAs($this->admin())
            ->delete(route('divisions.destroy', $division))
            ->assertSessionHasErrors('delete');

        $this->assertDatabaseHas('divisions', ['id' => $division->id]);
        $this->assertDatabaseHas('benefit_periods', ['member_id' => $member->id, 'division_id' => $division->id]);
    }
}
