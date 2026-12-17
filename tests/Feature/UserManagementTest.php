<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_role_controls_use_records_staff_and_viewer_management(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $this->actingAs($admin)->get(route('users.create'))
            ->assertOk()
            ->assertSee('value="records_staff"', false)
            ->assertSee('Records Staff')
            ->assertSee('value="viewer_management"', false)
            ->assertSee('Viewer/Management')
            ->assertDontSee('Member/Records Staff');
    }

    // No special setUp() needed for email validation — StoreUserRequest and
    // UpdateUserRequest skip the DNS/MX lookup in the testing environment
    // (see their emailRule() methods), so these tests don't depend on real
    // network access and can use plain fake domains freely.

    public function test_creating_a_user_auto_generates_a_unique_alsc_code(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@example.test',
            'password' => 'password123',
            'role' => User::ROLE_CLAIMS_STAFF,
        ])->assertRedirect(route('users.index'));

        $user = User::where('email', 'juan@example.test')->firstOrFail();

        $this->assertMatchesRegularExpression('/^ALSC-\d{6}$/', $user->user_code);
    }

    public function test_two_created_users_get_different_user_codes(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'User One', 'email' => 'one@example.test', 'password' => 'password123', 'role' => User::ROLE_CLAIMS_STAFF,
        ]);
        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'User Two', 'email' => 'two@example.test', 'password' => 'password123', 'role' => User::ROLE_CLAIMS_STAFF,
        ]);

        $codes = User::whereIn('email', ['one@example.test', 'two@example.test'])->pluck('user_code');

        $this->assertNotEquals($codes[0], $codes[1]);
    }

    public function test_the_administrator_cannot_manually_set_a_user_code(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Juan Dela Cruz',
            'email' => 'juan2@example.test',
            'password' => 'password123',
            'role' => User::ROLE_CLAIMS_STAFF,
            'user_code' => 'ALSC-000001', // not a validated field — must be ignored
        ]);

        $user = User::where('email', 'juan2@example.test')->firstOrFail();

        $this->assertNotSame('ALSC-000001', $user->user_code);
    }

    public function test_duplicate_email_is_rejected_when_creating_a_user(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        User::factory()->create(['email' => 'taken@example.test']);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Someone', 'email' => 'taken@example.test', 'password' => 'password123', 'role' => User::ROLE_CLAIMS_STAFF,
        ])->assertSessionHasErrors('email');
    }

    public function test_same_name_requires_review_but_can_be_created_with_confirmation(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        User::factory()->create([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan.one@example.test',
        ]);

        $payload = [
            'name' => 'JUAN  DELA CRUZ',
            'email' => 'juan.two@example.test',
            'password' => 'password123',
            'role' => User::ROLE_CLAIMS_STAFF,
        ];

        $this->actingAs($admin)->post(route('users.store'), $payload)
            ->assertSessionHasErrors('duplicate_name')
            ->assertSessionHas('user_duplicate_matches');

        $this->actingAs($admin)->get(route('users.create'))
            ->assertSee('Possible Duplicate User')
            ->assertSee('juan.one@example.test')
            ->assertSee('User code');

        $this->assertDatabaseMissing('users', ['email' => 'juan.two@example.test']);

        $this->actingAs($admin)->post(route('users.store'), $payload + ['duplicate_confirmation' => '1'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['email' => 'juan.two@example.test']);
    }

    public function test_non_administrator_cannot_access_user_creation(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($staff)->get(route('users.index'))->assertForbidden();
        $this->actingAs($staff)->post(route('users.store'), [
            'name' => 'Unauthorized User',
            'email' => 'unauthorized@example.test',
            'password' => 'password123',
            'role' => User::ROLE_CLAIMS_STAFF,
        ])->assertForbidden();
    }

    public function test_duplicate_email_is_blocked_even_when_name_confirmation_is_present(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        User::factory()->create([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@example.test',
        ]);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Another Person',
            'email' => 'juan@example.test',
            'password' => 'password123',
            'role' => User::ROLE_CLAIMS_STAFF,
            'duplicate_confirmation' => '1',
        ])->assertSessionHasErrors('email');
    }

    public function test_editing_a_user_does_not_match_the_user_against_themselves(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        $user = User::factory()->create([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan.edit@example.test',
        ]);

        $this->actingAs($admin)->put(route('users.update', $user), [
            'name' => 'JUAN DELA CRUZ',
            'email' => 'juan.edit@example.test',
            'password' => '',
            'role' => User::ROLE_CLAIMS_STAFF,
        ])->assertRedirect(route('users.index'))
            ->assertSessionDoesntHaveErrors(['duplicate_name']);
    }

    public function test_user_list_handles_legacy_accounts_without_a_created_at_timestamp(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        User::factory()->create(['name' => 'Legacy Account', 'created_at' => null]);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Legacy Account')
            ->assertSee('—');
    }

    public function test_staff_account_actions_are_visible_in_the_table_row(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        $activeUser = User::factory()->create(['name' => 'Active Staff', 'is_active' => true]);
        $inactiveUser = User::factory()->create(['name' => 'Inactive Staff', 'is_active' => false]);

        $response = $this->actingAs($admin)->get(route('users.index'))->assertOk();

        $response
            ->assertSee(route('users.edit', $activeUser), false)
            ->assertSee(route('users.update-status', $activeUser), false)
            ->assertSee(route('users.destroy', $activeUser), false)
            ->assertSee('data-confirm="Deactivate Active Staff? They will be signed out and will not be able to log in until reactivated."', false)
            ->assertSee('data-confirm="Delete Active Staff&#039;s account? This can&#039;t be undone."', false)
            ->assertSee('Deactivate')
            ->assertSee('Activate')
            ->assertSee('Delete')
            ->assertDontSee('More user actions')
            ->assertSee('class="btn btn-quiet is-danger" title="Permanently remove this account">Delete</button>', false);

        $this->assertSame(2, substr_count($response->getContent(), 'name="_method" value="PATCH"'));
        $this->assertSame(2, substr_count($response->getContent(), 'name="_method" value="DELETE"'));
    }

    public function test_new_users_default_to_active(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);

        $this->actingAs($admin)->post(route('users.store'), [
            'name' => 'Juan Dela Cruz', 'email' => 'juan3@example.test', 'password' => 'password123', 'role' => User::ROLE_CLAIMS_STAFF,
        ]);

        $this->assertTrue(User::where('email', 'juan3@example.test')->firstOrFail()->is_active);
    }

    public function test_an_admin_can_deactivate_an_active_user(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        $target = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => true]);

        $this->actingAs($admin)
            ->patch(route('users.update-status', $target))
            ->assertRedirect(route('users.index'));

        $this->assertFalse($target->fresh()->is_active);
    }

    public function test_an_admin_can_reactivate_an_inactive_user(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        $target = User::factory()->create(['role' => User::ROLE_CLAIMS_STAFF, 'is_active' => false]);

        $this->actingAs($admin)->patch(route('users.update-status', $target));

        $this->assertTrue($target->fresh()->is_active);
    }

    public function test_an_admin_cannot_deactivate_their_own_account(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($admin)->patch(route('users.update-status', $admin));

        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_deactivating_another_admin_is_allowed_when_more_than_one_active_admin_exists(): void
    {
        $adminA = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        $adminB = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($adminA)->patch(route('users.update-status', $adminB));

        $this->assertFalse($adminB->fresh()->is_active);
    }

    /**
     * The system can never end up with zero active admins: the self-
     * deactivation guard (tested above) means an admin can only ever
     * deactivate *someone else*, and whoever is making that request is
     * necessarily still an active admin themselves (the 'active' middleware
     * would have already signed them out otherwise). So "at least one
     * active admin remains" holds as an invariant through this route alone.
     * wouldRemoveLastActiveAdmin() exists as defense-in-depth for that same
     * invariant, matching the existing wouldRemoveLastAdmin() pattern used
     * for role changes/deletion elsewhere in this controller.
     */
    public function test_an_admin_can_never_deactivate_the_only_other_active_admin_out_of_existence(): void
    {
        $adminA = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);
        $adminB = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR, 'is_active' => true]);

        $this->actingAs($adminA)->patch(route('users.update-status', $adminB));

        $this->assertSame(1, User::where('role', User::ROLE_ADMINISTRATOR)->where('is_active', true)->count());
    }

    public function test_an_inactive_account_cannot_log_in(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
            'is_active' => false,
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_active_account_can_log_in(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
            'is_active' => true,
        ]);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_logged_in_user_is_signed_out_the_moment_their_account_is_deactivated(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();

        $user->update(['is_active' => false]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_db_seed_does_not_overwrite_existing_admin_user_details(): void
    {
        $originalPassword = 'original-secret';
        $existing = User::factory()->create([
            'email' => 'admin@ghp.local',
            'name' => 'Original Admin',
            'password' => Hash::make($originalPassword),
            'role' => User::ROLE_ADMINISTRATOR,
            'is_active' => true,
        ]);

        putenv('GHP_SEED_PASSWORD=seeded-secret');

        app(DatabaseSeeder::class)->run();

        $existing->refresh();

        $this->assertSame('Original Admin', $existing->name);
        $this->assertSame(User::ROLE_ADMINISTRATOR, $existing->role);
        $this->assertTrue($existing->is_active);
        $this->assertTrue(Hash::check($originalPassword, $existing->password));

        putenv('GHP_SEED_PASSWORD');
    }

    public function test_deleting_a_user_removes_their_profile_photo_file(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMINISTRATOR]);
        $user = User::factory()->create(['profile_photo_path' => 'profile-photos/test-user.jpg']);

        Storage::disk('public')->put('profile-photos/test-user.jpg', 'test');

        $this->actingAs($admin)
            ->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $this->assertFalse(Storage::disk('public')->exists('profile-photos/test-user.jpg'));
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
    }
}
