@extends('layouts.app')

@section('title', 'Import Members')

@section('content')
    <div class="back-link"><a href="{{ route('members.index') }}">&larr; Back to members</a></div>
    <div class="page-intro">
        <span class="eyebrow">Administrator task</span>
        <h2>Import members from CSV</h2>
        <p>Upload a prepared CSV file. Invalid and duplicate rows are reported after processing.</p>
    </div>

    <form method="POST" action="{{ route('members.import') }}" enctype="multipart/form-data" data-loading-state data-loading-text="Importing...">
        @csrf
        <x-form-errors />
        <section class="card form-section">
            <h3 class="form-section-title">CSV file</h3>
            <div class="field">
                <label for="csv_file">Select CSV file</label>
                <input type="file" id="csv_file" name="csv_file" accept=".csv,text/csv" required @if ($errors->has('csv_file')) aria-invalid="true" @endif>
                <p class="hint">Use the provided template and keep its column names unchanged.</p>
                <x-field-error name="csv_file" />
            </div>
            <a href="{{ route('members.import.template') }}" class="btn btn-ghost">Download CSV template</a>
        </section>
        <div class="form-actions">
            <a href="{{ route('members.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary">Import members</button>
        </div>
    </form>
@endsection
