<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen print:min-h-0 print:h-auto print:block theme-textured-bg font-sans antialiased text-zinc-900 dark:text-zinc-100">
    <div class="relative z-10 min-h-screen print:min-h-0 print:h-auto print:static">
        {{ $slot }}
    </div>

    {{-- @include('components.partials.flash-alerts') --}}
    <div class="print:hidden">
        @include('components.partials.livewire-notify-alerts')
    </div>
    @stack('scripts')
    @fluxScripts
</body>
</html>
