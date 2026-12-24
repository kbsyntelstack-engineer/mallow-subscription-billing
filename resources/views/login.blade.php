<x-layout title="Sign in">
    <form class="panel login" method="post" action="{{ route('login') }}">
        @csrf
        <h1>Merchant sign in</h1>
        @error('email') <p class="error" role="alert">{{ $message }}</p> @enderror
        <label>Email <input type="email" name="email" value="{{ old('email') }}" autocomplete="username" required autofocus></label>
        <label>Password <input type="password" name="password" autocomplete="current-password" required></label>
        <button>Sign in</button>
    </form>
</x-layout>
