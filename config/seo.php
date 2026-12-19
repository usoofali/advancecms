<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Google Search Console Verification
    |--------------------------------------------------------------------------
    |
    | Paste the HTML meta tag verification token provided by Google Search
    | Console (only the "content" attribute value, not the full tag).
    |
    */

    'google_site_verification' => env('SEO_GOOGLE_SITE_VERIFICATION'),

    /*
    |--------------------------------------------------------------------------
    | Open Graph & Social Sharing Image
    |--------------------------------------------------------------------------
    |
    | Per-deployment social preview image (recommended: 1200 x 630 px) relative
    | to public/ (e.g. "/og-image_institution.png") or an absolute URL. When
    | left empty, SeoService falls back to WebsiteSetting's hero_image and
    | then config('theme.apple_touch_icon').
    |
    */

    'og_image' => env('SEO_OG_IMAGE'),
    'og_image_width' => (int) env('SEO_OG_IMAGE_WIDTH', 1200),
    'og_image_height' => (int) env('SEO_OG_IMAGE_HEIGHT', 630),
    'twitter_handle' => env('SEO_TWITTER_HANDLE'),

    /*
    |--------------------------------------------------------------------------
    | Google Business Profile & Maps Links (JSON-LD Structured Data)
    |--------------------------------------------------------------------------
    |
    | Optional links connecting the institution's website to its verified
    | Google Business Profile and Google Maps listing.
    |
    */

    'google_business_url' => env('SEO_GOOGLE_BUSINESS_URL'),
    'google_maps_url' => env('SEO_GOOGLE_MAPS_URL'),

    /*
    |--------------------------------------------------------------------------
    | Optional Per-Page Meta Title & Description Overrides
    |--------------------------------------------------------------------------
    |
    | When left empty, SeoService automatically generates unique, SEO-friendly
    | titles and descriptions from WebsiteSetting and config('app.name').
    |
    */

    'pages' => [
        'home' => [
            'title' => env('SEO_HOME_TITLE'),
            'description' => env('SEO_HOME_DESCRIPTION'),
        ],
        'about' => [
            'title' => env('SEO_ABOUT_TITLE'),
            'description' => env('SEO_ABOUT_DESCRIPTION'),
        ],
        'programs' => [
            'title' => env('SEO_PROGRAMS_TITLE'),
            'description' => env('SEO_PROGRAMS_DESCRIPTION'),
        ],
        'contact' => [
            'title' => env('SEO_CONTACT_TITLE'),
            'description' => env('SEO_CONTACT_DESCRIPTION'),
        ],
        'apply' => [
            'title' => env('SEO_APPLY_TITLE'),
            'description' => env('SEO_APPLY_DESCRIPTION'),
        ],
    ],

];
