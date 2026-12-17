@extends('layouts.app')

@section('title', 'My Profile')

@section('content')
    @php
        $showProfileForm = $errors->hasAny(['name', 'email', 'photo', 'remove_photo']);
        $showPasswordForm = ! $showProfileForm && $errors->hasAny(['current_password', 'password']);
    @endphp

    <div class="card">
        <div class="card-head profile-head">
            @if ($user->profile_photo_path)
                <img src="{{ $user->profile_photo_url }}" alt="" class="avatar avatar-lg">
            @else
                <span class="avatar avatar-lg avatar-initials">{{ $user->initials }}</span>
            @endif
            <div>
                <span class="eyebrow">{{ $user->roleLabel() }}</span>
                <h2>{{ $user->name }}</h2>
                <div class="hint">{{ $user->email }}</div>
            </div>
            <div class="profile-actions">
                <button type="button" class="btn btn-ghost" data-profile-modal-trigger="profile-details-modal" aria-controls="profile-details-modal" aria-expanded="{{ $showProfileForm ? 'true' : 'false' }}">Edit Profile</button>
                <button type="button" class="btn btn-primary" data-profile-modal-trigger="password-modal" aria-controls="password-modal" aria-expanded="{{ $showPasswordForm ? 'true' : 'false' }}">Change Password</button>
            </div>
        </div>

        <table>
            <tbody>
                <tr>
                    <th style="width: 180px;">Full name</th>
                    <td>{{ $user->name }}</td>
                    <th style="width: 180px;">Email</th>
                    <td>{{ $user->email }}</td>
                </tr>
                <tr>
                    <th>Role</th>
                    <td><span class="badge {{ $user->isAdmin() ? 'badge-agent' : 'badge-employee' }}">{{ $user->roleLabel() }}</span></td>
                    <th>Member since</th>
                    <td>{{ optional($user->created_at)->format('M d, Y') ?? '—' }}</td>
                </tr>
            </tbody>
        </table>
        <p class="hint" style="margin-top: 14px; margin-bottom: 0;">Role isn't editable here — ask an admin to change it from the Users screen.</p>
    </div>

    <dialog id="profile-details-modal" class="modal" aria-labelledby="profile-details-modal-title" @if ($showProfileForm) open @endif>
        <div class="modal-head">
            <h2 id="profile-details-modal-title">Edit Profile</h2>
            <button type="button" class="modal-close" data-profile-modal-close="profile-details-modal" aria-label="Close">&times;</button>
        </div>
        <form id="profile-details" method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" data-loading-state data-loading-text="Saving...">
            @csrf
            @method('PUT')
            <div class="modal-body">
                <x-form-errors :fields="['name', 'email', 'photo', 'remove_photo']" />
                <div class="form-grid">
                    <div class="field">
                        <label for="profile_name">Name</label>
                        <input type="text" id="profile_name" name="name" value="{{ old('name', $user->name) }}" required autocomplete="name" @if ($errors->has('name')) aria-invalid="true" @endif>
                        <x-field-error name="name" />
                    </div>
                    <div class="field">
                        <label for="profile_email">Email</label>
                        <input type="email" id="profile_email" name="email" value="{{ old('email', $user->email) }}" required autocomplete="username" @if ($errors->has('email')) aria-invalid="true" @endif>
                        <x-field-error name="email" />
                    </div>
                </div>
                <div class="field">
                    <label for="profile_photo">Profile photo</label>
                    <input type="file" id="profile_photo" name="photo" accept="image/png,image/jpeg,image/webp" @if ($errors->has('photo')) aria-invalid="true" @endif>
                    <p class="hint">JPG, PNG, or WEBP. Max 2 MB. Leave blank to keep your current photo.</p>
                    <x-field-error name="photo" />
                </div>
                @if ($user->profile_photo_path)
                    <div class="field checkbox-field">
                        <label><input type="checkbox" name="remove_photo" value="1" @checked(old('remove_photo'))> Remove current photo</label>
                        <x-field-error name="remove_photo" />
                    </div>
                @endif
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-profile-modal-close="profile-details-modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </dialog>

    <dialog id="password-modal" class="modal" aria-labelledby="password-modal-title" @if ($showPasswordForm) open @endif>
        <div class="modal-head">
            <h2 id="password-modal-title">Change Password</h2>
            <button type="button" class="modal-close" data-profile-modal-close="password-modal" aria-label="Close">&times;</button>
        </div>
        <form id="password" method="POST" action="{{ route('profile.update-password') }}" data-loading-state data-loading-text="Updating...">
            @csrf
            @method('PUT')
            <div class="modal-body">
                <x-form-errors :fields="['current_password', 'password']" />
                <div class="field">
                    <label for="current_password">Current password</label>
                    <input type="password" id="current_password" name="current_password" required autocomplete="current-password" @if ($errors->has('current_password')) aria-invalid="true" @endif>
                    <x-field-error name="current_password" />
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="new_password">New password</label>
                        <input type="password" id="new_password" name="password" required autocomplete="new-password" minlength="8" @if ($errors->has('password')) aria-invalid="true" @endif>
                        <p class="hint">Minimum 8 characters.</p>
                        <x-field-error name="password" />
                    </div>
                    <div class="field">
                        <label for="new_password_confirmation">Confirm new password</label>
                        <input type="password" id="new_password_confirmation" name="password_confirmation" required autocomplete="new-password" minlength="8">
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" data-profile-modal-close="password-modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Change Password</button>
            </div>
        </form>
    </dialog>

    <div class="card">
        <div class="card-head">
            <div><span class="eyebrow">Last 15</span><h2>Recent activity</h2></div>
        </div>
        @if ($activityFeed->isEmpty())
            <div class="empty-state"><p>No account changes on record yet.</p></div>
        @else
            <table>
                <thead><tr><th style="width: 170px;">When</th><th>What changed</th></tr></thead>
                <tbody>
                    @foreach ($activityFeed as $activity)
                        <tr>
                            <td>{{ optional($activity->created_at)->format('M d, Y g:i A') ?? '—' }}</td>
                            <td>
                                <div>{{ $activity->description }}</div>
                                @if ($activity->properties->has('attributes'))
                                    <ul style="margin: 4px 0 0; padding-left: 16px; font-size: 12px; color: var(--ink-muted);">
                                        @foreach ($activity->properties->get('attributes') as $field => $newValue)
                                            @if ($field !== 'profile_photo_path')
                                                @php $oldValue = $activity->properties->get('old')[$field] ?? null; @endphp
                                                <li>
                                                    <strong>{{ $field }}</strong>:
                                                    @if ($activity->properties->has('old'))
                                                        {{ $oldValue ?? '—' }} &rarr; {{ $newValue ?? '—' }}
                                                    @else
                                                        {{ $newValue ?? '—' }}
                                                    @endif
                                                </li>
                                            @endif
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @endif
    </div>

    <script>
        (function () {
            var modalIds = ['profile-details-modal', 'password-modal'];
            var modals = modalIds.map(function (id) {
                return document.getElementById(id);
            }).filter(Boolean);

            function syncButtonState() {
                document.querySelectorAll('[data-profile-modal-trigger]').forEach(function (button) {
                    var modal = document.getElementById(button.dataset.profileModalTrigger);
                    button.setAttribute('aria-expanded', modal && modal.open ? 'true' : 'false');
                });
            }

            function closeModal(modal) {
                if (!modal) return;
                if (modal.open) {
                    modal.close();
                }
                syncButtonState();
            }

            function openModal(modal) {
                if (!modal) return;
                modals.forEach(function (otherModal) {
                    if (otherModal && otherModal !== modal && otherModal.open) {
                        otherModal.close();
                    }
                });

                if (!modal.open) {
                    modal.showModal();
                }
                syncButtonState();
            }

            document.querySelectorAll('[data-profile-modal-trigger]').forEach(function (button) {
                button.addEventListener('click', function () {
                    openModal(document.getElementById(button.dataset.profileModalTrigger));
                });
            });

            document.querySelectorAll('[data-profile-modal-close]').forEach(function (button) {
                button.addEventListener('click', function () {
                    closeModal(document.getElementById(button.dataset.profileModalClose));
                });
            });

            modals.forEach(function (modal) {
                modal.addEventListener('cancel', function () {
                    closeModal(modal);
                });
            });

            document.addEventListener('click', function (event) {
                modals.forEach(function (modal) {
                    if (modal.open && event.target === modal) {
                        closeModal(modal);
                    }
                });
            });

            syncButtonState();
        })();
    </script>
@endsection
