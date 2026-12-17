@extends('layouts.app')

@section('title', 'Correct Benefit Period')

@section('content')
    <div class="back-link"><a href="{{ route('data-quality.index') }}">&larr; Back to Data Quality</a></div>
    <div class="page-intro">
        <span class="eyebrow">Administrator correction &middot; {{ $benefitPeriod->member->code }}</span>
        <h2>Correct benefit period</h2>
        <p>Update this stored historical record directly. The correction will not recalculate the benefit from the accrual rules.</p>
    </div>

    <div class="card">
        <p><strong>{{ $benefitPeriod->member->full_name }}</strong></p>
        <p class="hint">This manual correction is intended for damaged or implausible historical data.</p>
    </div>

    <form method="POST" action="{{ route('benefit-periods.update', $benefitPeriod) }}" data-loading-state data-loading-text="Saving...">
        @csrf
        @method('PUT')
        <x-form-errors />
        <section class="card form-section">
            <h3 class="form-section-title">Period record</h3>
            <div class="form-grid">
                <div class="field">
                    <label for="from_date">From date</label>
                    <input type="date" id="from_date" name="from_date" value="{{ old('from_date', $benefitPeriod->from_date->toDateString()) }}" required @if ($errors->has('from_date')) aria-invalid="true" @endif>
                    <x-field-error name="from_date" />
                </div>
                <div class="field">
                    <label for="to_date">To date</label>
                    <input type="date" id="to_date" name="to_date" value="{{ old('to_date', $benefitPeriod->to_date->toDateString()) }}" required @if ($errors->has('to_date')) aria-invalid="true" @endif>
                    <x-field-error name="to_date" />
                </div>
            </div>
            <div class="form-grid">
                <div class="field">
                    <label for="ghp_amount">GHP amount</label>
                    <input type="number" id="ghp_amount" name="ghp_amount" step="0.01" min="0" value="{{ old('ghp_amount', $benefitPeriod->ghp_amount) }}" required @if ($errors->has('ghp_amount')) aria-invalid="true" @endif>
                    <x-field-error name="ghp_amount" />
                </div>
                <div class="field">
                    <label for="ghp_used">Used</label>
                    <input type="number" id="ghp_used" name="ghp_used" step="0.01" min="0" value="{{ old('ghp_used', $benefitPeriod->ghp_used) }}" required @if ($errors->has('ghp_used')) aria-invalid="true" @endif>
                    <x-field-error name="ghp_used" />
                </div>
                <div class="field">
                    <label for="ghp_available">Available</label>
                    <input type="number" id="ghp_available" name="ghp_available" step="0.01" min="0" value="{{ old('ghp_available', $benefitPeriod->ghp_available) }}" required @if ($errors->has('ghp_available')) aria-invalid="true" @endif>
                    <x-field-error name="ghp_available" />
                </div>
            </div>
        </section>
        <div class="form-actions">
            <a href="{{ route('data-quality.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Save correction</button>
        </div>
    </form>
@endsection
