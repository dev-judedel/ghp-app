@extends('layouts.app')

@section('title', 'Departments')

@section('content')
    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Organization setup</span>
                <h2>Departments</h2>
            </div>
            <button type="button" class="btn btn-primary" onclick="departmentModal.showModal()">+ Add department</button>
        </div>

        @if ($departments->isEmpty())
            <div class="empty-state"><p>No departments configured.</p></div>
        @else
            <table>
                <thead>
                    <tr><th>Department</th><th>Division</th><th>Members</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($departments as $department)
                        <tr>
                            <td>{{ $department->name }}</td>
                            <td>{{ $department->division?->name ?? '—' }}</td>
                            <td>{{ $department->members()->count() }}</td>
                            <td style="white-space: nowrap;">
                                <button type="button" class="btn btn-ghost" style="padding: 4px 10px; font-size: 12px;" onclick="openEditDepartment({{ $department->id }}, {{ json_encode($department->name) }}, {{ json_encode($department->division?->name ?? '') }})">Edit</button>
                                <form method="POST" action="{{ route('departments.destroy', $department) }}" style="display: inline;" onsubmit="return confirm('Delete {{ addslashes($department->name) }}? Members assigned to it will be left unassigned.');">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="return_to" value="departments.index">
                                    <button type="submit" class="btn btn-ghost" style="padding: 4px 10px; font-size: 12px; color: var(--danger);">Delete</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <dialog id="departmentModal" class="modal">
        <form method="POST" action="{{ route('departments.store') }}" id="departmentForm">
            @csrf
            <input type="hidden" name="return_to" id="departmentReturnTo" value="departments.index">
            <input type="hidden" name="_method" id="departmentFormMethod" value="POST">

            <div class="modal-head">
                <h2 id="departmentModalTitle">Add department</h2>
                <button type="button" class="modal-close" onclick="departmentModal.close()" aria-label="Close">&times;</button>
            </div>

            <div class="modal-body">
                <div class="field">
                    <label for="department_name">Department name</label>
                    <input type="text" id="department_name" name="name" required>
                </div>

                <div class="field">
                    <label for="department_division">Division match</label>
                    <input list="departmentDivisionOptions" id="department_division" name="division" placeholder="Leave blank if not assigned">
                    <datalist id="departmentDivisionOptions">
                        @foreach ($divisions as $division)
                            <option value="{{ $division->name }}">
                        @endforeach
                    </datalist>
                </div>
            </div>

            <div class="modal-foot">
                <button type="button" class="btn btn-ghost" onclick="departmentModal.close()">Cancel</button>
                <button type="submit" class="btn btn-primary" id="departmentSubmit">Save department</button>
            </div>
        </form>
    </dialog>

    <script>
        const departmentStoreUrl = '{{ route('departments.store') }}';
        const departmentUpdateUrlBase = '{{ url('departments') }}';

        function openEditDepartment(id, name, divisionName) {
            document.getElementById('departmentModalTitle').textContent = 'Edit department';
            document.getElementById('departmentForm').action = departmentUpdateUrlBase + '/' + id;
            document.getElementById('departmentFormMethod').value = 'PUT';
            document.getElementById('departmentSubmit').textContent = 'Update department';
            document.getElementById('department_name').value = name;
            document.getElementById('department_division').value = divisionName ?? '';
            document.getElementById('departmentReturnTo').value = 'departments.index';
            departmentModal.showModal();
        }

        @if ($errors->any())
            departmentModal.showModal();
        @endif
    </script>
@endsection
