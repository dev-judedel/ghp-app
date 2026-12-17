@extends('layouts.app')

@section('title', 'Data Quality')

@section('content')
    <div class="card issue-card {{ $badDatePeriods->isEmpty() ? 'is-clear' : '' }}">
        <div class="card-head">
            <div>
                <span class="badge {{ $badDatePeriods->isEmpty() ? 'badge-ok' : 'badge-warn' }}">{{ $badDatePeriods->count() }} flagged</span>
                <h2>Benefit periods with implausible dates</h2>
            </div>
        </div>
        <p class="hint" style="margin-bottom: 12px;">A period whose start date doesn't match the expected coverage-year start for the member's type (Apr 1 for Employees, Jun 1 for Agents), or falls outside a plausible year range. The peso amounts on these rows are usually legitimate — just mis-dated.</p>

        @if ($badDatePeriods->isEmpty())
            <div class="empty-state"><p>None found.</p></div>
        @else
            <table>
                <thead>
                    <tr><th>Member</th><th>From</th><th>To</th><th class="num">GHP amount</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($badDatePeriods as $period)
                        <tr>
                            <td><a href="{{ route('members.show', $period->member) }}">{{ $period->member->code }} &middot; {{ $period->member->full_name }}</a></td>
                            <td class="ledger">{{ $period->from_date->format('M d, Y') }}</td>
                            <td class="ledger">{{ $period->to_date->format('M d, Y') }}</td>
                            <td class="num amount">&#8369;{{ number_format($period->ghp_amount, 2) }}</td>
                            <td>
                                <a href="{{ route('benefit-periods.edit', $period) }}" class="btn btn-ghost">Correct</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card issue-card {{ $zeroAmountActive->isEmpty() ? 'is-clear' : '' }}">
        <div class="card-head">
            <div>
                <span class="badge {{ $zeroAmountActive->isEmpty() ? 'badge-ok' : 'badge-warn' }}">{{ $zeroAmountActive->count() }} flagged</span>
                <h2>Active members with &#8369;0 GHP amount</h2>
            </div>
        </div>
        <p class="hint" style="margin-bottom: 12px;">Usually means a member who left the company but was never marked Inactive. Review and update their status on their member page.</p>

        @if ($zeroAmountActive->isEmpty())
            <div class="empty-state"><p>None found.</p></div>
        @else
            <table>
                <thead>
                    <tr><th>Code</th><th>Name</th><th>Type</th></tr>
                </thead>
                <tbody>
                    @foreach ($zeroAmountActive as $member)
                        <tr onclick="window.location='{{ route('members.show', $member) }}'" style="cursor: pointer;">
                            <td class="code">{{ $member->code }}</td>
                            <td><a href="{{ route('members.show', $member) }}">{{ $member->full_name }}</a></td>
                            <td>{{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card issue-card {{ $missingPeriods->isEmpty() ? 'is-clear' : '' }}">
        <div class="card-head">
            <div>
                <span class="badge {{ $missingPeriods->isEmpty() ? 'badge-ok' : 'badge-warn' }}">{{ $missingPeriods->count() }} flagged</span>
                <h2>Active members with no benefit period on record</h2>
            </div>
        </div>
        <p class="hint" style="margin-bottom: 12px;">Has a deduction start date but no benefit period was ever generated. The daily auto-generation job should catch these going forward — use "Generate this year's benefit period" on their page to create one now.</p>

        @if ($missingPeriods->isEmpty())
            <div class="empty-state"><p>None found.</p></div>
        @else
            <table>
                <thead>
                    <tr><th>Code</th><th>Name</th><th>Deduction start</th></tr>
                </thead>
                <tbody>
                    @foreach ($missingPeriods as $member)
                        <tr onclick="window.location='{{ route('members.show', $member) }}'" style="cursor: pointer;">
                            <td class="code">{{ $member->code }}</td>
                            <td><a href="{{ route('members.show', $member) }}">{{ $member->full_name }}</a></td>
                            <td>{{ $member->deduction_start_date->format('M d, Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card issue-card {{ $invalidMemberOrganizations->isEmpty() ? 'is-clear' : '' }}">
        <div class="card-head">
            <div>
                <span class="badge {{ $invalidMemberOrganizations->isEmpty() ? 'badge-ok' : 'badge-warn' }}">{{ $invalidMemberOrganizations->count() }} flagged</span>
                <h2>Invalid member department/division assignments</h2>
            </div>
        </div>
        <p class="hint" style="margin-bottom: 12px;">Reports member records whose department or division assignment conflicts with the selected member type or department/section relationship. This is read-only detection only.</p>

        @if ($invalidMemberOrganizations->isEmpty())
            <div class="empty-state"><p>None found.</p></div>
        @else
            <table>
                <thead><tr><th>Member</th><th>Type</th><th>Division</th><th>Department</th></tr></thead>
                <tbody>
                    @foreach ($invalidMemberOrganizations as $member)
                        <tr onclick="window.location='{{ route('members.show', $member) }}'" style="cursor: pointer;">
                            <td><a href="{{ route('members.show', $member) }}">{{ $member->code }} &middot; {{ $member->full_name }}</a></td>
                            <td>{{ (int) $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}</td>
                            <td>{{ $member->division?->name ?? '—' }}</td>
                            <td>{{ $member->department?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card issue-card {{ $duplicateMemberRecords->isEmpty() ? 'is-clear' : '' }}">
        <div class="card-head">
            <div>
                <span class="badge {{ $duplicateMemberRecords->isEmpty() ? 'badge-ok' : 'badge-warn' }}">{{ $duplicateMemberRecords->count() }} flagged</span>
                <h2>Duplicate member records</h2>
            </div>
        </div>
        <p class="hint" style="margin-bottom: 12px;">Shows likely duplicate member records with the same normalized name and birthdate. This is a detection-only report and does not resolve or merge the records.</p>

        @if ($duplicateMemberRecords->isEmpty())
            <div class="empty-state"><p>None found.</p></div>
        @else
            <table>
                <thead><tr><th>Field</th><th>Value</th><th>Matched records</th></tr></thead>
                <tbody>
                    @foreach ($duplicateMemberRecords as $group)
                        <tr>
                            <td class="code">{{ ucfirst($group['type']) }}</td>
                            <td>{{ $group['value'] }}</td>
                            <td>
                                @foreach ($group['members'] as $member)
                                    <div><a href="{{ route('members.show', $member) }}">{{ $member->code }} &middot; {{ $member->full_name }}</a></div>
                                @endforeach
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card issue-card {{ $invalidReimbursements->isEmpty() ? 'is-clear' : '' }}">
        <div class="card-head">
            <div>
                <span class="badge {{ $invalidReimbursements->isEmpty() ? 'badge-ok' : 'badge-warn' }}">{{ $invalidReimbursements->count() }} flagged</span>
                <h2>Reimbursements with inconsistent payment/status state</h2>
            </div>
        </div>
        <p class="hint" style="margin-bottom: 12px;">Flags reimbursement rows whose payment and workflow state do not match each other, such as a paid claim without a payment record.</p>

        @if ($invalidReimbursements->isEmpty())
            <div class="empty-state"><p>None found.</p></div>
        @else
            <table>
                <thead><tr><th>Member</th><th>Claim</th><th>Status</th><th>Payment</th></tr></thead>
                <tbody>
                    @foreach ($invalidReimbursements as $reimbursement)
                        <tr>
                            <td><a href="{{ route('members.show', $reimbursement->member) }}">{{ $reimbursement->member?->code ?? '—' }} &middot; {{ $reimbursement->member?->full_name ?? '—' }}</a></td>
                            <td class="code">{{ $reimbursement->or_no ?: '—' }}</td>
                            <td>{{ $reimbursement->status }}</td>
                            <td>{{ $reimbursement->payment ? 'Recorded' : 'Missing' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card issue-card is-info">
        <div class="card-head">
            <div>
                <span class="badge badge-info">Reference only</span>
                <h2>Orphaned legacy records (never imported)</h2>
            </div>
        </div>

        @if ($legacyOrphans === null)
            <p class="hint">The legacy staging database isn't reachable right now (this is expected once you're done reviewing history — it's not needed for normal operation). Counts from the original import are documented in the migration analysis instead.</p>
        @else
            <p class="hint" style="margin-bottom: 12px;">
                These row counts reference the legacy <code>ghp_legacy</code> staging database. They were skipped during import because their member code has no matching record here — recovering any of them means deciding whether that member should be reconstructed, which is a business call, not something this report does automatically.
            </p>
            <table>
                <thead><tr><th>Legacy table</th><th class="num">Orphaned rows</th></tr></thead>
                <tbody>
                    @foreach ($legacyOrphans as $table => $count)
                        <tr><td class="code">{{ $table }}</td><td class="num ledger">{{ $count }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

@endsection
