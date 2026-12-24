<x-layout title="New plan · {{ $merchant->name }}" :merchant="$merchant">
    <form class="panel form" method="post" action="{{ route('plans.store') }}">
        @csrf
        <h1>New plan</h1>
        <x-field name="name" label="Name" maxlength="100" required autofocus/>
        <label class="field">
            <span>Billed</span>
            <select name="billing_interval">
                @foreach ($intervals as $interval)
                    <option @selected(old('billing_interval') === $interval->value)>{{ $interval->value }}</option>
                @endforeach
            </select>
            <small>Cannot be changed later.</small>
            @error('billing_interval') <small class="error">{{ $message }}</small> @enderror
        </label>
        <x-plan-prices :currency="$merchant->currency"/>
        <div class="actions"><button>Create plan</button> <a href="{{ route('plans.index') }}">Back to plans</a></div>
    </form>
</x-layout>
