@php
    $includeSchema = $includeSchema ?? false;
@endphp

<meta name="description" content="{{ $seo['description'] }}" />
<meta name="robots" content="{{ $seo['robots'] }}" />
<link rel="canonical" href="{{ $seo['canonical'] }}" />

@if (! empty($seo['google_site_verification']))
    <meta name="google-site-verification" content="{{ $seo['google_site_verification'] }}" />
@endif

<!-- Open Graph / Social Sharing -->
<meta property="og:type" content="{{ $seo['og_type'] }}" />
<meta property="og:site_name" content="{{ $seo['site_name'] }}" />
<meta property="og:title" content="{{ $seo['title'] }}" />
<meta property="og:description" content="{{ $seo['description'] }}" />
<meta property="og:url" content="{{ $seo['canonical'] }}" />
@if (! empty($seo['og_image']))
    <meta property="og:image" content="{{ $seo['og_image'] }}" />
    <meta property="og:image:width" content="{{ $seo['og_image_width'] }}" />
    <meta property="og:image:height" content="{{ $seo['og_image_height'] }}" />
    <meta property="og:image:alt" content="{{ $seo['og_image_alt'] }}" />
@endif

<!-- Twitter Card -->
<meta name="twitter:card" content="{{ ! empty($seo['og_image']) ? 'summary_large_image' : 'summary' }}" />
<meta name="twitter:title" content="{{ $seo['title'] }}" />
<meta name="twitter:description" content="{{ $seo['description'] }}" />
@if (! empty($seo['og_image']))
    <meta name="twitter:image" content="{{ $seo['og_image'] }}" />
@endif
@if (! empty($seo['twitter_handle']))
    <meta name="twitter:site" content="{{ $seo['twitter_handle'] }}" />
@endif

@if ($includeSchema)
    @php
        $organizationSchema = app(\App\Services\SeoService::class)->organizationSchema();
    @endphp
    <script type="application/ld+json">{!! json_encode($organizationSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endif
