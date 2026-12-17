@extends('layouts.app')

@php($isEditing = $member !== null)

@section('title', $isEditing ? 'Edit Member' : 'Create Member')

@section('content')
    <div class="back-link">
        <a href="{{ $isEditing ? route('members.show', $member) : route('members.index') }}">&larr; {{ $isEditing ? 'Back to member' : 'Back to members' }}</a>
    </div>

    <div class="page-intro">
        <span class="eyebrow">{{ $isEditing ? 'Member record' : 'New member record' }}</span>
        <h2>{{ $isEditing ? 'Edit '.$member->full_name : 'Create New Member' }}</h2>
        <p>{{ $isEditing ? 'Update personal, assignment, and benefit enrollment information.' : 'Enter the member’s personal, employment, and benefit information.' }}</p>
    </div>

    <form method="POST" action="{{ $isEditing ? route('members.update', $member) : route('members.store') }}" data-loading-state data-loading-text="{{ $isEditing ? 'Saving...' : 'Creating...' }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif

        <x-form-errors />
        @include('members._duplicate-warning')

        <section class="card form-section">
            <h3 class="form-section-title">Personal information</h3>
            @if ($isEditing)
                <div class="field">
                    <label>Email</label>
                    <p class="form-static-value">{{ $member->email ?: '—' }} <span class="hint">Email editing is not available.</span></p>
                </div>
            @else
                <div class="field">
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="email" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}">
                    <x-field-error name="email" />
                </div>
            @endif

            <div class="form-grid">
                <div class="field">
                    <label for="code">Member code</label>
                    <input type="text" id="code" name="code" value="{{ old('code', $member?->code) }}" placeholder="Leave blank to auto-generate" @if ($isEditing) required @endif @if ($errors->has('code')) aria-invalid="true" @endif>
                    @if (! $isEditing)<p class="hint">Leave blank to generate a unique member code automatically.</p>@endif
                    <x-field-error name="code" />
                </div>
                <div class="field">
                    <label for="old_code">Old code (optional)</label>
                    <input type="text" id="old_code" name="old_code" value="{{ old('old_code', $member?->old_code) }}" @if ($errors->has('old_code')) aria-invalid="true" @endif>
                    <x-field-error name="old_code" />
                </div>
            </div>

            <div class="field">
                <label>Member type</label>
                <div class="radio-group radio-inline">
                    <label><input type="radio" name="member_type" value="0" @checked((string) old('member_type', $member?->member_type ?? '0') === '0')> Employee</label>
                    <label><input type="radio" name="member_type" value="1" @checked((string) old('member_type', $member?->member_type ?? '0') === '1')> Agent</label>
                </div>
                <x-field-error name="member_type" />
            </div>

            <div class="form-grid-3">
                <div class="field">
                    <label for="last_name">Last name</label>
                    <input type="text" id="last_name" name="last_name" value="{{ old('last_name', $member?->last_name) }}" required @if ($errors->has('last_name')) aria-invalid="true" @endif>
                    <x-field-error name="last_name" />
                </div>
                <div class="field">
                    <label for="first_name">First name</label>
                    <input type="text" id="first_name" name="first_name" value="{{ old('first_name', $member?->first_name) }}" required @if ($errors->has('first_name')) aria-invalid="true" @endif>
                    <x-field-error name="first_name" />
                </div>
                <div class="field">
                    <label for="middle_name">Middle name</label>
                    <input type="text" id="middle_name" name="middle_name" value="{{ old('middle_name', $member?->middle_name) }}">
                    <x-field-error name="middle_name" />
                </div>
            </div>
        </section>

        <section class="card form-section">
            <h3 class="form-section-title">Contact and household</h3>
            <div class="field">
                <label for="address">Address</label>
                <input type="text" id="address" name="address" value="{{ old('address', $member?->address) }}" @if ($errors->has('address')) aria-invalid="true" @endif>
                <x-field-error name="address" />
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="birthdate">Birthdate</label>
                    <input type="date" id="birthdate" name="birthdate" value="{{ old('birthdate', $member?->birthdate?->toDateString()) }}" @if ($errors->has('birthdate')) aria-invalid="true" @endif>
                    <x-field-error name="birthdate" />
                </div>
                <div class="field">
                    <label>Civil status</label>
                    <div class="radio-group radio-inline">
                        <label><input type="radio" name="civil_status" value="0" @checked((string) old('civil_status', $member?->civil_status ?? '0') === '0')> Single</label>
                        <label><input type="radio" name="civil_status" value="1" @checked((string) old('civil_status', $member?->civil_status ?? '0') === '1')> Married</label>
                    </div>
                    <x-field-error name="civil_status" />
                </div>
            </div>
        </section>

        @unless ($isEditing)
            <section class="card form-section" id="spouse-section" @if ((string) old('civil_status', '0') !== '1') hidden @endif>
                <h3 class="form-section-title">Spouse information</h3>
                <p class="hint">For a married member, the spouse is added as a dependent when this member is saved.</p>
                <div class="form-grid-3">
                    <div class="field">
                        <label for="spouse_last_name">Last name</label>
                        <input type="text" id="spouse_last_name" name="spouse[last_name]" value="{{ old('spouse.last_name') }}" maxlength="100" @if ((string) old('civil_status', '0') === '1') required @endif>
                        <x-field-error name="spouse.last_name" />
                    </div>
                    <div class="field">
                        <label for="spouse_first_name">First name</label>
                        <input type="text" id="spouse_first_name" name="spouse[first_name]" value="{{ old('spouse.first_name') }}" maxlength="100" @if ((string) old('civil_status', '0') === '1') required @endif>
                        <x-field-error name="spouse.first_name" />
                    </div>
                    <div class="field">
                        <label for="spouse_middle_name">Middle name</label>
                        <input type="text" id="spouse_middle_name" name="spouse[middle_name]" value="{{ old('spouse.middle_name') }}" maxlength="100">
                        <x-field-error name="spouse.middle_name" />
                    </div>
                </div>
                <div class="form-grid">
                    <div class="field">
                        <label for="spouse_suffix">Suffix (optional)</label>
                        <input type="text" id="spouse_suffix" name="spouse[suffix]" value="{{ old('spouse.suffix') }}" maxlength="20" placeholder="e.g. Jr., III">
                        <x-field-error name="spouse.suffix" />
                    </div>
                    <div class="field">
                        <label for="spouse_birthdate">Birthdate</label>
                        <input type="date" id="spouse_birthdate" name="spouse[birthdate]" value="{{ old('spouse.birthdate') }}" max="{{ now()->toDateString() }}">
                        <x-field-error name="spouse.birthdate" />
                    </div>
                </div>
            </section>
        @endunless

        <section class="card form-section">
            <h3 class="form-section-title">Employment and assignment</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="division_id">Division</label>
                    <select id="division_id" name="division_id" @if ($errors->has('division_id')) aria-invalid="true" @endif>
                        <option value="">— None —</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) old('division_id', $member?->division_id) === (string) $division->id)>
                                {{ $division->name }} ({{ $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }})
                            </option>
                        @endforeach
                    </select>
                    <x-field-error name="division_id" />
                </div>
                <div class="field">
                    <label for="department_id">Department</label>
                    <select id="department_id" name="department_id" @if ($errors->has('department_id')) aria-invalid="true" @endif>
                        <option value="">— None —</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) old('department_id', $member?->department_id) === (string) $department->id)>
                                {{ $department->name }}
                            </option>
                        @endforeach
                    </select>
                    <x-field-error name="department_id" />
                </div>
            </div>
            @if ($isEditing)
                <div class="field">
                    <label>Member status</label>
                    <p class="form-static-value"><span class="badge {{ $member->is_active ? 'badge-ok' : 'badge-warn' }}">{{ $member->is_active ? 'Active' : 'Inactive' }}</span> Status is changed separately by an Administrator from the member profile.</p>
                </div>
            @else
                <div class="field checkbox-field">
                    <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))> Active</label>
                    <x-field-error name="is_active" />
                </div>
            @endif
        </section>

        <section class="card form-section">
            <h3 class="form-section-title">Benefit setup</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="apply_date">Apply date</label>
                    <input type="date" id="apply_date" name="apply_date" value="{{ old('apply_date', $member?->apply_date?->toDateString()) }}" @if ($errors->has('apply_date')) aria-invalid="true" @endif>
                    <x-field-error name="apply_date" />
                </div>
                <div class="field">
                    <label for="deduction_start_date">Deduction start date</label>
                    <input type="date" id="deduction_start_date" name="deduction_start_date" value="{{ old('deduction_start_date', $member?->deduction_start_date?->toDateString()) }}" @if ($errors->has('deduction_start_date')) aria-invalid="true" @endif>
                    <p class="hint">Required before a benefit period can be generated.</p>
                    <x-field-error name="deduction_start_date" />
                </div>
            </div>
            @if ($isEditing)
                <p class="hint">GHP amount (₱{{ number_format($member->ghp_amount, 2) }}{{ $member->ghp_amount_is_manual ? ', manual override' : ', automatic' }}) is managed separately from the member profile.</p>
            @else
                <div class="field">
                    <label for="ghp_amount">GHP amount</label>
                    <input type="number" id="ghp_amount" name="ghp_amount" value="{{ old('ghp_amount', 3600) }}" step="0.01" min="0" required @if ($errors->has('ghp_amount')) aria-invalid="true" @endif>
                    <p class="hint">Base is ₱3,600; ₱4,200 with an eligible dependent.</p>
                    <x-field-error name="ghp_amount" />
                </div>
            @endif
            <div class="field" style="margin-bottom: 0;">
                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" rows="3" @if ($errors->has('remarks')) aria-invalid="true" @endif>{{ old('remarks', $member?->remarks) }}</textarea>
                <x-field-error name="remarks" />
            </div>
        </section>

        <div class="form-actions">
            <a href="{{ $isEditing ? route('members.show', $member) : route('members.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $isEditing ? 'Save changes' : 'Create member' }}</button>
        </div>
    </form>

    @unless ($isEditing)
        <script>
            (() => {
                const section = document.getElementById('spouse-section');
                const inputs = section.querySelectorAll('input');
                const radios = document.querySelectorAll('input[name="civil_status"]');

                function syncSpouseFields() {
                    const married = document.querySelector('input[name="civil_status"]:checked')?.value === '1';
                    section.hidden = !married;
                    inputs.forEach((input) => {
                        input.disabled = !married;
                        if (input.name === 'spouse[last_name]' || input.name === 'spouse[first_name]') {
                            input.required = married;
                        }
                    });
                }

                radios.forEach((radio) => radio.addEventListener('change', syncSpouseFields));
                syncSpouseFields();
            })();
        </script>
    @endunless
@endsection
