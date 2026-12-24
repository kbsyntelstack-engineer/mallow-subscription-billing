@props(['name', 'label', 'hint' => null, 'value' => null])
<label class="field">
    <span>{{ $label }}</span>
    <input name="{{ $name }}" value="{{ old($name, $value) }}" @error($name) aria-invalid="true" @enderror {{ $attributes->merge(['type' => 'text']) }}>
    @if ($hint) <small>{{ $hint }}</small> @endif
    @error($name) <small class="error">{{ $message }}</small> @enderror
</label>
