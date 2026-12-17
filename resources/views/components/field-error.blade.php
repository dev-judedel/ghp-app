@props(['name'])

@error($name)
    <p class="field-error" id="{{ str_replace('.', '-', $name) }}-error" role="alert">{{ $message }}</p>
@enderror
