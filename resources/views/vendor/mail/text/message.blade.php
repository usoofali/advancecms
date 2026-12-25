@props(['brandName' => null, 'institution' => null])
@php
    $resolvedBrandName = $brandName ?: ($institution?->name ?: config('app.name'));
@endphp
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="$institution?->website ?: ($institution?->portal_url ?: config('app.url'))">
            {{ $resolvedBrandName }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            © {{ date('Y') }} {{ $resolvedBrandName }}. @lang('All rights reserved.')
            Designed & Developed by Yum IT Solutions Limited (https://yumitsolutions.com)
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
