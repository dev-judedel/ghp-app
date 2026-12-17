{{-- Department rows shared by each Division section and the "Unassigned" section. Expects $departments. --}}
<table>
    <thead>
        <tr><th>Department</th><th class="num" style="width: 110px;">Members</th><th style="width: 180px;"><span class="sr-only">Actions</span></th></tr>
    </thead>
    <tbody>
        @foreach ($departments as $department)
            <tr>
                <td>{{ $department->name }}</td>
                <td class="num ledger">{{ $department->members_count }}</td>
                <td>
                    <div class="row-actions">
                        <a href="{{ route('departments.edit', $department) }}" class="btn btn-ghost">Edit</a>
                        <form method="POST" action="{{ route('departments.destroy', $department) }}"
                            onsubmit="return confirm({{ json_encode('Delete department '.$department->name.'?') }});">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="return_to" value="organization.index">
                            <button type="submit" class="btn btn-ghost is-danger">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        @endforeach
    </tbody>
</table>
