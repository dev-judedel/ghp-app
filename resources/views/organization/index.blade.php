@extends('layouts.app')

@section('title', 'Departments & Divisions')

@section('content')
    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Organization setup</span>
                <h2>Departments &amp; Divisions</h2>
                <p class="hint" style="margin-top: 4px;">Members belong to a Department, and every Department belongs to a Division.</p>
            </div>
            <div class="row-actions">
                <a href="{{ route('divisions.create') }}" class="btn btn-primary">+ Add Division</a>
                @if ($divisions->isEmpty())
                    <button type="button" class="btn btn-ghost" disabled title="Add a division first">+ Add Department</button>
                @else
                    <a href="{{ route('departments.create') }}" class="btn btn-ghost">+ Add Department</a>
                @endif
            </div>
        </div>
    </div>

    @if ($errors->has('delete'))
        <div class="user-form-errors" role="alert" style="margin-bottom: 16px;">
            <p class="error" style="margin: 0;">{{ $errors->first('delete') }}</p>
        </div>
    @endif

    @if ($divisions->isEmpty() && $unassignedDepartments->isEmpty())
        <div class="card">
            <div class="empty-state"><p>No divisions or departments configured yet. Start by adding a Division.</p></div>
        </div>
    @endif

    @foreach ($divisions as $division)
        <div class="card">
            <div class="card-head">
                <div>
                    <span class="eyebrow">
                        <span class="badge {{ (int) $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'badge-agent' : 'badge-employee' }}">
                            {{ (int) $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}
                        </span>
                        &middot; {{ $division->departments_count }} department(s) &middot; {{ $division->members_count }} member(s)
                    </span>
                    <h2>{{ $division->name }}</h2>
                </div>
                <div class="row-actions">
                    <a href="{{ route('departments.create', ['division_id' => $division->id]) }}" class="btn btn-ghost">+ Add Department</a>
                    <a href="{{ route('divisions.edit', $division) }}" class="btn btn-ghost">Edit Division</a>
                    <form method="POST" action="{{ route('divisions.destroy', $division) }}" onsubmit="return confirm({{ json_encode('Delete division '.$division->name.'? A division that still has members, departments or benefit periods cannot be deleted.') }});">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-quiet is-danger" title="Delete this division (only possible when it is not in use)">Delete Division</button>
                    </form>
                </div>
            </div>

            @if ($division->departments->isEmpty())
                <div class="empty-state">
                    <p>No departments in this division yet.</p>
                    <a href="{{ route('departments.create', ['division_id' => $division->id]) }}" class="btn btn-primary">+ Add Department</a>
                </div>
            @else
                @include('organization._department-table', ['departments' => $division->departments])
            @endif
        </div>
    @endforeach

    @if ($unassignedDepartments->isNotEmpty())
        <div class="card">
            <div class="card-head">
                <div>
                    <span class="eyebrow">Needs attention &middot; {{ $unassignedDepartments->count() }} department(s)</span>
                    <h2>Unassigned departments</h2>
                    <p class="hint" style="margin-top: 4px;">These departments were created before divisions were linked. Use Edit to assign each one to a division.</p>
                </div>
            </div>
            @include('organization._department-table', ['departments' => $unassignedDepartments])
        </div>
    @endif
@endsection
