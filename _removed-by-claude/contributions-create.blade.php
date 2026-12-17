@extends('layouts.app')

@section('title', 'Record Contribution')

@section('content')
    <div class="back-link"><a href="{{ route('members.show', $member) }}">&larr; Back to {{ $member->full_name }}</a></div>
    <div class="page-intro">
        <span class="eyebrow">{{ $member->code }} &middot; Finance ledger</span>
        <h2>Record member contribution</h2>
        <p>Contribution ledger entries are append-only and cannot be edited or deleted after saving.</p>
    </div>

    <div class="card">
        <p><strong>{{ $member->full_name }}</strong></p>
        <p class="hint">The contribution will be linked to the benefit period covering its date, if one exists.</p>
    </div>

    <form method="POST" action="{{ route('members.contributions.store', $member) }}" data-loading-state data-loading-text="Submitting...">
        @csrf
        <x-form-errors />
        <section class="card form-section">
            <h3 class="form-section-title">Contribution details</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="amount">Amount</label>
                    <input type="number" id="amount" name="amount" step="0.01" min="0.01" value="{{ old('amount') }}" required @if ($errors->has('amount')) aria-invalid="true" @endif>
                    <x-field-error name="amount" />
                </div>
                <div class="field">
                    <label for="contribution_date">Contribution date</label>
                    <input type="date" id="contribution_date" name="contribution_date" max="{{ now()->toDateString() }}" value="{{ old('contribution_date', now()->toDateString()) }}" required @if ($errors->has('contribution_date')) aria-invalid="true" @endif>
                    <x-field-error name="contribution_date" />
                </div>
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="contribution_tier">Tier</label>
                    <select id="contribution_tier" name="contribution_tier" @if ($errors->has('contribution_tier')) aria-invalid="true" @endif>
                        <option value="">Automatic (currently {{ $suggestedTier }})</option>
                        <option value="75" @selected(old('contribution_tier') == 75)>75</option>
                        <option value="100" @selected(old('contribution_tier') == 100)>100</option>
                    </select>
                    <p class="hint">Automatic tier: 75 with no dependents, 100 with any.</p>
                    <x-field-error name="contribution_tier" />
                </div>
                <div class="field">
                    <label for="reference_no">Reference number (optional)</label>
                    <input type="text" id="reference_no" name="reference_no" maxlength="100" value="{{ old('reference_no') }}" @if ($errors->has('reference_no')) aria-invalid="true" @endif>
                    <x-field-error name="reference_no" />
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
            <button type="submit" class="btn btn-primary">Save contribution</button>
        </div>
    </form>
@endsection
