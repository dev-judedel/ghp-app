@extends('layouts.app')

@section('title', 'Record Payment')
@section('content')
    <div class="back-link"><a href="{{ route('members.show', $member) }}">&larr; Back to {{ $member->full_name }}</a></div>
    <div class="page-intro">
        <span class="eyebrow">{{ $member->code }} &middot; Finance</span>
        <h2>Record payment</h2>
        <p>Record the payment for this approved reimbursement. Each reimbursement can only be paid once.</p>
    </div>

    <div class="card">
        <div class="card-head">
            <div><span class="eyebrow">Reimbursement</span><h3>{{ $reimbursement->hospital_name ?: 'Claim' }}</h3></div>
            <x-claim-status :status="$reimbursement->status" />
        </div>
        <dl class="detail-list">
            <div><dt>Receipt</dt><dd>{{ $reimbursement->or_no ?: '—' }}</dd></div>
            <div><dt>Receipt date</dt><dd>{{ $reimbursement->or_date->format('M d, Y') }}</dd></div>
            <div><dt>Approved amount</dt><dd class="amount">&#8369;{{ number_format($reimbursement->or_amount, 2) }}</dd></div>
        </dl>
    </div>

    <form method="POST" action="{{ route('members.payments.store', [$member, $reimbursement]) }}" data-loading-state data-loading-text="Submitting...">
        @csrf
        <x-form-errors />
        <section class="card form-section">
            <h3 class="form-section-title">Payment details</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="amount">Amount paid</label>
                    <input type="number" id="amount" name="amount" step="0.01" min="0.01" max="{{ $reimbursement->or_amount }}" value="{{ old('amount', $reimbursement->or_amount) }}" required @if ($errors->has('amount')) aria-invalid="true" @endif>
                    <x-field-error name="amount" />
                </div>
                <div class="field">
                    <label for="payment_date">Payment date</label>
                    <input type="date" id="payment_date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" required @if ($errors->has('payment_date')) aria-invalid="true" @endif>
                    <x-field-error name="payment_date" />
                </div>
            </div>
            <div class="field">
                <label for="payment_method">Payment method</label>
                <select id="payment_method" name="payment_method" required @if ($errors->has('payment_method')) aria-invalid="true" @endif>
                    @foreach (['check' => 'Check', 'cash' => 'Cash', 'bank_transfer' => 'Bank transfer', 'gcash' => 'GCash'] as $methodValue => $methodLabel)
                        <option value="{{ $methodValue }}" @selected(old('payment_method', 'check') === $methodValue)>{{ $methodLabel }}</option>
                    @endforeach
                </select>
                <x-field-error name="payment_method" />
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="check_number">Check number (if check)</label>
                    <input type="text" id="check_number" name="check_number" maxlength="100" value="{{ old('check_number') }}" @if ($errors->has('check_number')) aria-invalid="true" @endif>
                    <x-field-error name="check_number" />
                </div>
                <div class="field">
                    <label for="payment_reference">Payment reference</label>
                    <input type="text" id="payment_reference" name="payment_reference" maxlength="100" value="{{ old('payment_reference') }}" @if ($errors->has('payment_reference')) aria-invalid="true" @endif>
                    <x-field-error name="payment_reference" />
                </div>
            </div>
            <div class="field" style="margin-bottom: 0;">
                <label for="remarks">Remarks (optional)</label>
                <textarea id="remarks" name="remarks" rows="3" maxlength="255" @if ($errors->has('remarks')) aria-invalid="true" @endif>{{ old('remarks') }}</textarea>
                <x-field-error name="remarks" />
            </div>
        </section>
        <div class="form-actions">
            <a href="{{ route('members.show', $member) }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Record payment</button>
        </div>
    </form>
@endsection
