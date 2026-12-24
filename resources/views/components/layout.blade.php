@props(['title', 'merchant' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('css/billing.css') }}">
</head>
<body>
@if ($merchant)
    <header class="topbar">
        <strong>{{ $merchant->name }}</strong>
        <nav>
            <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>Dashboard</a>
            <a href="{{ route('invoices.index') }}" @if (request()->routeIs('invoices.*')) aria-current="page" @endif>Invoices</a>
        </nav>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button class="link">Sign out</button>
        </form>
    </header>
@endif
<main>{{ $slot }}</main>
</body>
</html>
