<x-layout title="New customer · {{ $merchant->name }}" :merchant="$merchant">
    <form class="panel form" method="post" action="{{ route('customers.store') }}">
        @csrf
        <h1>New customer</h1>
        <x-field name="name" label="Name" required autofocus/>
        <x-field name="external_id" label="Your ID for this customer" maxlength="100" required hint="The customer's ID in your own system."/>
        <x-field name="email" label="Email (optional)" type="email"/>
        <div class="actions"><button>Add customer</button> <a href="{{ route('customers.index') }}">Back to customers</a></div>
    </form>
</x-layout>
