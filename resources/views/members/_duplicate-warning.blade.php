@php($duplicateMatches = $duplicateMatches ?? session('member_duplicate_matches', []))

@if (count($duplicateMatches))
    <div class="duplicate-warning" role="alert">
        <p class="duplicate-warning-title">Possible Duplicate &mdash; Review Recommended</p>
        <p class="duplicate-warning-copy">A member with the same normalized first and last name already exists. Matching names are not automatically blocked, but please review the records before continuing.</p>

        <div class="duplicate-match-list">
            @foreach ($duplicateMatches as $match)
                <div class="duplicate-match">
                    <div>
                        <strong>{{ $match['name'] }}</strong>
                        <span class="hint">{{ $match['match_type'] === 'same_name_birthdate' ? 'Same name and birthdate' : 'Same name' }}</span>
                    </div>
                    <dl>
                        <div><dt>Member code</dt><dd>{{ $match['code'] }}</dd></div>
                        <div><dt>Birthdate</dt><dd>{{ $match['birthdate'] ?? '—' }}</dd></div>
                        <div><dt>Department</dt><dd>{{ $match['department'] ?? '—' }}</dd></div>
                        <div><dt>Status</dt><dd>{{ $match['is_active'] ? 'Active' : 'Inactive' }}</dd></div>
                    </dl>
                    <a href="{{ route('members.show', $match['id']) }}" class="btn btn-ghost duplicate-match-link">View member</a>
                </div>
            @endforeach
        </div>

        <button type="submit" name="duplicate_confirmation" value="1" class="btn btn-primary">Review complete &mdash; continue anyway</button>
    </div>
@endif
