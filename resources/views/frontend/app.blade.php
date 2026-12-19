@php
    $seoService = app(\App\Services\SeoService::class);
    $seo = $seoService->forRoute(request()->route()?->getName());
    $spaSeoPages = $seoService->spaPagesMeta();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $seo['title'] }}</title>
    @include('partials.seo-meta', ['seo' => $seo, 'includeSchema' => $seo['robots'] === 'index, follow'])

    <!-- Favicon -->
    <link rel="icon" href="{{ config('theme.favicon_ico') }}" sizes="any">
    <link rel="icon" href="{{ config('theme.favicon_svg') }}" type="image/svg+xml">
    <link rel="apple-touch-icon" href="{{ config('theme.apple_touch_icon') }}">
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/public.js'])
    <style>
        :root {
            --color-accent: {{ config('theme.accent') }};
            --color-accent-content: {{ config('theme.accent_content') }};
            --color-accent-foreground: {{ config('theme.accent_foreground') }};
        }

        .dark {
            --color-accent: {{ config('theme.dark_accent') }};
            --color-accent-content: {{ config('theme.dark_accent_content') }};
            --color-accent-foreground: {{ config('theme.dark_accent_foreground') }};
        }

        @keyframes bladeSplashSlide {
            0% { transform: translateX(-100%); }
            50% { transform: translateX(65%); }
            100% { transform: translateX(220%); }
        }

        .blade-splash-bar {
            width: 45%;
            animation: bladeSplashSlide 1.25s infinite cubic-bezier(0.4, 0, 0.2, 1);
            will-change: transform;
        }

        @media (prefers-reduced-motion: reduce) {
            .blade-splash-bar {
                animation: none;
                width: 65%;
                transform: none;
            }
        }
    </style>
</head>
<body class="antialiased bg-zinc-50 text-zinc-900 font-sans overflow-x-hidden">
    <div id="public-website-app" data-app-name="{{ config('app.name', 'Advance CMS') }}" data-seo-pages='@json($spaSeoPages)'>
        <div class="fixed inset-0 z-[100] flex flex-col items-center justify-center bg-zinc-50 dark:bg-zinc-950">
            <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-80 h-80 sm:w-96 sm:h-96 bg-accent/20 rounded-full blur-3xl pointer-events-none"></div>
            <div class="relative flex flex-col items-center p-8 sm:p-10 rounded-3xl bg-white/95 dark:bg-zinc-900/95 backdrop-blur-xl border border-zinc-200/80 dark:border-zinc-800 shadow-2xl max-w-sm w-full mx-4 space-y-6">
                <div class="relative flex items-center justify-center">
                    <div class="absolute -inset-3 bg-accent/25 rounded-2xl blur-lg pointer-events-none"></div>
                    <div class="relative z-10 w-16 h-16 rounded-2xl bg-accent text-accent-foreground flex items-center justify-center font-bold text-3xl shadow-lg">
                        {{ strtoupper(substr(config('app.name', 'A'), 0, 1)) }}
                    </div>
                </div>
                <div class="text-center space-y-1">
                    <h2 class="font-bold text-xl text-zinc-900 dark:text-white tracking-tight">{{ config('app.name', 'Advance CMS') }}</h2>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400 font-medium tracking-wide">Preparing academic portal...</p>
                </div>
                <div class="w-44 h-1.5 bg-zinc-100 dark:bg-zinc-800 rounded-full overflow-hidden relative">
                    <div class="h-full bg-accent rounded-full blade-splash-bar"></div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
