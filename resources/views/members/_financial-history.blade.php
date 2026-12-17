{{--
    Financial history for the Member Profile. READ-ONLY: everything shown is derived
    from existing records by App\Services\MemberFinancialHistory (nothing is stored).
    Expects $financialHistory = ['has_history', 'summary', 'groups'].

    Layout: one summary strip (money in -> used -> paid out -> remaining), then one
    collapsible section per coverage year. Each transaction is a single scannable row
    (date, type + short description, status, amount + running balance); the full
    explanation opens underneath the row. Styles live in public/css/app.css (.fh-*,
    .summary-strip).
--}}
@php
    $fh = $financialHistory;
    $s = $fh['summary'];
    $peso = fn ($value) => '₱'.number_format((float) $value, 2);
    $ex = $s['excluded'];
@endphp

<div class="card" id="financial-history">
    <div class="card-head">
        <div>
            <span class="eyebrow">Money in, money out, what remains</span>
            <h2>Financial history</h2>
        </div>
    </div>

    @if (! $fh['has_history'])
        <div class="empty-state">
            <h3>No financial history yet</h3>
            <p>No benefit period, claim, payment or amount adjustment has been recorded for this member.</p>
        </div>
    @else
        <div class="summary-strip is-4 fh-summary">
            <div class="summary-item">
                <span class="summary-label" title="Monthly accruals and carry-forward across all coverage years">Benefit credited</span>
                <span class="summary-value amount ledger">{{ $peso($s['credited']['total']) }}</span>
            </div>

            <div class="summary-item">
                <span class="summary-label" title="Claims counted against the fund, across all coverage years">Total used</span>
                <span class="summary-value amount ledger">{{ $peso($s['used']['total']) }}</span>
            </div>

            <div class="summary-item">
                <span class="summary-label" title="Cash already paid out to the member for approved claims">Paid out</span>
                <span class="summary-value amount ledger">{{ $peso($s['used']['paid_out']) }}</span>
            </div>

            <div class="summary-item is-primary">
                <span class="summary-label">Current balance</span>
                @if ($s['balance']['available'] !== null)
                    <span class="summary-value amount ledger">{{ $peso($s['balance']['available']) }}</span>
                @else
                    <span class="summary-value amount ledger">—</span>
                @endif
            </div>
        </div>

        <p class="fh-caption">
            @if ($s['balance']['available'] !== null)
                Balance is for the {{ $s['balance']['is_current'] ? 'current' : 'latest' }} coverage year ({{ $s['balance']['period_label'] }}), allowance {{ $peso($s['balance']['allowance']) }}.
            @else
                No benefit period has been generated yet.
            @endif
            {{ $peso($s['used']['pending']) }} is awaiting payment or review.
        </p>

        @foreach ($fh['groups'] as $group)
            <details class="fh-group" @if ($loop->first) open @endif id="fh-{{ $group['key'] }}">
                <summary>
                    <span class="fh-group-title">{{ $group['is_period'] ? 'Coverage year '.$group['label'] : $group['label'] }}</span>
                    @if ($group['status'])
                        <span class="badge {{ $group['status_class'] }}">{{ $group['status'] }}</span>
                    @endif
                    @if ($group['is_period'])
                        <span class="fh-group-balance"><span class="amount ledger">{{ $peso($group['available']) }}</span> available</span>
                    @endif
                </summary>

                <div class="fh-body">
                    @if ($group['is_period'])
                        <p class="fh-period-line">Yearly allowance {{ $peso($group['allowance']) }} &middot; Used {{ $peso($group['used']) }}</p>
                    @endif

                    @if ($group['is_period'] && ! $group['balanced'])
                        <p class="fh-notice" role="note">
                            The stored balance for this period is {{ $peso($group['available']) }}, but the itemised lines below add up to {{ $peso($group['recomputed']) }}.
                            This can happen when the nightly job has not refreshed the period since a new month began, for claims filed after the year ended,
                            or for values imported from the legacy system. The stored balance is the one the system currently uses.
                        </p>
                    @endif
                    @if ($group['uncovered'] > 0)
                        <p class="fh-notice" role="note">
                            {{ $peso($group['uncovered']) }} of the claims in this period exceeded the fund. The claims are recorded in full, but only {{ $peso($group['used']) }} counts as used.
                        </p>
                    @endif

                    @if ($group['entries'] === [])
                        <p class="fh-empty">No transactions recorded for this coverage year.</p>
                    @else
                        <ol class="fh-list">
                            @foreach ($group['entries'] as $entry)
                                <li class="fh-item {{ $entry['muted_row'] ? 'is-muted' : '' }}">
                                    <details class="fh-entry">
                                        <summary>
                                            <span class="fh-date"><span class="fh-caret" aria-hidden="true"></span>{{ $entry['date']->format('M d, Y') }}</span>
                                            <span class="fh-main">
                                                <span class="fh-type">{{ $entry['type_label'] }}</span>
                                                <span class="fh-desc">{{ $entry['summary'] }}</span>
                                            </span>
                                            <span class="fh-status">
                                                {{-- Only claims and payments carry a status badge; accruals and adjustments are always simply applied. --}}
                                                @if ($entry['claim_status'])
                                                    <x-claim-status :status="$entry['claim_status']" />
                                                @elseif ($entry['kind'] === 'payment')
                                                    <span class="badge {{ $entry['status_class'] }}">{{ $entry['status_label'] }}</span>
                                                @endif
                                            </span>
                                            <span class="fh-money">
                                                <span class="fh-amt fh-{{ $entry['tone'] }} {{ $entry['struck'] ? 'fh-struck' : '' }}">{{ $entry['sign'] }}{{ $peso($entry['amount']) }}</span>
                                                @if ($entry['balance'] !== null)
                                                    <span class="fh-bal">Balance {{ $peso($entry['balance']) }}</span>
                                                @endif
                                            </span>
                                        </summary>

                                        <div class="fh-detail">
                                            <p>{{ $entry['description'] }}</p>
                                            <p class="fh-effect">{{ $entry['effect'] }}</p>
                                        </div>
                                    </details>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </details>
        @endforeach

        <details class="fh-help">
            <summary>How to read this history</summary>
            <p>
                Select a transaction to see its full explanation. Payments are cash paid out and never change the benefit balance, because the claim already counted when it was submitted.
                Employee GHP contributions are deducted through payroll and are not tracked here.
            </p>
            <p>
                Not counted toward the benefit balance:
                {{ $ex['voided'] }} voided, {{ $ex['rejected'] }} rejected and {{ $ex['draft'] }} draft claim(s) are listed but never reduce the fund.
                The balance on each line is the running total for that coverage year and is never shown below {{ $peso(0) }}.
            </p>
        </details>
    @endif
</div>
