@extends('layouts.app')

@section('title', 'Member')

@php
    $hasDependentErrors = $errors->any() && ($errors->has('name') || $errors->has('relation'));
    $hasVoidErrors = $errors->any() && $errors->has('reason');
    $canClaims = auth()->user()->canManageClaims();
    $canFinance = auth()->user()->canManageFinances();
    $isAdmin = auth()->user()->isAdmin();
@endphp

@section('content')
    <div class="back-link">
        <a href="{{ route('members.index') }}">&larr; Back to members</a>
    </div>

    <div class="card member-header has-menu">
        <div class="member-title">
            <div class="member-identity">
                @php
                    $initials = mb_strtoupper(mb_substr((string) $member->first_name, 0, 1).mb_substr((string) $member->last_name, 0, 1));
                @endphp
                <span class="member-avatar" aria-hidden="true">{{ $initials !== '' ? $initials : '?' }}</span>
                <div>
                    <h2 class="member-name">{{ $member->full_name }}</h2>
                    <div class="member-meta">
                        <span class="member-code code" title="Member code">{{ $member->code }}</span>
                        <span class="badge {{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'badge-agent' : 'badge-employee' }}">
                            {{ $member->member_type === \App\Models\Member::MEMBER_TYPE_AGENT ? 'Agent' : 'Employee' }}
                        </span>
                        <span class="badge {{ $member->is_active ? 'badge-ok' : 'badge-warn' }}">
                            {{ $member->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </div>
            </div>
            <div class="row-actions">
                <a href="{{ route('members.mdr', $member) }}" class="btn btn-ghost" target="_blank">Print MDR</a>
                @if (auth()->user()->canManageMemberRecords())
                    <a href="{{ route('members.edit', $member) }}" class="btn btn-primary" title="Change this member's personal details, division or department">Edit member</a>
                @endif
                @if ($isAdmin)
                    <details class="more-menu">
                        <summary class="btn btn-ghost" aria-label="More member actions">More</summary>
                        <div class="more-menu-panel">
                            @if ($member->is_active)
                                <button type="button" class="menu-item is-danger" onclick="deactivateMemberModal.showModal()" title="Mark this member as no longer active (requires a resignation date)">Deactivate member</button>
                            @else
                                <form method="POST" action="{{ route('members.update-status', $member) }}" onsubmit="return confirm(@json("Reactivate {$member->full_name}? Their resignation date will be cleared."));">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="menu-item" title="Make this member active again">Reactivate member</button>
                                </form>
                            @endif
                        </div>
                    </details>
                @endif
            </div>
        </div>

        <dl class="detail-list">
            <div><dt>Email</dt><dd>{{ $member->email }}</dd></div>
            <div><dt>Birthdate</dt><dd>{{ optional($member->birthdate)->format('M d, Y') ?? '—' }} @if($member->age) ({{ $member->age }} yrs) @endif</dd></div>
            <div><dt>Civil status</dt><dd>{{ $member->civil_status === 1 ? 'Married' : 'Single' }}</dd></div>
            <div><dt>Division</dt><dd>{{ $member->division->name ?? '—' }}</dd></div>
            <div><dt>Department</dt><dd>{{ $member->department->name ?? '—' }}</dd></div>
            <div><dt>Deduction start</dt><dd>{{ optional($member->deduction_start_date)->format('M d, Y') ?? '—' }}</dd></div>
            @if ($member->old_code)
                <div><dt>Old code</dt><dd class="code">{{ $member->old_code }}</dd></div>
            @endif
            @if (! $member->is_active && $member->resignation_date)
                <div><dt>Resignation date</dt><dd>{{ $member->resignation_date->format('F d, Y') }}</dd></div>
            @endif
            @if ($member->address)
                <div class="detail-wide"><dt>Address</dt><dd>{{ $member->address }}</dd></div>
            @endif
        </dl>
    </div>

    <nav class="jump-nav" aria-label="Sections on this page">
        <span>Jump to:</span>
        <a href="#benefit-balance">Benefit balance</a>
        <a href="#financial-history">Financial history</a>
        <a href="#dependents">Dependents</a>
        <a href="#benefit-periods">Benefit periods</a>
        <a href="#claims">Reimbursements</a>
    </nav>

    <div class="card has-menu">
        <div class="card-head">
            <div>
                <span class="eyebrow">Current coverage year</span>
                <h2 id="benefit-balance">Benefit balance</h2>
            </div>
            <div class="row-actions">
                @if ($canFinance && $member->ghp_amount_is_manual)
                    <span class="badge badge-agent">Manual override</span>
                @endif
                @if ($currentBenefitPeriodGenerated)
                    <span class="hint">Already Generated</span>
                @elseif ($isAdmin)
                    <form method="POST" action="{{ route('members.generate-benefit-period', $member) }}" onsubmit="if (!confirm('Generate this year\'s benefit period?')) return false; const button = this.querySelector('[type=submit]'); button.disabled = true; button.textContent = 'Generating...'; return true;">
                        @csrf
                        <button type="submit" class="btn btn-primary">Generate Benefit Period</button>
                    </form>
                @endif
                @if ($canFinance)
                    <details class="more-menu">
                        <summary class="btn btn-ghost" aria-label="More benefit actions">More</summary>
                        <div class="more-menu-panel">
                            <a href="{{ route('members.amount-adjustments.create', $member) }}" class="menu-item">Adjust GHP amount</a>
                            @if ($member->ghp_amount_is_manual && $isAdmin)
                                <form method="POST" action="{{ route('members.amount-adjustments.revert-to-automatic', $member) }}" onsubmit="return confirm(@json("Revert {$member->code} to the automatic GHP amount based on current dependents?"));">
                                    @csrf
                                    <button type="submit" class="menu-item">Revert to automatic</button>
                                </form>
                            @endif
                        </div>
                    </details>
                @endif
            </div>
        </div>

        @if ($currentBenefitPeriod)
            <div class="summary-strip">
                <div class="summary-item">
                    <span class="summary-label">GHP amount</span>
                    <span class="summary-value amount ledger">&#8369;{{ number_format($currentBenefitPeriod->ghp_amount, 2) }}</span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Used</span>
                    <span class="summary-value amount ledger">&#8369;{{ number_format($currentBenefitPeriod->ghp_used, 2) }}</span>
                </div>
                <div class="summary-item is-primary">
                    <span class="summary-label">Available</span>
                    <span class="summary-value amount ledger">&#8369;{{ number_format($currentBenefitPeriod->ghp_available, 2) }}</span>
                </div>
            </div>
            <p class="strip-caption">
                Coverage period:
                <button type="button" class="benefit-period-trigger" onclick="openBenefitPeriod({{ json_encode([
                    'label' => $currentBenefitPeriod->from_date->format('M d, Y').' - '.$currentBenefitPeriod->to_date->format('M d, Y'),
                    'from' => $currentBenefitPeriod->from_date->format('F d, Y'),
                    'to' => $currentBenefitPeriod->to_date->format('F d, Y'),
                    'status' => today()->lt($currentBenefitPeriod->from_date) ? 'Upcoming' : (today()->gt($currentBenefitPeriod->to_date) ? 'Completed/Expired' : 'Active'),
                    'amount' => number_format($currentBenefitPeriod->ghp_amount, 2),
                    'used' => number_format($currentBenefitPeriod->ghp_used, 2),
                    'available' => number_format($currentBenefitPeriod->ghp_available, 2),
                    'printUrl' => route('members.benefit-periods.receipt', [$member, $currentBenefitPeriod, 'print' => 1]),
                    'pdfUrl' => route('members.benefit-periods.receipt.pdf', [$member, $currentBenefitPeriod]),
                ]) }})">{{ $currentBenefitPeriod->from_date->format('M d, Y') }} &ndash; {{ $currentBenefitPeriod->to_date->format('M d, Y') }}</button>
                &middot; select it for details and the receipt.
            </p>
        @else
            <div class="empty-state">
                <h3>No benefit period on record</h3>
                <p>This member has no imported or generated coverage period yet.</p>
            </div>
        @endif
    </div>

    @include('members._financial-history', ['financialHistory' => $financialHistory])

    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">{{ $member->dependents->count() }} on file</span>
                <h2 id="dependents">Dependents</h2>
            </div>
            @if ($canClaims)
                <button type="button" class="btn btn-primary" onclick="openAddDependent()">+ Add dependent</button>
            @endif
        </div>

        @if ($member->dependents->isEmpty())
            <div class="empty-state"><p>No dependents on file.</p></div>
        @else
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th><th>Relation</th><th>Birthdate</th><th>Age</th><th>Eligible</th>
                            @if ($canClaims)
                                <th><span class="sr-only">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($member->dependents as $dependent)
                            <tr>
                                <td>{{ $dependent->name }}</td>
                                <td>{{ $dependent->relation }}</td>
                                <td>{{ optional($dependent->birthdate)->format('M d, Y') ?? '—' }}</td>
                                <td class="num ledger">{{ $dependent->age ?? '—' }}</td>
                                <td>
                                    <span class="badge {{ $dependent->is_eligible ? 'badge-ok' : 'badge-warn' }}">
                                        {{ $dependent->is_eligible ? 'Eligible' : 'Not eligible' }}
                                    </span>
                                </td>
                                @if ($canClaims)
                                    <td>
                                        <div class="row-actions">
                                            <button type="button" class="btn btn-quiet"
                                                onclick="openEditDependent({{ $dependent->id }}, {{ json_encode($dependent->name) }}, {{ json_encode($dependent->relation) }}, {{ json_encode(optional($dependent->birthdate)->toDateString()) }})">
                                                Edit
                                            </button>
                                            @if ($isAdmin)
                                                <form method="POST" action="{{ route('members.dependents.destroy', [$member, $dependent]) }}" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ "Remove {$dependent->name} as a dependent?" }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-quiet is-danger">Remove</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Coverage year history</span>
                <h2 id="benefit-periods">Benefit periods</h2>
            </div>
        </div>

        @if ($member->benefitPeriods->isEmpty())
            <div class="empty-state"><p>No benefit period history.</p></div>
        @else
            <p class="help-text">Select a benefit period to see its details and receipt.</p>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr><th>Coverage period</th><th>Status</th><th class="num">GHP amount</th><th class="num">Used</th><th class="num">Available</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($member->benefitPeriods as $period)
                            @php
                                $periodStatus = today()->lt($period->from_date) ? 'Upcoming' : (today()->gt($period->to_date) ? 'Completed/Expired' : 'Active');
                            @endphp
                            <tr class="row-link" onclick="openBenefitPeriod(JSON.parse(this.dataset.period))" data-period="{{ json_encode([
                                        'label' => $period->from_date->format('M Y').' - '.$period->to_date->format('M Y'),
                                        'from' => $period->from_date->format('F d, Y'),
                                        'to' => $period->to_date->format('F d, Y'),
                                        'status' => $periodStatus,
                                        'amount' => number_format($period->ghp_amount, 2),
                                        'used' => number_format($period->ghp_used, 2),
                                        'available' => number_format($period->ghp_available, 2),
                                        'printUrl' => route('members.benefit-periods.receipt', [$member, $period, 'print' => 1]),
                                        'pdfUrl' => route('members.benefit-periods.receipt.pdf', [$member, $period]),
                                    ]) }}">
                                <td><button type="button" class="benefit-period-trigger">{{ $period->from_date->format('M d, Y') }} &ndash; {{ $period->to_date->format('M d, Y') }}</button></td>
                                <td><span class="badge {{ $periodStatus === 'Active' ? 'badge-ok' : ($periodStatus === 'Upcoming' ? 'badge-info' : 'badge-warn') }}">{{ $periodStatus }}</span></td>
                                <td class="num amount">&#8369;{{ number_format($period->ghp_amount, 2) }}</td>
                                <td class="num amount">&#8369;{{ number_format($period->ghp_used, 2) }}</td>
                                <td class="num amount">&#8369;{{ number_format($period->ghp_available, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <dialog id="benefitPeriodModal" class="modal benefit-period-modal">
        <div class="modal-head">
            <div>
                <span class="eyebrow">Benefits period</span>
                <h2 id="benefitPeriodLabel">Period details</h2>
            </div>
            <button type="button" class="modal-close" onclick="document.getElementById('benefitPeriodModal').close()" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <div class="benefit-period-status-row">
                <span class="label">Status</span>
                <span id="benefitPeriodStatus" class="badge"></span>
            </div>

            <h3 class="benefit-period-section-title">Period details</h3>
            <dl class="benefit-period-details">
                <div><dt>Start date</dt><dd id="benefitPeriodFrom"></dd></div>
                <div><dt>End date</dt><dd id="benefitPeriodTo"></dd></div>
            </dl>

            <h3 class="benefit-period-section-title">Period summary</h3>
            <dl class="benefit-period-details benefit-period-details--summary">
                <div><dt>Total benefit limit</dt><dd>&#8369;<span id="benefitPeriodAmount"></span></dd></div>
                <div><dt>Benefits used</dt><dd>&#8369;<span id="benefitPeriodUsed"></span></dd></div>
                <div><dt>Benefits available</dt><dd>&#8369;<span id="benefitPeriodAvailable"></span></dd></div>
            </dl>
        </div>
        <div class="modal-foot">
            <span class="hint">Member: {{ $member->full_name }}</span>
            <a id="benefitPeriodPrint" href="#" target="_blank" rel="noopener" class="btn btn-ghost">Print Receipt</a>
            <a id="benefitPeriodPdf" href="#" class="btn btn-ghost">Download PDF</a>
            <button type="button" class="btn btn-primary" onclick="document.getElementById('benefitPeriodModal').close()">Close</button>
        </div>
    </dialog>

    <script>
        function openBenefitPeriod(period) {
            document.getElementById('benefitPeriodLabel').textContent = period.label;
            document.getElementById('benefitPeriodFrom').textContent = period.from;
            document.getElementById('benefitPeriodTo').textContent = period.to;
            document.getElementById('benefitPeriodAmount').textContent = period.amount;
            document.getElementById('benefitPeriodUsed').textContent = period.used;
            document.getElementById('benefitPeriodAvailable').textContent = period.available;
            document.getElementById('benefitPeriodPrint').href = period.printUrl;
            document.getElementById('benefitPeriodPdf').href = period.pdfUrl;

            const status = document.getElementById('benefitPeriodStatus');
            status.textContent = period.status;
            status.className = 'badge ' + (period.status === 'Active' ? 'badge-ok' : period.status === 'Upcoming' ? 'badge-info' : 'badge-warn');
            document.getElementById('benefitPeriodModal').showModal();
        }
    </script>

    @php $showClaimActions = $canClaims || $canFinance; @endphp
    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">Recent claims</span>
                <h2 id="claims">Reimbursements (Claims)</h2>
            </div>
            @if ($canClaims)
                <a href="{{ route('members.reimbursements.create', $member) }}" class="btn btn-primary" title="Record a new hospital reimbursement claim for this member">+ File reimbursement</a>
            @endif
        </div>

        @if ($reimbursements->isEmpty())
            <div class="empty-state">
                <p>No reimbursements on file.</p>
                @if ($canClaims)
                    <p class="hint">Use "File reimbursement" to record this member's first claim.</p>
                @endif
            </div>
        @else
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>OR date</th><th>OR no.</th><th>Hospital</th><th class="num">Amount</th><th>Claim status</th>
                            @if ($showClaimActions)
                                <th><span class="sr-only">Actions</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reimbursements as $reimbursement)
                            @php
                                $claimStatus = $reimbursement->status;
                                $nextStep = [
                                    'draft' => 'Next: submit the claim for review. It does not count against the fund until submitted.',
                                    'submitted' => 'Next: start the review.',
                                    'under_review' => 'Next: approve or reject the claim.',
                                    'approved' => 'Next: Finance Staff record the payment.',
                                    'for_payment' => 'Next: Finance Staff record the payment.',
                                    'rejected' => 'Next: correct the claim, then resubmit. It does not count against the fund while rejected.',
                                ][$claimStatus] ?? null;
                            @endphp
                            <tr class="{{ $reimbursement->is_voided ? 'is-voided' : '' }}">
                                <td>{{ $reimbursement->or_date->format('M d, Y') }}</td>
                                <td class="code">
                                    {{ $reimbursement->or_no ?: '—' }}
                                    @if ($reimbursement->is_voided)
                                        <x-claim-status status="voided" />
                                    @endif
                                </td>
                                <td>{{ $reimbursement->hospital_name ?: '—' }}</td>
                                <td class="num amount">&#8369;{{ number_format($reimbursement->or_amount, 2) }}</td>
                                <td>
                                    @if ($claimStatus)
                                        <x-claim-status :status="$claimStatus" />
                                        {{-- The badge tooltip explains each status; the next step is kept for screen readers. --}}
                                        @if ($nextStep && ! $reimbursement->is_voided)
                                            <span class="sr-only">{{ $nextStep }}</span>
                                        @endif
                                    @else
                                        &mdash;
                                    @endif
                                    @if ($claimStatus === 'rejected' && $reimbursement->reject_reason)
                                        <div class="hint">Reason: {{ $reimbursement->reject_reason }}</div>
                                    @endif
                                    @if ($claimStatus === 'paid' && $reimbursement->payment)
                                        <div class="hint">&#8369;{{ number_format($reimbursement->payment->amount, 2) }} paid {{ $reimbursement->payment->payment_date->format('M d, Y') }} &middot; {{ ucwords(str_replace(['_', '-'], ' ', $reimbursement->payment->payment_method)) }}@if ($reimbursement->payment->check_number || $reimbursement->payment->payment_reference) &middot; {{ $reimbursement->payment->check_number ?: $reimbursement->payment->payment_reference }}@endif</div>
                                    @endif
                                </td>
                                @if ($showClaimActions)
                                    <td>
                                        <div class="row-actions">
                                            @php
                                                $primaryAction = null;
                                                $secondaryActions = [];

                                                if ($canClaims && ! $reimbursement->is_voided) {
                                                    if (in_array($claimStatus, ['draft', 'rejected'], true)) {
                                                        $primaryAction = [
                                                            'label' => $claimStatus === 'rejected' ? 'Resubmit' : 'Submit claim',
                                                            'form' => route('members.reimbursements.submit', [$member, $reimbursement]),
                                                            'method' => 'POST',
                                                            'class' => 'btn btn-ghost',
                                                        ];
                                                    } elseif ($claimStatus === 'submitted') {
                                                        $primaryAction = [
                                                            'label' => 'Start review',
                                                            'form' => route('members.reimbursements.review', [$member, $reimbursement]),
                                                            'method' => 'POST',
                                                            'class' => 'btn btn-ghost',
                                                        ];
                                                    } elseif ($claimStatus === 'under_review') {
                                                        $primaryAction = [
                                                            'label' => 'Approve claim',
                                                            'form' => route('members.reimbursements.approve', [$member, $reimbursement]),
                                                            'method' => 'POST',
                                                            'class' => 'btn btn-primary',
                                                            'confirm' => 'Approve this claim for ₱'.number_format($reimbursement->or_amount, 2).'? Finance Staff will then be able to pay it.',
                                                        ];
                                                        $secondaryActions[] = [
                                                            'label' => 'Reject claim',
                                                            'type' => 'button',
                                                            'handler' => 'openRejectReimbursement',
                                                            'argument' => $reimbursement->or_no ?: $reimbursement->or_date->format('M d, Y'),
                                                            'class' => 'btn btn-quiet is-danger',
                                                        ];
                                                    }
                                                }

                                                if ($canFinance && ! $reimbursement->is_voided) {
                                                    if ($claimStatus === 'approved') {
                                                        $secondaryActions[] = [
                                                            'label' => 'Queue for payment',
                                                            'form' => route('members.reimbursements.for-payment', [$member, $reimbursement]),
                                                            'method' => 'POST',
                                                            'class' => 'btn btn-quiet',
                                                        ];
                                                    }
                                                    if (in_array($claimStatus, ['approved', 'for_payment'], true)) {
                                                        $secondaryActions[] = [
                                                            'label' => 'Record payment',
                                                            'href' => route('members.payments.create', [$member, $reimbursement]),
                                                            'class' => 'btn btn-quiet',
                                                        ];
                                                    }
                                                }

                                                if ($canClaims) {
                                                    if ($reimbursement->is_voided) {
                                                        if ($isAdmin) {
                                                            $secondaryActions[] = [
                                                                'label' => 'Unvoid',
                                                                'form' => route('members.reimbursements.unvoid', [$member, $reimbursement]),
                                                                'method' => 'POST',
                                                                'class' => 'btn btn-quiet',
                                                                'confirm' => 'Un-void this reimbursement? It will count against the GHP fund again.',
                                                            ];
                                                        }
                                                    } else {
                                                        $secondaryActions[] = [
                                                            'label' => 'Edit',
                                                            'href' => route('members.reimbursements.edit', [$member, $reimbursement]),
                                                            'class' => 'btn btn-quiet',
                                                        ];
                                                        $secondaryActions[] = [
                                                            'label' => 'Void',
                                                            'type' => 'button',
                                                            'handler' => 'openVoidReimbursement',
                                                            'argument' => $reimbursement->or_no ?: $reimbursement->or_date->format('M d, Y'),
                                                            'class' => 'btn btn-quiet is-danger',
                                                        ];
                                                    }
                                                }
                                            @endphp

                                            @if ($primaryAction)
                                                @if (($primaryAction['method'] ?? null) === 'POST')
                                                    <form method="POST" action="{{ $primaryAction['form'] }}" @if (! empty($primaryAction['confirm'])) onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ $primaryAction['confirm'] }}" @endif>
                                                        @csrf
                                                        <button type="submit" class="{{ $primaryAction['class'] }}" title="{{ $primaryAction['label'] }}">{{ $primaryAction['label'] }}</button>
                                                    </form>
                                                @else
                                                    <a href="{{ $primaryAction['href'] }}" class="{{ $primaryAction['class'] }}">{{ $primaryAction['label'] }}</a>
                                                @endif
                                            @endif

                                            @if (! empty($secondaryActions))
                                                @foreach ($secondaryActions as $action)
                                                    @if (($action['type'] ?? 'link') === 'button')
                                                        <button type="button" class="{{ $action['class'] ?? 'btn btn-quiet' }}"
                                                            onclick="{{ $action['handler'] }}({{ $reimbursement->id }}, this.dataset.label)"
                                                            data-label="{{ $action['argument'] }}">{{ $action['label'] }}</button>
                                                    @elseif (! empty($action['form']))
                                                        <form method="POST" action="{{ $action['form'] }}" @if (! empty($action['confirm'])) onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ $action['confirm'] }}" @endif>
                                                            @csrf
                                                            <button type="submit" class="{{ $action['class'] ?? 'btn btn-quiet' }}">{{ $action['label'] }}</button>
                                                        </form>
                                                    @else
                                                        <a href="{{ $action['href'] }}" class="{{ $action['class'] ?? 'btn btn-quiet' }}">{{ $action['label'] }}</a>
                                                    @endif
                                                @endforeach
                                            @endif
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($reimbursements->hasPages())
                <div class="pagination-wrap">
                    {{ $reimbursements->links() }}
                </div>
            @endif
        @endif
    </div>

    @if ($member->amountAdjustments->isNotEmpty())
        <details class="card card-collapse">
            <summary>
                <div>
                    <span class="eyebrow">{{ $member->amountAdjustments->count() }} on record</span>
                    <h2>Amount adjustment history</h2>
                </div>
            </summary>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr><th>Date</th><th class="num">Old amount</th><th class="num">New amount</th><th>Reason</th><th>Reference</th><th>Recorded by</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($member->amountAdjustments as $adjustment)
                            <tr>
                                <td>{{ optional($adjustment->requested_at)->format('M d, Y') ?? '—' }}</td>
                                <td class="num amount">&#8369;{{ number_format($adjustment->old_amount, 2) }}</td>
                                <td class="num amount">&#8369;{{ number_format($adjustment->new_amount, 2) }}</td>
                                <td>{{ $adjustment->reason }}</td>
                                <td>{{ $adjustment->request_reference ?? '—' }}</td>
                                <td>{{ $adjustment->recorded_by ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    @if ($activityFeed->isNotEmpty())
        <details class="card card-collapse">
            <summary>
                <div>
                    <span class="eyebrow">Last 30 changes</span>
                    <h2>Recent activity</h2>
                </div>
            </summary>
            <div class="table-scroll">
                <table>
                    <thead>
                        <tr><th style="width: 150px;">When</th><th style="width: 130px;">By</th><th>What changed</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($activityFeed as $activity)
                            <tr>
                                <td>{{ optional($activity->created_at)->format('M d, Y g:i A') ?? '—' }}</td>
                                <td>{{ $activity->causer->name ?? 'System' }}</td>
                                <td>
                                    <div>{{ $activity->description }}</div>
                                    <x-activity-changes :activity="$activity" />
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    @if ($canClaims)
        {{-- Reject reimbursement modal (a reason is required) --}}
        <dialog id="rejectReimbursementModal" class="modal">
            <form method="POST" id="rejectReimbursementForm">
                @csrf

                <div class="modal-head">
                    <h2>Reject reimbursement</h2>
                    <button type="button" class="modal-close" onclick="rejectReimbursementModal.close()" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body">
                    <p class="modal-note">Rejecting <strong id="rejectReimbursementLabel"></strong> records the reason below. The claim can be corrected and resubmitted afterwards.</p>

                    <div class="field field-flush">
                        <label for="reject_reason">Reason for rejection</label>
                        <textarea id="reject_reason" name="reason" rows="3" maxlength="255" required></textarea>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" onclick="rejectReimbursementModal.close()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject reimbursement</button>
                </div>
            </form>
        </dialog>

        {{-- Void reimbursement modal --}}
        <dialog id="voidReimbursementModal" class="modal">
            <form method="POST" id="voidReimbursementForm">
                @csrf

                <div class="modal-head">
                    <h2>Void reimbursement</h2>
                    <button type="button" class="modal-close" onclick="voidReimbursementModal.close()" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body">
                    @if ($hasVoidErrors)
                        <x-form-errors />
                    @endif

                    <p class="modal-note">Voiding <strong id="voidReimbursementLabel"></strong> keeps it on record but excludes it from the GHP fund's used/available balance. This can be undone later with "Unvoid".</p>

                    <div class="field field-flush">
                        <label for="void_reason">Reason for voiding</label>
                        <textarea id="void_reason" name="reason" rows="3" required>{{ old('reason') }}</textarea>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" onclick="voidReimbursementModal.close()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Void reimbursement</button>
                </div>
            </form>
        </dialog>

        <script>
            const reimbursementUpdateUrlBase = '{{ url('members/'.$member->id.'/reimbursements') }}';

            function openRejectReimbursement(id, label) {
                document.getElementById('rejectReimbursementLabel').textContent = label;
                document.getElementById('rejectReimbursementForm').action = reimbursementUpdateUrlBase + '/' + id + '/reject';
                document.getElementById('reject_reason').value = '';
                rejectReimbursementModal.showModal();
            }

            function openVoidReimbursement(id, label) {
                document.getElementById('voidReimbursementLabel').textContent = label;
                document.getElementById('voidReimbursementForm').action = reimbursementUpdateUrlBase + '/' + id + '/void';
                document.getElementById('void_reason').value = '';
                voidReimbursementModal.showModal();
            }

            @if ($hasVoidErrors)
                voidReimbursementModal.showModal();
            @endif
        </script>
    @endif

    {{-- Add/Edit dependent modal (shared) --}}
    @if ($canClaims)
        <dialog id="dependentModal" class="modal">
            <form method="POST" action="{{ route('members.dependents.store', $member) }}" id="dependentForm">
                @csrf
                <input type="hidden" name="_method" id="dependentFormMethod" value="POST">

                <div class="modal-head">
                    <h2 id="dependentModalTitle">Add dependent</h2>
                    <button type="button" class="modal-close" onclick="dependentModal.close()" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body">
                    @if ($hasDependentErrors)
                        <x-form-errors />
                    @endif

                    <div class="field">
                        <label for="dependent_name">Name</label>
                        <input type="text" id="dependent_name" name="name" value="{{ old('name') }}" required>
                    </div>

                    <div class="field">
                        <label for="dependent_relation">Relation</label>
                        <input type="text" id="dependent_relation" name="relation" value="{{ old('relation') }}" list="relation-options" required>
                        <datalist id="relation-options">
                            <option value="Spouse">
                            <option value="Son">
                            <option value="Daughter">
                            <option value="Child">
                        </datalist>
                        <p class="hint">"Son"/"Daughter"/"Child" are eligible only under 21. Spouse and other relations are always eligible.</p>
                    </div>

                    <div class="field field-flush">
                        <label for="dependent_birthdate">Birthdate</label>
                        <input type="date" id="dependent_birthdate" name="birthdate" value="{{ old('birthdate') }}">
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" onclick="dependentModal.close()">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="dependentFormSubmit">Save dependent</button>
                </div>
            </form>
        </dialog>

        <script>
            const dependentStoreUrl = '{{ route('members.dependents.store', $member) }}';
            const dependentUpdateUrlBase = '{{ url('members/'.$member->id.'/dependents') }}';

            function openAddDependent() {
                document.getElementById('dependentModalTitle').textContent = 'Add dependent';
                document.getElementById('dependentForm').action = dependentStoreUrl;
                document.getElementById('dependentFormMethod').value = 'POST';
                document.getElementById('dependentFormSubmit').textContent = 'Save dependent';
                document.getElementById('dependent_name').value = '';
                document.getElementById('dependent_relation').value = '';
                document.getElementById('dependent_birthdate').value = '';
                dependentModal.showModal();
            }

            function openEditDependent(id, name, relation, birthdate) {
                document.getElementById('dependentModalTitle').textContent = 'Edit dependent';
                document.getElementById('dependentForm').action = dependentUpdateUrlBase + '/' + id;
                document.getElementById('dependentFormMethod').value = 'PUT';
                document.getElementById('dependentFormSubmit').textContent = 'Update dependent';
                document.getElementById('dependent_name').value = name;
                document.getElementById('dependent_relation').value = relation;
                document.getElementById('dependent_birthdate').value = birthdate || '';
                dependentModal.showModal();
            }

            @if ($hasDependentErrors)
                dependentModal.showModal();
            @endif
        </script>
    @endif
    {{-- Deactivate member (Administrator only). The resignation date is required by the backend. --}}
    @if ($isAdmin && $member->is_active)
        <dialog id="deactivateMemberModal" class="modal">
            <form method="POST" action="{{ route('members.update-status', $member) }}">
                @csrf
                @method('PATCH')

                <div class="modal-head">
                    <h2>Deactivate {{ $member->full_name }}</h2>
                    <button type="button" class="modal-close" onclick="deactivateMemberModal.close()" aria-label="Close">&times;</button>
                </div>

                <div class="modal-body">
                    @if ($errors->has('resignation_date'))
                        <x-form-errors />
                    @endif
                    <p class="help-text">The member's record, claims and history are kept. They will no longer appear in the default Members list. You can reactivate them later.</p>
                    <div class="field field-flush">
                        <label for="resignation_date">Date the member resigned</label>
                        <input type="date" id="resignation_date" name="resignation_date" value="{{ old('resignation_date', now()->toDateString()) }}" required>
                    </div>
                </div>

                <div class="modal-foot">
                    <button type="button" class="btn btn-ghost" onclick="deactivateMemberModal.close()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Deactivate member</button>
                </div>
            </form>
        </dialog>

        @if ($errors->has('resignation_date'))
            <script>deactivateMemberModal.showModal();</script>
        @endif
    @endif
@endsection
