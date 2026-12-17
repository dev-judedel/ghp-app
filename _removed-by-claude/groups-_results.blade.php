@if ($groups->isEmpty())
    <div class="empty-state">
        <h3>No groups found</h3>
        <p>Try a different name, code, or clear your filters.</p>
    </div>
@else
    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Group / Employer</th>
                <th>Contact person</th>
                <th>Contact number</th>
                <th class="num">Members</th>
                <th>Status</th>
                @if (auth()->user()->isAdmin())
                    <th></th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $group)
                <tr onclick="window.location='{{ route('groups.show', $group) }}'" style="cursor: pointer;">
                    <td class="code">{{ $group->code }}</td>
                    <td><a href="{{ route('groups.show', $group) }}">{{ $group->name }}</a></td>
                    <td>{{ $group->contact_person ?? '—' }}</td>
                    <td>{{ $group->contact_number ?? '—' }}</td>
                    <td class="num">{{ $group->members_count }}</td>
                    <td>
                        <span class="badge {{ $group->is_active ? 'badge-ok' : 'badge-warn' }}">
                            {{ $group->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </td>
                    @if (auth()->user()->isAdmin())
                        <td style="white-space: nowrap;" onclick="event.stopPropagation()">
                            <form method="POST" action="{{ route('groups.update-status', $group) }}" style="display: inline;"
                                onsubmit="return confirm('{{ $group->is_active ? 'Deactivate' : 'Reactivate' }} {{ $group->name }}?');">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $status }}">
                                <input type="hidden" name="search" value="{{ $search }}">
                                <button type="submit" class="btn btn-ghost" style="padding: 4px 10px; font-size: 12px;">
                                    {{ $group->is_active ? 'Deactivate' : 'Reactivate' }}
                                </button>
                            </form>
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="pagination">
        {{ $groups->links() }}
    </div>
@endif
