{{-- Validation summary shown above each submitted form. --}}
@props(['fields' => null])
@php
    $messages = $fields === null
        ? $errors->all()
        : collect($fields)->flatMap(fn ($field) => $errors->get($field))->all();
@endphp

@if (count($messages))
    <div class="user-form-errors" role="alert">
        <p class="error">Please fix the following:</p>
        <ul>
            @foreach ($messages as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
