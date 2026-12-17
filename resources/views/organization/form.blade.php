@extends('layouts.app')

@php($isEditing = $record !== null)
@php($isDivision = $formType === 'division')
@php($title = ($isEditing ? 'Edit ' : 'Add ').($isDivision ? 'Division' : 'Department'))

@section('title', $title)

@section('content')
    <div class="back-link"><a href="{{ route('organization.index') }}">&larr; Back to Departments &amp; Divisions</a></div>
    <div class="page-intro">
        <span class="eyebrow">Organization setup</span>
        <h2>{{ $title }}</h2>
        <p>{{ $isDivision ? 'A division groups members by type and contains departments.' : 'A department belongs to one division and can be assigned to members.' }}</p>
    </div>

    <form method="POST" action="{{ $isDivision ? ($isEditing ? route('divisions.update', $record) : route('divisions.store')) : ($isEditing ? route('departments.update', $record) : route('departments.store')) }}" data-loading-state data-loading-text="{{ $isEditing ? 'Saving...' : 'Creating...' }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif
        <x-form-errors />

        <section class="card form-section">
            <h3 class="form-section-title">{{ $isDivision ? 'Division details' : 'Department details' }}</h3>
            <div class="field">
                <label for="name">{{ $isDivision ? 'Division name' : 'Department name' }}</label>
                <input type="text" id="name" name="name" maxlength="255" value="{{ old('name', $record?->name) }}" required @if ($errors->has('name')) aria-invalid="true" @endif>
                <x-field-error name="name" />
            </div>

            @if ($isDivision)
                <div class="field">
                    <label>Member type</label>
                    <p class="hint">Choose whether this division groups Employees or Agents.</p>
                    <div class="radio-group radio-inline">
                        <label><input type="radio" name="member_type" value="0" @checked((string) old('member_type', $record?->member_type ?? '0') === '0')> Employee</label>
                        <label><input type="radio" name="member_type" value="1" @checked((string) old('member_type', $record?->member_type ?? '0') === '1')> Agent</label>
                    </div>
                    <x-field-error name="member_type" />
                </div>
            @else
                <div class="field">
                    <label for="division_id">Division</label>
                    <select id="division_id" name="division_id" @if ($errors->has('division_id')) aria-invalid="true" @endif>
                        <option value="">Select a division</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) old('division_id', $selectedDivisionId) === (string) $division->id)>
                                {{ $division->name }} ({{ $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }})
                            </option>
                        @endforeach
                    </select>
                    <x-field-error name="division_id" />
                </div>
                @if ($isEditing)
                    <div class="field checkbox-field">
                        <label><input type="checkbox" name="move_members" value="1" @checked(old('move_members'))> Also move assigned members to the new division</label>
                        <p class="hint">Only needed when changing this department’s division while members remain assigned to a different division. Member records are updated in the same operation.</p>
                        <x-field-error name="move_members" />
                    </div>
                @endif
            @endif
        </section>

        <div class="form-actions">
            <a href="{{ route('organization.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $isEditing ? 'Save changes' : ($isDivision ? 'Create division' : 'Create department') }}</button>
        </div>
    </form>
@endsection
