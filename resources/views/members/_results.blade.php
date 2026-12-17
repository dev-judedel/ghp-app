@if ($members->isEmpty())
    <div class="empty-state">
        <h3>No members found</h3>
        <p>No members match your search or filters. Try a different name, code, or clear your filters.</p>
        <a href="{{ route('members.index') }}" class="btn btn-ghost">Clear filters</a>
        @if (auth()->user()->canManageMemberRecords())
            <a href="{{ route('members.create') }}" class="btn btn-primary">+ Add member</a>
        @endif
    </div>
@else
    @if (method_exists($members, 'total'))
        <p class="help-text" role="status">Showing {{ number_format($members->firstItem()) }}&ndash;{{ number_format($members->lastItem()) }} of {{ number_format($members->total()) }} member(s). Select a name to open the member's profile.</p>
    @endif
    @if (auth()->user()->isAdmin())
        <form id="bulk-form" method="POST" action="{{ route('members.bulk-action') }}">
            @csrf
            <input type="hidden" name="search" value="{{ $search }}">
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="department" value="{{ $departmentId }}">
            <input type="hidden" name="division" value="{{ $divisionId }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="bulk_action" id="bulk_action" value="">

            {{-- Shown only while at least one member is selected (see updateSelectedCount on the Members page). --}}
            <div class="bulk-bar" id="bulk-bar" hidden>
                <span class="count"><span id="selected-count">0</span> selected</span>
                <button type="button" class="btn btn-ghost" onclick="submitBulk('activate')">Mark Active</button>
                <button type="button" class="btn btn-ghost" onclick="submitBulk('deactivate')">Mark Inactive</button>
                <button type="button" class="btn btn-primary" onclick="submitBulk('generate_benefit_period')">Generate this year's benefit period</button>
            </div>

            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th class="checkbox-col"><input type="checkbox" id="select-all" onclick="toggleAll(this)" aria-label="Select all members"></th>
                            <th>Member</th>
                            <th>Type</th>
                            <th>Division / Department</th>
                            <th>Status</th>
                            <th class="num">GHP amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($members as $member)
                            <tr class="row-link" onclick="window.location='{{ route('members.show', $member) }}'">
                                <td class="checkbox-col" onclick="event.stopPropagation()">
                                    <input type="checkbox" name="member_ids[]" value="{{ $member->id }}" class="member-checkbox" onchange="updateSelectedCount()" aria-label="Select {{ $member->full_name }}">
                                </td>
                                <td>
                                    <a href="{{ route('members.show', $member) }}">{{ $member->full_name }}</a>
                                    <span class="cell-sub code">{{ $member->code }}</span>
                                </td>
                                <td>
                                    <span class="badge {{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'badge-agent' : 'badge-employee' }}">
                                        {{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}
                                    </span>
                                </td>
                                <td>
                                    {{ $member->division->name ?? '—' }}
                                    @if ($member->department)
                                        <span class="cell-sub">{{ $member->department->name }}</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $member->is_active ? 'badge-ok' : 'badge-warn' }}">
                                        {{ $member->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="num amount">&#8369;{{ number_format($member->ghp_amount, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>
    @else
        <div class="table-scroll">
            <table>
                <thead>
                    <tr>
                        <th>Member</th>
                        <th>Type</th>
                        <th>Division / Department</th>
                        <th class="num">GHP amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr class="row-link" onclick="window.location='{{ route('members.show', $member) }}'">
                            <td>
                                <a href="{{ route('members.show', $member) }}">{{ $member->full_name }}</a>
                                <span class="cell-sub code">{{ $member->code }}</span>
                            </td>
                            <td>
                                <span class="badge {{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'badge-agent' : 'badge-employee' }}">
                                    {{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}
                                </span>
                            </td>
                            <td>
                                {{ $member->division->name ?? '—' }}
                                @if ($member->department)
                                    <span class="cell-sub">{{ $member->department->name }}</span>
                                @endif
                            </td>
                            <td class="num amount">&#8369;{{ number_format($member->ghp_amount, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="pagination">
        {{ $members->links() }}
    </div>
@endif
