@php
    $loginUrl = Route::has('login')
        ? route('login')
        : (Route::has('hub.login') ? route('hub.login') : url('/'));
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => __('Session Expired')])
    <meta http-equiv="refresh" content="0;url={{ $loginUrl }}">
</head>
<body class="min-h-screen theme-textured-bg font-sans antialiased text-zinc-900 dark:text-zinc-100">
    <div class="relative z-10 min-h-screen flex items-center justify-center p-4 sm:p-6">
        <div class="w-full max-w-md bg-white/95 dark:bg-zinc-900/90 backdrop-blur-md border border-zinc-200/80 dark:border-zinc-800 border-t-4 border-t-accent rounded-2xl shadow-xl p-6 sm:p-8 text-center space-y-4">
            <div class="mx-auto size-12 rounded-2xl bg-accent/15 border border-accent/25 flex items-center justify-center text-accent-content">
                <svg class="size-6 animate-spin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 12a8 8 0 018-8v4m0-4a8 8 0 018 8h-4m-4 8a8 8 0 01-8-8h4" />
                </svg>
            </div>
            <h1 class="text-xl font-bold text-zinc-900 dark:text-white">{{ __('Session Expired') }}</h1>
            <p class="text-sm text-zinc-600 dark:text-zinc-400">
                {{ __('Your session timed out due to inactivity. Redirecting you to the login page...') }}
            </p>
            <div class="pt-2">
                <a href="{{ $loginUrl }}" class="inline-flex items-center justify-center w-full px-4 py-2.5 rounded-lg text-sm font-semibold bg-accent text-accent-foreground hover:opacity-90 transition-opacity">
                    {{ __('Continue to Login') }}
                </a>
            </div>
        </div>
    </div>
    <script>
        window.location.replace(@json($loginUrl));
    </script>
</body>
</html>
