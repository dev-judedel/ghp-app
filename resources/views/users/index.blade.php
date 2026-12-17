@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <div class="card">
        <form method="GET" action="{{ route('users.index') }}" class="toolbar" style="margin-bottom: 24px;">
            <div class="field field-grow">
                <label for="user_search">Search</label>
                <input type="search" id="user_search" name="search" value="{{ $search }}" placeholder="Name or email">
            </div>
            <div class="field" style="flex: 0 1 220px;">
                <label for="user_role">Role</label>
                <select id="user_role" name="role">
                    <option value="">All roles</option>
                    @foreach (\App\Models\User::ROLES as $availableRole)
                        <option value="{{ $availableRole }}" @selected($role === $availableRole)>
                            {{ match ($availableRole) {
                                \App\Models\User::ROLE_ADMINISTRATOR => 'Administrator',
                                \App\Models\User::ROLE_CLAIMS_STAFF => 'Claims Staff',
                                \App\Models\User::ROLE_FINANCE_STAFF => 'Finance Staff',
                                \App\Models\User::ROLE_RECORDS_STAFF => 'Records Staff',
                                default => 'Viewer/Management',
                            } }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="field" style="flex: 0 1 160px;">
                <label for="user_status">Status</label>
                <select id="user_status" name="status">
                    <option value="">All statuses</option>
                    <option value="active" @selected($status === 'active')>Active</option>
                    <option value="inactive" @selected($status === 'inactive')>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
            @if ($search || $role || $status)
                <a href="{{ route('users.index') }}" class="btn btn-ghost">Clear filters</a>
            @endif
        </form>

        <div class="card-head">
            <div>
                <span class="eyebrow">{{ $users->count() }} account(s)</span>
                <h2>Staff accounts</h2>
            </div>
            <a href="{{ route('users.create') }}" class="btn btn-primary" title="Create a new staff login and assign a role">+ Add user</a>
        </div>

        @if ($users->isEmpty())
            <div class="empty-state">
                <h3>No users found</h3>
                <p>No staff accounts match your search or filters.</p>
                <a href="{{ route('users.index') }}" class="btn btn-ghost">Clear filters</a>
            </div>
        @else
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Added</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td>{{ $user->name }} @if ($user->id === auth()->id()) <span class="hint">(you)</span> @endif</td>
                                <td>{{ $user->email }}</td>
                                <td>
                                    <span class="badge {{ $user->isAdmin() ? 'badge-agent' : 'badge-employee' }}">{{ $user->roleLabel() }}</span>
                                </td>
                                <td><span class="badge {{ $user->is_active ? 'badge-ok' : 'badge-warn' }}">{{ $user->is_active ? 'Active' : 'Inactive' }}</span></td>
                                <td>{{ optional($user->created_at)->format('M d, Y') ?? '—' }}</td>
                                <td>
                                    <div class="row-actions">
                                        <a href="{{ route('users.edit', $user) }}" class="btn btn-ghost" title="Change this user's name, email, role or password">Edit</a>
                                        @if ($user->id !== auth()->id())
                                            <form method="POST" action="{{ route('users.update-status', $user) }}" @if ($user->is_active) onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ "Deactivate {$user->name}? They will be signed out and will not be able to log in until reactivated." }}" @endif>
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-quiet" title="{{ $user->is_active ? 'Block this user from logging in (the account is kept)' : 'Allow this user to log in again' }}">
                                                    {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            </form>
                                            <form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ "Delete {$user->name}'s account? This can't be undone." }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-quiet is-danger" title="Permanently remove this account">Delete</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
