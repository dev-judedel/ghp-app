@extends('layouts.app')

@php($isEditing = $reimbursement !== null)

@section('title', $isEditing ? 'Edit Reimbursement' : 'File Reimbursement')

@section('content')
    <div class="back-link">
        <a href="{{ route('members.show', $member) }}">&larr; Back to {{ $member->full_name }}</a>
    </div>
    <div class="page-intro">
        <span class="eyebrow">{{ $member->code }} &middot; {{ $isEditing ? 'Claim record' : 'New claim' }}</span>
        <h2>{{ $isEditing ? 'Edit reimbursement' : 'File reimbursement' }}</h2>
        <p>{{ $isEditing ? 'Update the receipt details for this claim.' : 'Record an official receipt. New reimbursements are saved as drafts.' }}</p>
    </div>

    <div class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">{{ $member->full_name }}</span>
                <h3>Available benefit balance</h3>
            </div>
        </div>
        <div class="ledger-strip">
            <div class="ledger-row">
                <span class="label">Coverage period</span>
                <span class="amount ledger">{{ $balance['from']->format('M d, Y') }} &ndash; {{ $balance['to']->format('M d, Y') }}</span>
            </div>
            <div class="ledger-row total">
                <span class="label">Available balance</span>
                <span class="amount ledger">&#8369;{{ number_format($balance['available'], 2) }}</span>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ $isEditing ? route('members.reimbursements.update', [$member, $reimbursement]) : route('members.reimbursements.store', $member) }}" data-loading-state data-loading-text="{{ $isEditing ? 'Saving...' : 'Submitting...' }}">
        @csrf
        @if ($isEditing)
            @method('PUT')
        @endif
        <x-form-errors />

        <section class="card form-section">
            <h3 class="form-section-title">Receipt details</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="or_no">OR number</label>
                    <input type="text" id="or_no" name="or_no" value="{{ old('or_no', $reimbursement?->or_no) }}" @if ($errors->has('or_no')) aria-invalid="true" @endif>
                    <x-field-error name="or_no" />
                </div>
                <div class="field">
                    <label for="or_date">OR date</label>
                    <input type="date" id="or_date" name="or_date" value="{{ old('or_date', $reimbursement?->or_date?->toDateString() ?? now()->toDateString()) }}" required @if ($errors->has('or_date')) aria-invalid="true" @endif>
                    <x-field-error name="or_date" />
                </div>
            </div>
            <div class="field">
                <label for="or_amount">Amount</label>
                <input type="number" id="or_amount" name="or_amount" value="{{ old('or_amount', $reimbursement?->or_amount) }}" step="0.01" min="0.01" required @if ($errors->has('or_amount')) aria-invalid="true" @endif>
                <p class="hint">Available balance: &#8369;{{ number_format($balance['available'], 2) }}. An amount above the available balance is still recorded in full; only the covered amount counts against the fund after submission.</p>
                <x-field-error name="or_amount" />
            </div>
            <div class="field">
                <label for="hospital_name">Hospital / clinic</label>
                <input type="text" id="hospital_name" name="hospital_name" value="{{ old('hospital_name', $reimbursement?->hospital_name) }}" @if ($errors->has('hospital_name')) aria-invalid="true" @endif>
                <x-field-error name="hospital_name" />
            </div>
            <div class="field">
                <label for="description">Description</label>
                <input type="text" id="description" name="description" value="{{ old('description', $reimbursement?->description) }}" @if ($errors->has('description')) aria-invalid="true" @endif>
                <x-field-error name="description" />
            </div>
            <div class="field" style="margin-bottom: 0;">
                <label for="remarks">Remarks</label>
                <textarea id="remarks" name="remarks" rows="3" @if ($errors->has('remarks')) aria-invalid="true" @endif>{{ old('remarks', $reimbursement?->remarks) }}</textarea>
                <x-field-error name="remarks" />
            </div>
        </section>

        <div class="form-actions">
            <a href="{{ route('members.show', $member) }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">{{ $isEditing ? 'Save changes' : 'Record reimbursement' }}</button>
        </div>
    </form>
@endsection
