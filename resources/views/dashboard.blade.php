@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    @if ($canReviewClaims || $canHandlePayments)
        <div class="card">
            <div class="card-head">
                <div>
                    <span class="eyebrow">Needs your attention</span>
                    <h2>Your work queue</h2>
                </div>
            </div>

            <div class="summary-strip is-auto">
                @if ($canReviewClaims)
                    <div class="summary-item {{ $awaitingReview > 0 ? 'needs-action' : '' }}">
                        <span class="summary-label">Claims waiting for review</span>
                        <span class="summary-value ledger">{{ number_format($awaitingReview) }}</span>
                        <span class="summary-note">Submitted or under review.</span>
                    </div>
                    <div class="summary-item">
                        <span class="summary-label">Draft or rejected claims</span>
                        <span class="summary-value ledger">{{ number_format($draftClaims) }}</span>
                        <span class="summary-note">Not yet submitted, or sent back.</span>
                    </div>
                @endif
                @if ($canHandlePayments)
                    <div class="summary-item {{ $awaitingPayment > 0 ? 'needs-action' : '' }}">
                        <span class="summary-label">Approved claims awaiting payment</span>
                        <span class="summary-value ledger">{{ number_format($awaitingPayment) }}</span>
                        <span class="summary-note">Approved or marked for payment.</span>
                    </div>
                @endif
            </div>

            @if ($attentionClaims->isNotEmpty())
                <h3 class="form-section-title" style="margin-top: 28px;">Claims to act on next</h3>
                <div class="table-scroll">
                    <table>
                        <thead>
                            <tr><th>Member</th><th>OR no.</th><th class="num">Amount</th><th>Status</th><th><span class="sr-only">Action</span></th></tr>
                        </thead>
                        <tbody>
                            @foreach ($attentionClaims as $claim)
                                <tr>
                                    <td>{{ $claim->member?->full_name ?? 'Unknown member' }}</td>
                                    <td class="code">{{ $claim->or_no ?: '—' }}</td>
                                    <td class="num amount">&#8369;{{ number_format($claim->or_amount, 2) }}</td>
                                    <td><x-claim-status :status="$claim->status" /></td>
                                    <td>
                                        <div class="row-actions">
                                            @if ($claim->member)
                                                <a href="{{ route('members.show', $claim->member) }}#claims" class="btn btn-info">
                                                    @if (in_array($claim->status, ['submitted', 'under_review'], true)) Review claim @else Open for payment @endif
                                                </a>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="empty-state">
                    <h3>Nothing waiting for you</h3>
                    <p>There are no claims that need your action right now.</p>
                </div>
            @endif
        </div>
    @endif

    <div class="card">
        <div class="card-head">
            <div>
                <h2>Fund summary</h2>
            </div>
        </div>
        <div class="summary-strip is-4">
            <div class="summary-item is-primary">
                <span class="summary-label">Active members</span>
                <span class="summary-value ledger">{{ number_format($activeMemberCount) }}</span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Active employees</span>
                <span class="summary-value ledger">{{ number_format($employeeCount) }}</span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Active agents</span>
                <span class="summary-value ledger">{{ number_format($agentCount) }}</span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Benefit periods in effect today</span>
                <span class="summary-value ledger">{{ number_format($activeBenefitPeriodCount) }}</span>
            </div>
        </div>
        <p class="strip-caption">
            {{ number_format($inactiveMemberCount) }} inactive member(s) are hidden from the Members list by default
            &middot; {{ number_format($reimbursementCount) }} reimbursement(s) filed (all time).
        </p>
    </div>

    @if (auth()->user()->hasAnyRole(['administrator', 'claims_staff', 'finance_staff', 'records_staff']))
        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Find a member</h2>
                </div>
            </div>
            <form method="GET" action="{{ route('members.index') }}" class="toolbar">
                <div class="field field-grow">
                    <label for="dashboard-search" class="sr-only">Search members</label>
                    <input type="text" id="dashboard-search" name="search" placeholder="Search by name or member code&hellip;" autofocus>
                </div>
                <button type="submit" class="btn btn-primary">Search members</button>
            </form>
        </div>
    @endif

    @if (auth()->user()->isAdmin())
        <div class="card">
            <div class="card-head">
                <div>
                    <h2>Recent activity</h2>
                </div>
                <div class="row-actions">
                    <a href="{{ route('data-quality.index') }}" class="btn btn-quiet">Check data quality</a>
                    <a href="{{ route('activity.index') }}" class="btn btn-ghost">View full activity log</a>
                </div>
            </div>
            @if ($recentActivity->isEmpty())
                <div class="empty-state"><p>No activity has been recorded yet.</p></div>
            @else
                <div class="table-scroll">
                    <table>
                        <thead><tr><th>When</th><th>Who</th><th>What happened</th></tr></thead>
                        <tbody>
                            @foreach ($recentActivity as $activity)
                                <tr>
                                    <td class="log-when">{{ $activity->created_at->format('M d, Y g:i A') }}</td>
                                    <td>{{ $activity->causer?->name ?? 'System' }}</td>
                                    <td>{{ ucfirst((string) $activity->description) }}@if ($activity->log_name) <span class="hint">&middot; {{ ucfirst($activity->log_name) }}</span>@endif</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
@endsection
