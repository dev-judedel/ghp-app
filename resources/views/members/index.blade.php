@extends('layouts.app')

@section('title', 'Members')

@php
    $activeFilterCount = collect([$type, $departmentId, $divisionId, $status !== 'active' ? $status : null])->filter()->count();
@endphp

@section('content')
    <div class="card">
        <form method="GET" action="{{ route('members.index') }}" class="toolbar">
            <div class="field field-grow">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Name or member code&hellip;">
            </div>
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="department" value="{{ $departmentId }}">
            <input type="hidden" name="division" value="{{ $divisionId }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <button type="submit" class="btn btn-primary">Search</button>
            <button type="button" class="btn btn-ghost filter-trigger" onclick="filterModal.showModal()">
                Filters
                @if ($activeFilterCount > 0)
                    <span class="filter-badge">{{ $activeFilterCount }}</span>
                @endif
            </button>
            @if ($search || $activeFilterCount > 0)
                <a href="{{ route('members.index') }}" class="btn btn-ghost">Clear all</a>
            @endif
            @if (auth()->user()->canManageMemberRecords() || auth()->user()->isAdmin())
                <div class="toolbar-end">
                    @if (auth()->user()->canManageMemberRecords())
                        <a href="{{ route('members.create') }}" class="btn btn-primary">+ Add member</a>
                    @endif
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('members.import.form') }}" class="btn btn-ghost">Import CSV</a>
                    @endif
                </div>
            @endif
        </form>
    </div>

    @if (auth()->user()->isAdmin() && session('import_report'))
        @php($report = session('import_report'))
        <div class="card">
            <div class="card-head">
                <div><span class="eyebrow">Import summary</span><h2>CSV import result</h2></div>
            </div>
            <p><strong>{{ $report['created'] }}</strong> member(s) created and <strong>{{ count($report['skipped']) }}</strong> skipped.</p>
            @if (! empty($report['skipped']))
                <ul>
                    @foreach ($report['skipped'] as $skip)
                        <li>{{ $skip['row'] ?? 'Row' }}: {{ $skip['reason'] }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif

    <dialog id="filterModal" class="modal">
        <form method="GET" action="{{ route('members.index') }}">
            <input type="hidden" name="search" value="{{ $search }}">
            <div class="modal-head">
                <h2>Filter members</h2>
                <button type="button" class="modal-close" onclick="filterModal.close()" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div class="field">
                    <label>Type</label>
                    <div class="radio-group">
                        <label><input type="radio" name="type" value="" @checked(!$type)> All members</label>
                        <label><input type="radio" name="type" value="employee" @checked($type === 'employee')> Employees</label>
                        <label><input type="radio" name="type" value="agent" @checked($type === 'agent')> Agents</label>
                    </div>
                </div>
                <div class="field">
                    <label for="modal-department">Department</label>
                    <select id="modal-department" name="department">
                        <option value="">All departments</option>
                        @foreach ($departments as $department)
                            <option value="{{ $department->id }}" @selected((string) $departmentId === (string) $department->id)>{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="modal-division">Division</label>
                    <select id="modal-division" name="division">
                        <option value="">All divisions</option>
                        @foreach ($divisions as $division)
                            <option value="{{ $division->id }}" @selected((string) $divisionId === (string) $division->id)>
                                {{ $division->name }} ({{ $division->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="field" style="margin-bottom: 0;">
                    <label>Status</label>
                    <div class="radio-group">
                        <label><input type="radio" name="status" value="active" @checked($status === 'active')> Active only <span class="hint">(default)</span></label>
                        <label><input type="radio" name="status" value="inactive" @checked($status === 'inactive')> Inactive only</label>
                        <label><input type="radio" name="status" value="all" @checked($status === 'all')> All (active + inactive)</label>
                    </div>
                </div>
            </div>
            <div class="modal-foot">
                <a href="{{ route('members.index', ['search' => $search]) }}" class="btn btn-ghost">Reset filters</a>
                <button type="submit" class="btn btn-primary">Apply filters</button>
            </div>
        </form>
    </dialog>

    <div class="card" id="members-results">
        @include('members._results')
    </div>

    @if (auth()->user()->isAdmin())
        <script>
            function toggleAll(source) {
                document.querySelectorAll('.member-checkbox').forEach((checkbox) => { checkbox.checked = source.checked; });
                updateSelectedCount();
            }

            function updateSelectedCount() {
                const count = document.querySelectorAll('.member-checkbox:checked').length;
                const counter = document.getElementById('selected-count');
                if (counter) counter.textContent = count;
                const bar = document.getElementById('bulk-bar');
                if (bar) bar.hidden = count === 0;
            }

            function submitBulk(action) {
                const count = document.querySelectorAll('.member-checkbox:checked').length;
                if (count === 0) {
                    alert('Select at least one member first.');
                    return;
                }

                const labels = {
                    activate: `Mark ${count} member(s) as Active?`,
                    deactivate: `Mark ${count} member(s) as Inactive?`,
                    generate_benefit_period: `Generate this year's benefit period for ${count} member(s)? Inactive members will be skipped.`,
                };
                if (!confirm(labels[action])) return;

                document.getElementById('bulk_action').value = action;
                document.getElementById('bulk-form').submit();
            }
        </script>
    @endif

    <script>
        const searchInput = document.getElementById('search');
        const resultsContainer = document.getElementById('members-results');
        let searchDebounce = null;

        function currentFilterParams() {
            const params = new URLSearchParams();
            params.set('search', searchInput.value);
            @if ($type) params.set('type', @json($type)); @endif
            @if ($departmentId) params.set('department', @json($departmentId)); @endif
            @if ($divisionId) params.set('division', @json($divisionId)); @endif
            params.set('status', @json($status));
            return params;
        }

        async function liveSearch() {
            const url = '{{ route('members.index') }}?' + currentFilterParams().toString();
            const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!response.ok) return;
            resultsContainer.innerHTML = await response.text();
            window.history.replaceState({}, '', url);
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                clearTimeout(searchDebounce);
                searchDebounce = setTimeout(liveSearch, 300);
            });
            searchInput.addEventListener('keydown', (event) => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    clearTimeout(searchDebounce);
                    liveSearch();
                }
            });
        }
    </script>
@endsection
