@php
    $seo = app(\App\Services\SeoService::class)->forRoute(request()->route()?->getName(), $title ?? null);
@endphp

<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="login-url" content="{{ Route::has('login') ? route('login') : (Route::has('hub.login') ? route('hub.login') : url('/')) }}" />

<title>{{ $seo['title'] }}</title>
@include('partials.seo-meta', ['seo' => $seo, 'includeSchema' => request()->routeIs('apply')])

<link rel="icon" href="{{ config('theme.favicon_ico') }}" sizes="any">
<link rel="icon" href="{{ config('theme.favicon_svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ config('theme.apple_touch_icon') }}">

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance
<style>
    :root {
        --color-accent:
            {{ config('theme.accent') }}
        ;
        --color-accent-content:
            {{ config('theme.accent_content') }}
        ;
        --color-accent-foreground:
            {{ config('theme.accent_foreground') }}
        ;
        --theme-gradient-start: color-mix(in srgb, {{ config('theme.accent') }} 18%, transparent);
        --theme-gradient-end: color-mix(in srgb, {{ config('theme.accent_content') }} 12%, transparent);
    }

    .dark {
        --color-accent:
            {{ config('theme.dark_accent') }}
        ;
        --color-accent-content:
            {{ config('theme.dark_accent_content') }}
        ;
        --color-accent-foreground:
            {{ config('theme.dark_accent_foreground') }}
        ;
        --theme-gradient-start: color-mix(in srgb, {{ config('theme.dark_accent') }} 22%, transparent);
        --theme-gradient-end: color-mix(in srgb, {{ config('theme.dark_accent_content') }} 15%, transparent);
    }
</style>