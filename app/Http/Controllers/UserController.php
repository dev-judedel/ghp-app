<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $role = $request->query('role');
        $roleValues = match ($role) {
            User::ROLE_ADMINISTRATOR => [User::ROLE_ADMINISTRATOR, 'admin'],
            User::ROLE_CLAIMS_STAFF => [User::ROLE_CLAIMS_STAFF, 'user'],
            default => $role ? [$role] : [],
        };
        $status = $request->query('status');

        return view('users.index', [
            'users' => User::query()
                ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                }))
                ->when($roleValues, fn ($query) => $query->whereIn('role', $roleValues))
                ->when($status === 'active', fn ($query) => $query->where('is_active', true))
                ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
                ->orderBy('name')->get(),
            'search' => $search,
            'role' => $role,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('users.form', ['user' => null]);
    }

    public function edit(User $user): View
    {
        return view('users.form', compact('user'));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        User::create([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => Hash::make($request->validated('password')),
            'role' => $request->validated('role'),
        ]);

        return redirect()->route('users.index')->with('status', 'User created.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        if ($user->id === auth()->id() && $user->isAdmin() && ! in_array($request->validated('role'), [User::ROLE_ADMINISTRATOR, 'admin'], true)) {
            return redirect()->route('users.index')
                ->with('status', "Can't remove your own admin role — ask another admin to do it.");
        }

        if ($this->wouldRemoveLastAdmin($user, $request->validated('role'))) {
            return redirect()->route('users.index')
                ->with('status', "Can't change {$user->name} — they're the last remaining admin.");
        }

        $user->update([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'role' => $request->validated('role'),
            ...$request->validated('password') ? ['password' => Hash::make($request->validated('password'))] : [],
        ]);

        return redirect()->route('users.index')->with('status', "User {$user->name} updated.");
    }

    public function updateStatus(User $user): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        if ($user->id === auth()->id()) {
            return redirect()->route('users.index')->with('status', "Can't deactivate your own account while logged in.");
        }

        if ($user->isAdmin() && $user->is_active && User::query()
            ->where('is_active', true)
            ->whereIn('role', [User::ROLE_ADMINISTRATOR, 'admin'])
            ->count() <= 1) {
            return redirect()->route('users.index')->with('status', "Can't deactivate {$user->name} — they're the last active administrator.");
        }

        $user->update(['is_active' => ! $user->is_active]);

        activity('user')
            ->causedBy(auth()->user())
            ->performedOn($user)
            ->withProperties(['is_active' => $user->is_active])
            ->log($user->is_active ? 'Activated user' : 'Deactivated user');

        return redirect()->route('users.index')->with('status', "User {$user->name} ".($user->is_active ? 'activated.' : 'deactivated.'));
    }

    public function destroy(User $user): RedirectResponse
    {
        abort_unless(auth()->user()->isAdmin(), 403);

        if ($user->id === auth()->id()) {
            return redirect()->route('users.index')->with('status', "Can't delete your own account while logged in.");
        }

        if ($this->wouldRemoveLastAdmin($user, User::ROLE_CLAIMS_STAFF)) {
            return redirect()->route('users.index')
                ->with('status', "Can't delete {$user->name} — they're the last remaining admin.");
        }

        if ($user->profile_photo_path) {
            Storage::disk('public')->delete($user->profile_photo_path);
        }

        $user->delete();

        return redirect()->route('users.index')->with('status', 'User deleted.');
    }

    /**
     * True if changing $user's role away from admin (to $newRole) would leave
     * zero admins in the system, e.g. deleting/demoting the only admin left.
     */
    private function wouldRemoveLastAdmin(User $user, string $newRole): bool
    {
        if (! $user->isAdmin() || in_array($newRole, [User::ROLE_ADMINISTRATOR, 'admin'], true)) {
            return false;
        }

        return User::query()
            ->where('is_active', true)
            ->where('id', '!=', $user->id)
            ->whereIn('role', [User::ROLE_ADMINISTRATOR, 'admin'])
            ->doesntExist();
    }
}
