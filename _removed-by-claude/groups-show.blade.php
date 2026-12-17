@extends('layouts.app')

@section('title', 'Group')

@php
    $hasGroupEditErrors = $errors->any() && $errors->has('name') && old('_form') === 'edit_group';
@endphp

@section('content')
    <div style="margin-bottom: 16px;">
        <a href="{{ route('groups.index') }}">&larr; Back to groups</a>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow code">{{ $group->code }}</span>
                <h2>{{ $group->name }}</h2>
            </div>
            <span class="badge {{ $group->is_active ? 'badge-ok' : 'badge-warn' }}">
                {{ $group->is_active ? 'Active' : 'Inactive' }}
            </span>
            @if (auth()->user()->isAdmin())
                <button type="button" class="btn btn-ghost" style="margin-left: auto;"
                    onclick="document.getElementById('_edit_form').value = 'edit_group'; editGroupModal.showModal();">
                    Edit group
                </button>
            @endif
        </div>

        <table>
            <tbody>
                <tr>
                    <th style="width: 180px;">Contact person</th>
                    <td>{{ $group->contact_person ?? '—' }}</td>
                    <th style="width: 180px;">Contact number</th>
                    <td>{{ $group->contact_number ?? '—' }}</td>
                </tr>
                <tr>
                    <th>Email</th>
                    <td>{{ $group->email ?? '—' }}</td>
                    <th>Created</th>
                    <td>{{ $group->created_at->format('M d, Y') }}</td>
                </tr>
                <tr>
                    <th>Effective date</th>
                    <td>{{ optional($group->effective_date)->format('M d, Y') ?? '—' }}</td>
                    <th>Expiration date</th>
                    <td>{{ optional($group->expiration_date)->format('M d, Y') ?? '—' }}</td>
                </tr>
                @if ($group->address)
                    <tr>
                        <th>Address</th>
                        <td colspan="3">{{ $group->address }}</td>
                    </tr>
                @endif
                @if ($group->remarks)
                    <tr>
                        <th>Remarks</th>
                        <td colspan="3">{{ $group->remarks }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Enrollment</span>
                <h2>Members</h2>
            </div>
            <a href="{{ route('members.index') }}" class="btn btn-ghost" style="margin-left: auto;">View in Members</a>
        </div>

        <div class="ledger-strip">
            <div class="ledger-row">
                <span class="label">Total members</span>
                <span class="amount ledger">{{ $group->members_count }}</span>
            </div>
            <div class="ledger-row">
                <span class="label">Active members</span>
                <span class="amount ledger">{{ $group->active_members_count }}</span>
            </div>
            <div class="ledger-row total">
                <span class="label">Inactive members</span>
                <span class="amount ledger">{{ $group->inactive_members_count }}</span>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Coming with later modules</span>
                <h2>Plan, claims &amp; payments</h2>
            </div>
        </div>
        <div class="empty-state">
            <p>Assigned plan, recent hospitalization/claims, and payment/contribution status will appear here once the Plans &amp; Benefits and Claims/Payments modules are built.</p>
        </div>
    </div>

    {{-- Edit group modal --}}
    @if (auth()->user()->isAdmin())
        <dialog id="editGroupModal" class="modal" style="max-width: 640px;">
            <form method="POST" action="{{ route('groups.update', $group) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="_form" id="_edit_form" value="edit_group">

                <div class="modal-head">
                    <h2>Edit group</h2>
                    <button type="button" class="modal-close" onclick="editGroupModal.close()" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
                    @if ($hasGroupEditErrors)
                        <div class="field">
                            <p class="error" style="font-weight: 600;">Please fix the following:</p>
                            <ul style="margin: 4px 0 0; padding-left: 18px; color: var(--danger); font-size: 13px;">
                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="edit_code">Group code</label>
                            <input type="text" id="edit_code" name="code" value="{{ old('code', $group->code) }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="edit_name">Company / group name</label>
                            <input type="text" id="edit_name" name="name" value="{{ old('name', $group->name) }}" required>
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="edit_contact_person">Contact person</label>
                            <input type="text" id="edit_contact_person" name="contact_person" value="{{ old('contact_person', $group->contact_person) }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="edit_contact_number">Contact number</label>
                            <input type="text" id="edit_contact_number" name="contact_number" value="{{ old('contact_number', $group->contact_number) }}">
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="edit_email">Email</label>
                            <input type="email" id="edit_email" name="email" value="{{ old('email', $group->email) }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="edit_address">Address</label>
                            <input type="text" id="edit_address" name="address" value="{{ old('address', $group->address) }}">
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="edit_effective_date">Effective date</label>
                            <input type="date" id="edit_effective_date" name="effective_date" value="{{ old('effective_date', optional($group->effective_date)->toDateString()) }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="edit_expiration_date">Expiration date</label>
                            <input type="date" id="edit_expiration_date" name="expiration_date" value="{{ old('expiration_date', optional($group->expiration_date)->toDateString()) }}">
                        </div>
                    </div>

                    <div class="field">
                        <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $group->is_active)) style="width: auto; margin-right: 6px;"> Active</label>
                    </div>

                    <div class="field" style="margin-bottom: 0;">
                        <label for="edit_remarks">Remarks</label>
                        <textarea id="edit_remarks" name="remarks" rows="2">{{ old('remarks', $group->remarks) }}</textarea>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" onclick="editGroupModal.close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update group</button>
                </div>
            </form>
        </dialog>

        <script>
            @if ($hasGroupEditErrors)
                editGroupModal.showModal();
            @endif
        </script>
    @endif
@endsection
