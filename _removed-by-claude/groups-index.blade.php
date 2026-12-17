@extends('layouts.app')

@section('title', 'Groups / Employers')

@php
    $activeFilterCount = collect([$status !== 'active' ? $status : null])->filter()->count();
    $hasGroupCreationErrors = $errors->any() && $errors->has('name') && old('_form') === 'add_group';
@endphp

@section('content')
    <div class="card">
        <form method="GET" action="{{ route('groups.index') }}" style="display: flex; gap: 10px; align-items: flex-end;">
            <div class="field" style="flex: 1; margin-bottom: 0;">
                <label for="search">Search</label>
                <input type="text" id="search" name="search" value="{{ $search }}" placeholder="Group name, code, or contact person&hellip;">
            </div>

            <input type="hidden" name="status" value="{{ $status }}">

            <button type="submit" class="btn btn-primary">Search</button>

            <button type="button" class="btn btn-ghost filter-trigger" onclick="filterModal.showModal()">
                Filters
                @if ($activeFilterCount > 0)
                    <span class="filter-badge">{{ $activeFilterCount }}</span>
                @endif
            </button>

            @if ($search || $activeFilterCount > 0)
                <a href="{{ route('groups.index') }}" class="btn btn-ghost">Clear all</a>
            @endif

            @if (auth()->user()->isAdmin())
                <button type="button" class="btn btn-primary" style="margin-left: auto;" onclick="document.getElementById('_form').value = 'add_group'; addGroupModal.showModal();">+ Add group</button>
            @endif
        </form>
    </div>

    {{-- Filter modal --}}
    <dialog id="filterModal" class="modal">
        <form method="GET" action="{{ route('groups.index') }}">
            <input type="hidden" name="search" value="{{ $search }}">

            <div class="modal-head">
                <h2>Filter groups</h2>
                <button type="button" class="modal-close" onclick="filterModal.close()" aria-label="Close">&times;</button>
            </div>

            <div class="modal-body" style="margin-bottom: 0;">
                <div class="field" style="margin-bottom: 0;">
                    <label>Status</label>
                    <div class="radio-group">
                        <label><input type="radio" name="status" value="active" @checked($status === 'active')> Active only <span style="color: var(--ink-muted);">(default)</span></label>
                        <label><input type="radio" name="status" value="inactive" @checked($status === 'inactive')> Inactive only</label>
                        <label><input type="radio" name="status" value="all" @checked($status === 'all')> All (active + inactive)</label>
                    </div>
                </div>
            </div>

            <div class="modal-foot">
                <a href="{{ route('groups.index', ['search' => $search]) }}" class="btn btn-ghost">Reset filters</a>
                <button type="submit" class="btn btn-primary">Apply filters</button>
            </div>
        </form>
    </dialog>

    {{-- Add group modal --}}
    @if (auth()->user()->isAdmin())
        <dialog id="addGroupModal" class="modal" style="max-width: 640px;">
            <form method="POST" action="{{ route('groups.store') }}">
                @csrf
                <input type="hidden" name="_form" id="_form" value="add_group">

                <div class="modal-head">
                    <h2>Add group / employer</h2>
                    <button type="button" class="modal-close" onclick="addGroupModal.close()" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body" style="max-height: 70vh; overflow-y: auto;">
                    @if ($hasGroupCreationErrors)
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
                            <label for="code">Group code</label>
                            <input type="text" id="code" name="code" value="{{ old('code') }}" placeholder="Auto-generated if left blank">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="name">Company / group name</label>
                            <input type="text" id="name" name="name" value="{{ old('name') }}" required>
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="contact_person">Contact person</label>
                            <input type="text" id="contact_person" name="contact_person" value="{{ old('contact_person') }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="contact_number">Contact number</label>
                            <input type="text" id="contact_number" name="contact_number" value="{{ old('contact_number') }}">
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="email">Email</label>
                            <input type="email" id="email" name="email" value="{{ old('email') }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="address">Address</label>
                            <input type="text" id="address" name="address" value="{{ old('address') }}">
                        </div>
                    </div>

                    <div style="display: flex; gap: 12px;">
                        <div class="field" style="flex: 1;">
                            <label for="effective_date">Effective date</label>
                            <input type="date" id="effective_date" name="effective_date" value="{{ old('effective_date') }}">
                        </div>
                        <div class="field" style="flex: 1;">
                            <label for="expiration_date">Expiration date</label>
                            <input type="date" id="expiration_date" name="expiration_date" value="{{ old('expiration_date') }}">
                        </div>
                    </div>

                    <div class="field">
                        <label><input type="checkbox" name="is_active" value="1" @checked(old('is_active', true)) style="width: auto; margin-right: 6px;"> Active</label>
                    </div>

                    <div class="field" style="margin-bottom: 0;">
                        <label for="remarks">Remarks</label>
                        <textarea id="remarks" name="remarks" rows="2">{{ old('remarks') }}</textarea>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" onclick="addGroupModal.close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save group</button>
                </div>
            </form>
        </dialog>
    @endif

    <div class="card" id="groups-results">
        @include('groups._results')
    </div>

    <script>
        // ---- Live search: same debounced pattern as members/index ----
        const searchInput = document.getElementById('search');
        const resultsContainer = document.getElementById('groups-results');
        let searchDebounce = null;

        function currentFilterParams() {
            const params = new URLSearchParams();
            params.set('search', searchInput.value);
            params.set('status', @json($status));
            return params;
        }

        async function liveSearch() {
            const params = currentFilterParams();
            const url = '{{ route('groups.index') }}?' + params.toString();

            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (! response.ok) {
                return;
            }

            resultsContainer.innerHTML = await response.text();
            window.history.replaceState({}, '', url);
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                clearTimeout(searchDebounce);
                searchDebounce = setTimeout(liveSearch, 300);
            });

            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(searchDebounce);
                    liveSearch();
                }
            });
        }

        @if ($hasGroupCreationErrors)
            addGroupModal.showModal();
        @endif
    </script>
@endsection
