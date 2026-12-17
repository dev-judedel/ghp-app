@extends('layouts.app')

@section('title', 'Adjust GHP Amount')

@section('content')
    <div class="back-link"><a href="{{ route('members.show', $member) }}">&larr; Back to {{ $member->full_name }}</a></div>
    <div class="page-intro">
        <span class="eyebrow">{{ $member->code }} &middot; Finance</span>
        <h2>Adjust GHP amount</h2>
        <p>This manual override remains in effect until an Administrator reverts the member to the automatic amount.</p>
    </div>

    <div class="card">
        <p>Current GHP amount: <strong>&#8369;{{ number_format($member->ghp_amount, 2) }}</strong> ({{ $member->ghp_amount_is_manual ? 'manual override' : 'automatic, based on dependents' }}).</p>
    </div>

    <form method="POST" action="{{ route('members.amount-adjustments.store', $member) }}" data-loading-state data-loading-text="Saving...">
        @csrf
        <x-form-errors />
        <section class="card form-section">
            <h3 class="form-section-title">Adjustment details</h3>
            <div class="field">
                <label for="new_amount">New GHP amount</label>
                <input type="number" id="new_amount" name="new_amount" value="{{ old('new_amount') }}" step="0.01" min="0" required @if ($errors->has('new_amount')) aria-invalid="true" @endif>
                <p class="hint">This replaces the automatic 3,600/4,200 calculation and will not be recalculated when dependents change.</p>
                <x-field-error name="new_amount" />
            </div>
            <div class="field">
                <label for="reason">Reason</label>
                <textarea id="reason" name="reason" rows="4" required @if ($errors->has('reason')) aria-invalid="true" @endif>{{ old('reason') }}</textarea>
                <x-field-error name="reason" />
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="request_reference">Reference (optional)</label>
                    <input type="text" id="request_reference" name="request_reference" value="{{ old('request_reference') }}" @if ($errors->has('request_reference')) aria-invalid="true" @endif>
                    <x-field-error name="request_reference" />
                </div>
                <div class="field">
                    <label for="requested_at">Date (optional)</label>
                    <input type="date" id="requested_at" name="requested_at" value="{{ old('requested_at', now()->toDateString()) }}" @if ($errors->has('requested_at')) aria-invalid="true" @endif>
                    <x-field-error name="requested_at" />
                </div>
            </div>
        </section>
        <div class="form-actions">
            <a href="{{ route('members.show', $member) }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Save adjustment</button>
        </div>
    </form>
@endsection
