@extends('layouts.app')

@php($isEditing = $user !== null)

@section('title', $isEditing ? 'Edit User' : 'Add User')

@section('content')
    <div class="back-link"><a href="{{ route('users.index') }}">&larr; Back to users</a></div>
    <div class="page-intro">
        <span class="eyebrow">Administrator task</span>
        <h2>{{ $isEditing ? 'Edit staff account' : 'Create staff account' }}</h2>
        <p>{{ $isEditing ? 'Update account details, access role, or password.' : 'Create a staff login and assign access appropriate to their responsibilities.' }}</p>
    </div>

    <form method="POST" action="{{ $isEditing ? route('users.update', $user) : route('users.store') }}" class="user-form" data-loading-state data-loading-text="{{ $isEditing ? 'Saving...' : 'Creating...' }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif
        <x-form-errors />
        @include('users._duplicate-warning')

        <section class="card form-section">
            <h3 class="form-section-title">Account details</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $user?->name) }}" required autocomplete="name" @if ($errors->has('name')) aria-invalid="true" @endif>
                    <x-field-error name="name" />
                </div>
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email', $user?->email) }}" required autocomplete="email" @if ($errors->has('email')) aria-invalid="true" @endif>
                    <x-field-error name="email" />
                </div>
            </div>
            <div class="field">
                <label for="password">{{ $isEditing ? 'New password (optional)' : 'Password' }}</label>
                <input type="password" id="password" name="password" autocomplete="new-password" @unless ($isEditing) required @endunless @if ($errors->has('password')) aria-invalid="true" @endif>
                <p class="hint">{{ $isEditing ? 'Leave blank to keep the current password.' : 'Minimum 8 characters.' }}</p>
                <x-field-error name="password" />
            </div>
        </section>

        <section class="card form-section">
            <h3 class="form-section-title">Access role</h3>
            <p class="hint">The selected role determines which screens and actions are available to this user.</p>
            <div class="field user-form-role">
                <div class="radio-group" role="radiogroup" aria-label="User role">
                    @foreach ([
                        'records_staff' => ['Records Staff', 'Add and edit member records'],
                        'claims_staff' => ['Claims Staff', 'File, review, and approve claims'],
                        'finance_staff' => ['Finance Staff', 'Record payments and contributions'],
                        'viewer_management' => ['Viewer/Management', 'View reports only'],
                        'administrator' => ['Administrator', 'Full access, including user management'],
                    ] as $roleValue => [$roleLabel, $roleDescription])
                        <label>
                            <input type="radio" name="role" value="{{ $roleValue }}" @checked((string) old('role', $user?->canonicalRole() ?? 'records_staff') === $roleValue)>
                            <span>{{ $roleLabel }} <small class="hint">&mdash; {{ $roleDescription }}</small></span>
                        </label>
                    @endforeach
                </div>
                <x-field-error name="role" />
            </div>
        </section>

        <div class="form-actions">
            <a href="{{ route('users.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $isEditing ? 'Save changes' : 'Create user' }}</button>
        </div>
    </form>
@endsection
