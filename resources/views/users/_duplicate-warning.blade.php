@php($duplicateMatches = $duplicateMatches ?? session('user_duplicate_matches', []))

@if (count($duplicateMatches))
    <div class="duplicate-warning" role="alert">
        <p class="duplicate-warning-title">Possible Duplicate User</p>
        <p class="duplicate-warning-copy">A user with the same or similar name already exists. Please verify the information before creating this account.</p>

        <div class="duplicate-match-list">
            @foreach ($duplicateMatches as $match)
                <div class="duplicate-match">
                    <div>
                        <strong>{{ $match['name'] }}</strong>
                        <span class="hint">{{ $match['is_active'] ? 'Active' : 'Inactive' }}</span>
                    </div>
                    <dl>
                        <div><dt>User code</dt><dd>{{ $match['user_code'] ?? '—' }}</dd></div>
                        <div><dt>Email</dt><dd>{{ $match['email'] }}</dd></div>
                        <div><dt>Role</dt><dd>{{ $match['role'] }}</dd></div>
                    </dl>
                    <a href="{{ route('users.index') }}" class="btn btn-ghost duplicate-match-link">View users</a>
                </div>
            @endforeach
        </div>

        <button type="submit" name="duplicate_confirmation" value="1" class="btn btn-primary">Review complete &mdash; continue anyway</button>
    </div>
@endif
