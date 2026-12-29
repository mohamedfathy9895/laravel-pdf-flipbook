{{-- What is wrong with a field, as the server says it. --}}
@error($name)
    <p id="{{ $name }}-error" class="error">{{ $message }}</p>
@enderror
