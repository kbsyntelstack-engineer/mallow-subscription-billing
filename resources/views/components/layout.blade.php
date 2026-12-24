@props(['title', 'merchant' => null, 'reloadAfter' => null])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if ($reloadAfter)
        <meta http-equiv="refresh" content="{{ $reloadAfter }}">
    @endif
    <title>{{ $title }}</title>
    <link rel="stylesheet" href="{{ asset('css/billing.css') }}">
</head>
<body>
@if ($merchant)
    <header class="topbar">
        <strong>{{ $merchant->name }}</strong>
        <nav>
            @foreach (['dashboard' => 'Dashboard', 'plans.index' => 'Plans', 'customers.index' => 'Customers', 'invoices.index' => 'Invoices'] as $route => $label)
                <a href="{{ route($route) }}" @if (request()->routeIs(Str::before($route, '.').'*')) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="post" action="{{ route('logout') }}">
            @csrf
            <button class="link">Sign out</button>
        </form>
    </header>
@endif
<main>
    @if (session('status'))
        <p class="notice" role="status">{{ session('status') }}</p>
    @endif
    @error('billing')
        <p class="notice failed" role="alert">{{ $message }}</p>
    @enderror
    {{ $slot }}
</main>
</body>
</html>
