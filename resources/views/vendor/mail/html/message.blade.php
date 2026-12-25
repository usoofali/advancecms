@props(['brandName' => null, 'institution' => null])
@php
    $resolvedBrandName = $brandName ?: ($institution?->name ?: config('app.name'));
    $brandUrl = $institution?->website ?: ($institution?->portal_url ?: config('app.url'));
    $logoUrl = $institution?->logo_url;
    $institutionAddress = $institution?->address;
    $institutionContacts = array_filter([
        $institution?->email ? 'Email: '.$institution->email : null,
        $institution?->phone ? 'Tel: '.$institution->phone : null,
    ]);
@endphp
<x-mail::layout :brand-name="$resolvedBrandName">
{{-- Header --}}
<x-slot:header>
<tr>
<td align="center" style="background-color: #0f172a; padding: 28px 32px 24px 32px; border-bottom: 4px solid #eab308; text-align: center;">
@if($logoUrl)
<div style="margin: 0 auto 14px auto; display: inline-block; background-color: #ffffff; padding: 8px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18);">
<a href="{{ $brandUrl }}" style="display: inline-block; text-decoration: none;">
<img src="{{ $logoUrl }}" alt="{{ $resolvedBrandName }} Logo" style="display: block; max-height: 64px; max-width: 140px; width: auto; height: auto; object-fit: contain;">
</a>
</div>
@endif
<div style="margin: 0; padding: 0;">
<a href="{{ $brandUrl }}" style="color: #ffffff; font-size: 18px; font-weight: 700; letter-spacing: 0.3px; line-height: 1.35; text-decoration: none; display: inline-block;">
{{ $resolvedBrandName }}
</a>
</div>
<div style="margin-top: 6px; font-size: 11px; font-weight: 600; letter-spacing: 1.2px; text-transform: uppercase; color: #cbd5e1;">
{{ __('Official Institutional Notification') }}
</div>
</td>
</tr>
</x-slot:header>

{{-- Body --}}
{!! $slot !!}

{{-- Subcopy --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Footer --}}
<x-slot:footer>
<tr>
<td align="center" style="background-color: #f8fafc; border-top: 1px solid #e2e8f0; padding: 24px 32px; text-align: center;">
<div style="font-size: 13px; font-weight: 700; color: #1e293b; margin-bottom: 4px;">
{{ $resolvedBrandName }}
</div>
@if($institutionAddress)
<div style="font-size: 12px; color: #64748b; line-height: 1.5; margin-bottom: 4px;">
{{ $institutionAddress }}
</div>
@endif
@if(! empty($institutionContacts))
<div style="font-size: 12px; color: #64748b; line-height: 1.5; margin-bottom: 10px;">
{{ implode(' · ', $institutionContacts) }}
</div>
@endif
<div style="font-size: 11px; color: #94a3b8; margin-top: 8px; padding-top: 12px; border-top: 1px solid #e2e8f0;">
© {{ date('Y') }} {{ $resolvedBrandName }}. {{ __('All rights reserved.') }}
</div>
<div style="font-size: 11px; color: #64748b; margin-top: 6px;">
{{ __('Designed & Developed by') }}
<a href="https://yumitsolutions.com" target="_blank" rel="noopener noreferrer" style="color: #0f172a; font-weight: 700; text-decoration: underline;">
YUM IT Solutions Limited
</a>
</div>
</td>
</tr>
</x-slot:footer>
</x-mail::layout>
