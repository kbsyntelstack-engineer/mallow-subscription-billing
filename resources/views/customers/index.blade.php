<x-layout title="Customers · {{ $merchant->name }}" :merchant="$merchant">
    <section class="panel">
        <div class="heading">
            <h1>Customers</h1>
            <form class="search" role="search">
                <input type="search" name="search" value="{{ $search }}" placeholder="Name, email or ID" aria-label="Search customers">
                <button class="secondary">Search</button>
            </form>
            <a class="button" href="{{ route('customers.create') }}">New customer</a>
        </div>
        <table>
            <thead><tr><th>Customer</th><th>Your ID</th><th>Email</th><th>Plan</th></tr></thead>
            <tbody>
            @forelse ($customers as $customer)
                <tr>
                    <td><a href="{{ route('customers.show', $customer) }}">{{ $customer->name }}</a></td>
                    <td>{{ $customer->external_id }}</td>
                    <td>{{ $customer->email }}</td>
                    <td>{{ $customer->activeSubscription?->plan->name ?? 'No subscription' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">{{ $search === '' ? 'No customers yet.' : 'No customer matches your search.' }}</td></tr>
            @endforelse
            </tbody>
        </table>
        <x-pages :of="$customers"/>
    </section>
</x-layout>
