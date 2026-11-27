@props([
    'subtitle' => null,
    'active' => null,
])

<header
    x-data="{ mobileOpen: false }"
    class="print:hidden sticky top-0 z-30 border-b border-zinc-200/80 dark:border-zinc-800/80 bg-white/85 dark:bg-zinc-950/85 backdrop-blur-md"
>
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 h-14 sm:h-16 flex items-center justify-between gap-3">
        <a href="{{ route('home') }}" class="flex items-center gap-2.5 min-w-0 group">
            <span class="size-9 rounded-lg bg-accent/15 border border-accent/25 flex items-center justify-center shrink-0">
                <x-app-logo-icon class="size-5 text-accent-content fill-current" />
            </span>
            <div class="min-w-0 flex items-center gap-2">
                <span class="font-semibold text-sm sm:text-base text-zinc-900 dark:text-zinc-100 truncate group-hover:text-accent-content transition-colors">
                    {{ config('app.name', 'Advance CMS') }}
                </span>
                @if ($subtitle)
                    <span class="hidden lg:inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-accent/10 text-accent-content border border-accent/20 shrink-0">
                        {{ $subtitle }}
                    </span>
                @endif
            </div>
        </a>

        <nav class="hidden md:flex items-center gap-1.5 text-sm font-medium">
            @if (Route::has('home'))
                <a href="{{ route('home') }}" class="px-3 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800/70 transition-colors">
                    {{ __('Home') }}
                </a>
            @endif
            @if (Route::has('programs'))
                <a href="{{ route('programs') }}" class="px-3 py-1.5 rounded-lg text-zinc-600 dark:text-zinc-300 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800/70 transition-colors">
                    {{ __('Programs') }}
                </a>
            @endif
            @if ($active !== 'apply')
                <a href="{{ route('apply') }}" class="px-3 py-1.5 rounded-lg text-accent-content bg-accent/10 hover:bg-accent/20 border border-accent/25 transition-colors">
                    {{ __('Apply Online') }}
                </a>
            @endif
            @auth
                <a href="{{ route('dashboard') }}" class="px-3 py-1.5 rounded-lg bg-accent text-accent-foreground font-semibold hover:opacity-90 transition-opacity">
                    {{ __('Dashboard') }}
                </a>
            @else
                <a href="{{ route('login') }}" class="px-3 py-1.5 rounded-lg border border-zinc-200 dark:border-zinc-700 text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors">
                    {{ __('Portal Login') }}
                </a>
            @endauth
            <div class="pl-1">
                <x-appearance-toggle />
            </div>
        </nav>

        <div class="flex md:hidden items-center gap-1.5 shrink-0">
            <x-appearance-toggle />
            <button
                type="button"
                @click="mobileOpen = !mobileOpen"
                :aria-expanded="mobileOpen"
                aria-label="{{ __('Toggle navigation') }}"
                class="p-2 rounded-lg text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition-colors"
            >
                <flux:icon.bars-3 x-show="!mobileOpen" class="size-5" />
                <flux:icon.x-mark x-show="mobileOpen" x-cloak class="size-5" />
            </button>
        </div>
    </div>

    <div
        x-show="mobileOpen"
        x-cloak
        x-transition:enter="transition ease-out duration-150"
        x-transition:enter-start="opacity-0 -translate-y-1"
        x-transition:enter-end="opacity-100 translate-y-0"
        x-transition:leave="transition ease-in duration-100"
        x-transition:leave-start="opacity-100 translate-y-0"
        x-transition:leave-end="opacity-0 -translate-y-1"
        class="md:hidden border-t border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-950 px-4 py-3 space-y-1.5"
    >
        @if ($subtitle)
            <div class="px-2 pb-1 text-[11px] font-semibold uppercase tracking-wider text-accent-content">
                {{ $subtitle }}
            </div>
        @endif
        @if (Route::has('home'))
            <a href="{{ route('home') }}" class="block px-3 py-2 rounded-lg text-sm font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                {{ __('Home') }}
            </a>
        @endif
        @if (Route::has('programs'))
            <a href="{{ route('programs') }}" class="block px-3 py-2 rounded-lg text-sm font-medium text-zinc-700 dark:text-zinc-200 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                {{ __('Programs') }}
            </a>
        @endif
        @if ($active !== 'apply')
            <a href="{{ route('apply') }}" class="block px-3 py-2 rounded-lg text-sm font-medium bg-accent/10 text-accent-content border border-accent/25">
                {{ __('Apply Online') }}
            </a>
        @endif
        @auth
            <a href="{{ route('dashboard') }}" class="block text-center px-3 py-2 rounded-lg text-sm font-semibold bg-accent text-accent-foreground">
                {{ __('Dashboard') }}
            </a>
        @else
            <a href="{{ route('login') }}" class="block text-center px-3 py-2 rounded-lg text-sm font-semibold border border-zinc-200 dark:border-zinc-700 text-zinc-800 dark:text-zinc-200">
                {{ __('Portal Login') }}
            </a>
        @endauth
    </div>
</header>
