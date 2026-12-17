<?php

namespace Tests\Feature;

use App\Models\Dependent;
use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spouse information on the Add Member form: a Married member is saved with
 * their spouse as a Dependent (relation "Spouse"), in one transaction.
 * Reuses the existing dependents table (name / relation / birthdate) —
 * no new columns.
 */
class MemberSpouseTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
    }

    private function memberPayload(array $overrides = []): array
    {
        return array_merge([
            'email' => 'maria.santos@example.test',
            'member_type' => '0',
            'last_name' => 'Santos',
            'first_name' => 'Maria',
            'ghp_amount' => 3600,
        ], $overrides);
    }

    private function spouse(array $overrides = []): array
    {
        return array_merge([
            'last_name' => 'Reyes',
            'first_name' => 'Pedro',
            'middle_name' => 'Cruz',
            'suffix' => 'Jr.',
            'birthdate' => '1988-05-05',
        ], $overrides);
    }

    private function married(array $spouseOverrides = [], array $memberOverrides = []): array
    {
        return $this->memberPayload($memberOverrides + [
            'civil_status' => '1',
            'spouse' => $this->spouse($spouseOverrides),
        ]);
    }

    // ---- Married + valid spouse -----------------------------------------

    public function test_a_married_member_is_created_with_the_spouse_as_a_dependent(): void
    {
        $response = $this->actingAs($this->admin())->post(route('members.store'), $this->married());

        $member = Member::where('email', 'maria.santos@example.test')->firstOrFail();
        $response->assertRedirect(route('members.show', $member));

        $this->assertSame(1, $member->dependents()->count());

        $spouse = $member->dependents()->first();
        $this->assertSame(Dependent::RELATION_SPOUSE, $spouse->relation);
        $this->assertSame('Pedro Cruz Reyes Jr.', $spouse->name);
        $this->assertSame('1988-05-05', $spouse->birthdate->toDateString());
        $this->assertSame($member->id, $spouse->member_id);
        $this->assertTrue($spouse->is_eligible);
    }

    public function test_optional_spouse_parts_can_be_left_blank(): void
    {
        $this->actingAs($this->admin())->post(route('members.store'), $this->married([
            'middle_name' => null,
            'suffix' => null,
            'birthdate' => null,
        ]))->assertSessionHasNoErrors();

        $spouse = Member::where('email', 'maria.santos@example.test')->firstOrFail()->dependents()->firstOrFail();

        $this->assertSame('Pedro Reyes', $spouse->name);
        $this->assertNull($spouse->birthdate);
    }

    public function test_the_spouse_appears_in_the_new_members_dependents_list(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('members.store'), $this->married());

        $member = Member::where('email', 'maria.santos@example.test')->firstOrFail();

        $this->actingAs($admin)->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Pedro Cruz Reyes Jr.')
            ->assertSee('Spouse');
    }

    public function test_the_stored_ghp_amount_follows_the_existing_dependent_rule(): void
    {
        $this->actingAs($this->admin())->post(route('members.store'), $this->married());

        $member = Member::where('email', 'maria.santos@example.test')->firstOrFail();

        // Same result as adding a spouse through the Dependents section (DependentController).
        $this->assertSame('4200.00', (string) $member->ghp_amount);
    }

    public function test_records_staff_can_register_a_married_member(): void
    {
        $recordsStaff = User::factory()->create(['role' => User::ROLE_RECORDS_STAFF, 'is_active' => true]);

        $this->actingAs($recordsStaff)->post(route('members.store'), $this->married())
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Dependent::where('relation', Dependent::RELATION_SPOUSE)->count());
    }

    // ---- Not married -----------------------------------------------------

    public function test_a_single_member_gets_no_dependent(): void
    {
        $this->actingAs($this->admin())->post(route('members.store'), $this->memberPayload(['civil_status' => '0']))
            ->assertSessionHasNoErrors();

        $member = Member::where('email', 'maria.santos@example.test')->firstOrFail();
        $this->assertSame(0, $member->dependents()->count());
        $this->assertSame('3600.00', (string) $member->ghp_amount);
    }

    public function test_a_member_with_no_civil_status_gets_no_dependent(): void
    {
        $this->actingAs($this->admin())->post(route('members.store'), $this->memberPayload());

        $this->assertSame(0, Dependent::count());
    }

    public function test_spouse_details_sent_for_a_single_member_are_ignored(): void
    {
        $this->actingAs($this->admin())->post(route('members.store'), $this->memberPayload([
            'civil_status' => '0',
            'spouse' => $this->spouse(['birthdate' => 'not-a-date']),
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('members', ['email' => 'maria.santos@example.test']);
        $this->assertSame(0, Dependent::count());
    }

    // ---- Validation ------------------------------------------------------

    public function test_a_married_member_without_spouse_details_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('members.store'), $this->memberPayload(['civil_status' => '1']))
            ->assertSessionHasErrors(['spouse.first_name', 'spouse.last_name']);

        $this->assertDatabaseMissing('members', ['email' => 'maria.santos@example.test']);
        $this->assertSame(0, Dependent::count());
    }

    public function test_a_married_member_with_an_incomplete_spouse_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('members.store'), $this->married(['last_name' => '']))
            ->assertSessionHasErrors('spouse.last_name')
            ->assertSessionDoesntHaveErrors('spouse.first_name');

        $this->assertDatabaseMissing('members', ['email' => 'maria.santos@example.test']);
    }

    public function test_a_spouse_birthdate_in_the_future_is_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post(route('members.store'), $this->married(['birthdate' => now()->addDay()->toDateString()]))
            ->assertSessionHasErrors('spouse.birthdate');

        $this->assertDatabaseMissing('members', ['email' => 'maria.santos@example.test']);
    }

    public function test_the_spouse_cannot_be_the_member_themself(): void
    {
        $this->actingAs($this->admin())
            ->post(route('members.store'), $this->married(
                ['first_name' => 'MARIA', 'last_name' => 'Santos', 'birthdate' => '1990-01-01'],
                ['birthdate' => '1990-01-01'],
            ))
            ->assertSessionHasErrors('spouse.first_name');

        $this->assertDatabaseMissing('members', ['email' => 'maria.santos@example.test']);
    }

    public function test_the_same_name_with_a_different_birthdate_is_allowed_as_spouse(): void
    {
        $this->actingAs($this->admin())
            ->post(route('members.store'), $this->married(
                ['first_name' => 'Maria', 'last_name' => 'Santos', 'birthdate' => '1985-02-02'],
                ['birthdate' => '1990-01-01'],
            ))
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Dependent::count());
    }

    public function test_the_existing_member_duplicate_rule_still_applies_to_a_married_member(): void
    {
        Member::factory()->create([
            'first_name' => 'Maria',
            'last_name' => 'Santos',
            'birthdate' => '1990-01-01',
        ]);

        $this->actingAs($this->admin())
            ->post(route('members.store'), $this->married([], ['birthdate' => '1990-01-01']))
            ->assertSessionHasErrors('duplicate_match');

        $this->assertDatabaseMissing('members', ['email' => 'maria.santos@example.test']);
        $this->assertSame(0, Dependent::count());
    }

    // ---- Transaction -----------------------------------------------------

    public function test_a_failed_spouse_insert_rolls_back_the_member(): void
    {
        Dependent::creating(function (): void {
            throw new \RuntimeException('Spouse insert failed');
        });

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->admin())->post(route('members.store'), $this->married());
            $this->fail('The failed spouse insert should have surfaced as an exception.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Spouse insert failed', $exception->getMessage());
        }

        $this->assertDatabaseMissing('members', ['email' => 'maria.santos@example.test']);
        $this->assertSame(0, Member::count());
        $this->assertSame(0, Dependent::count());
    }

    // ---- The form --------------------------------------------------------

    public function test_the_add_member_form_has_a_spouse_section(): void
    {
        $this->actingAs($this->admin())->get(route('members.create'))
            ->assertOk()
            ->assertSee('id="spouse-section"', false)
            ->assertSee('Spouse information')
            ->assertSee('name="spouse[first_name]"', false)
            ->assertSee('name="spouse[last_name]"', false)
            ->assertSee('name="spouse[birthdate]"', false);
    }

    // ---- Other ways of adding dependents are untouched -------------------

    public function test_the_existing_add_dependent_route_still_works(): void
    {
        $member = Member::factory()->create(['civil_status' => Member::CIVIL_STATUS_MARRIED]);

        $this->actingAs($this->admin())->post(route('members.dependents.store', $member), [
            'name' => 'Existing Style Spouse',
            'relation' => 'Spouse',
        ])->assertRedirect(route('members.show', $member));

        $this->assertDatabaseHas('dependents', ['member_id' => $member->id, 'name' => 'Existing Style Spouse']);
    }

    public function test_duplicate_dependents_are_rejected_before_insert(): void
    {
        $member = Member::factory()->create();

        $this->actingAs($this->admin())->post(route('members.dependents.store', $member), [
            'name' => 'Jane Doe',
            'relation' => 'Spouse',
            'birthdate' => '1990-01-15',
        ])->assertRedirect(route('members.show', $member));

        $this->from(route('members.show', $member))
            ->actingAs($this->admin())
            ->post(route('members.dependents.store', $member), [
                'name' => 'Jane Doe',
                'relation' => 'Spouse',
                'birthdate' => '1990-01-15',
            ])
            ->assertSessionHasErrors('name');

        $this->assertSame(1, $member->fresh()->dependents()->where('name', 'Jane Doe')->count());
    }
}
