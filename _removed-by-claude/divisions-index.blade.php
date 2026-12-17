@extends('layouts.app')

@section('title', 'Divisions')

@section('content')
    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Organization setup</span>
                <h2>Divisions</h2>
            </div>
            <button type="button" class="btn btn-primary" onclick="divisionModal.showModal()">+ Add division</button>
        </div>

        @if ($divisions->isEmpty())
            <div class="empty-state"><p>No divisions configured.</p></div>
        @else
            <table>
                <thead>
                    <tr><th>Division</th><th>Type</th><th>Departments</th><th>Members</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($divisions as $division)
                        <tr>
                            <td>{{ $division->name }}</td>
                            <td>
                                <span class="badge {{ $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'badge-agent' : 'badge-employee' }}">
                                    {{ $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}
                                </span>
                            </td>
                            <td>{{ $division->departments()->count() }}</td>
                            <td>{{ $division->members()->count() }}</td>
                            <td style="white-space: nowrap;">
                                <button type="button" class="btn btn-ghost" style="padding: 4px 10px; font-size: 12px;" onclick="openEditDivision({{ $division->id }}, {{ json_encode($division->name) }}, {{ (string) $division->member_type }})">Edit</button>
                                <form method="POST" action="{{ route('divisions.destroy', $division) }}" style="display: inline;" onsubmit="return confirm('Delete {{ addslashes($division->name) }}? It must be unassigned before it can be removed.');">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="return_to" value="divisions.index">
                                    <button type="submit" class="btn btn-ghost" style="padding: 4px 10px; font-size: 12px; color: var(--danger);">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <dialog id="divisionModal" class="modal">
        <form method="POST" action="{{ route('divisions.store') }}" id="divisionForm">
            @csrf
            <input type="hidden" name="return_to" id="divisionReturnTo" value="divisions.index">
            <input type="hidden" name="_method" id="divisionFormMethod" value="POST">

            <div class="modal-head">
                <h2 id="divisionModalTitle">Add division</h2>
                <button type="button" class="modal-close" onclick="divisionModal.close()" aria-label="Close">&times;</button>
            </div>

            <div class="modal-body">
                <div class="field">
                    <label for="division_name">Division name</label>
                    <input type="text" id="division_name" name="name" required>
                </div>

                <div class="field">
                    <label>Member type</label>
                    <div class="radio-group" style="flex-direction: row; gap: 20px;">
                        <label><input type="radio" name="member_type" value="0" checked> Employee</label>
                        <label><input type="radio" name="member_type" value="1"> Agent</label>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" onclick="divisionModal.close()">Cancel</button>
                <button type="submit" class="btn btn-primary" id="divisionSubmit">Save division</button>
            </div>
        </form>
    </dialog>

    <script>
        const divisionStoreUrl = '{{ route('divisions.store') }}';
        const divisionUpdateUrlBase = '{{ url('divisions') }}';

        function openEditDivision(id, name, memberType) {
            document.getElementById('divisionModalTitle').textContent = 'Edit division';
            document.getElementById('divisionForm').action = divisionUpdateUrlBase + '/' + id;
            document.getElementById('divisionFormMethod').value = 'PUT';
            document.getElementById('divisionSubmit').textContent = 'Update division';
            document.getElementById('division_name').value = name;
            document.querySelector('input[name="member_type"][value="' + memberType + '"]').checked = true;
            document.getElementById('divisionReturnTo').value = 'divisions.index';
            divisionModal.showModal();
        }

        @if ($errors->any())
            divisionModal.showModal();
        @endif
    </script>
@endsection
